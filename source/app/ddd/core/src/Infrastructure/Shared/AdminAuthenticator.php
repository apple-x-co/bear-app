<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Shared;

use AppCore\Domain\AccessControl\Access;
use AppCore\Domain\AccessControl\AccessControl;
use AppCore\Domain\AdminPermission\AdminPermission;
use AppCore\Domain\AdminPermission\AdminPermissionRepositoryInterface;
use AppCore\Domain\Auth\AdminAuthenticatorInterface;
use AppCore\Domain\Auth\AdminIdentity;
use AppCore\Domain\Auth\AuthStorageException;
use AppCore\Domain\Auth\UnauthorizedException;
use AppCore\Domain\Hasher\PasswordHasherInterface;
use Aura\Auth\Adapter\PdoAdapter;
use Aura\Auth\Auth;
use Aura\Auth\AuthFactory;
use Aura\Auth\Remember\PdoRememberStorage;
use Aura\Auth\Remember\RememberService;
use Aura\Auth\Status;
use Aura\Auth\Verifier\PasswordVerifier;
use Override;
use PDO;
use PDOException;
use SensitiveParameter;

use function array_reduce;
use function assert;
use function hash;
use function hash_equals;
use function is_array;
use function is_int;
use function is_string;

/**
 * Admin認証基盤
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class AdminAuthenticator implements AdminAuthenticatorInterface
{
    private const string FROM = 'admins LEFT JOIN admin_deletes ON admins.id = admin_deletes.admin_id';
    private const string WHERE = 'admins.active = 1 AND admin_deletes.admin_id IS NULL';
    private const string REMEMBER_TABLE = 'admin_remembers';
    private const int REMEMBER_TTL = 691200; // 8 日
    private const int SESSION_EXPIRE_TTL = 86400; // Aura.Auth の ResumeService の既定値

    /**
     * @SuppressWarnings("PHPMD.ExcessiveParameterList")
     * @SuppressWarnings("PHPMD.LongVariable")
     */
    public function __construct(
        private readonly AdminPermissionRepositoryInterface $adminPermissionRepository,
        private readonly PasswordHasherInterface $passwordHasher,
        private readonly string $rememberCookieName,
        private readonly bool $rememberCookieSecure,
        private readonly AuthFactory $authFactory,
        private readonly int $sessionGcMaxlifetime,
        private readonly string $pdoDsn,
        private readonly string $pdoUsername,
        private readonly string $pdoPassword,
        private readonly string $authRedirect,
        private readonly string $unauthRedirect,
        private readonly string $passwordRedirect,
    ) {
    }

    private function getPdo(): PDO
    {
        return new PDO($this->pdoDsn, $this->pdoUsername, $this->pdoPassword);
    }

    private function getAdapter(PDO $pdo): PdoAdapter
    {
        return $this->authFactory->newPdoAdapter(
            $pdo,
            new PasswordVerifier($this->passwordHasher->hashType()),
            [
                'admins.username',
                'admins.password',
                'admins.id', // as UserData[0]
                'admins.display_name', // as UserData[1]
                'admins.password AS password_hash', // toUserData() でフィンガープリントに変える
            ],
            self::FROM,
            self::WHERE,
        );
    }

    /**
     * Remember me（Aura.Auth の RememberService）
     *
     * Cookie から復帰するたびに、ログインと同じ条件（有効・削除申請中でない）で管理者を読み直す。
     * 条件を満たさなければ null を返し、トークンを破棄させる
     *
     * 発行したときのパスワードのフィンガープリントは、トークンの userdata に保存されている。
     * 今のパスワードと違えば（保存されていない古いトークンも含む）、同じく null を返して破棄させる
     *
     * user_loader は Aura.Auth に渡すコールバックで、PdoAdapter と同じ FROM・WHERE を使う必要があるため、
     * CQRS（Ray.MediaQuery と SQL ファイル）ではなく、ここで直接 SQL を組み立てる
     */
    private function getRememberService(PDO $pdo): RememberService
    {
        // user_loader にはユーザー名しか渡らないので、見つかったトークンのフィンガープリントを控えておく
        $storage = new class ($pdo, self::REMEMBER_TABLE) extends PdoRememberStorage {
            public string $passwordFingerprint = '';

            /**
             * @param string $selector
             *
             * @return array<string, mixed>|null
             */
            #[Override]
            public function findBySelector($selector): array|null
            {
                $row = parent::findBySelector($selector);
                $this->passwordFingerprint = (string) ($row['userdata']['password_fingerprint'] ?? '');

                return $row;
            }
        };

        return $this->authFactory->newRememberService(
            $storage,
            [
                'name' => $this->rememberCookieName,
                'ttl' => self::REMEMBER_TTL,
                'secure' => $this->rememberCookieSecure,
                'httponly' => true,
                // Strict だとメールやチャットのリンクから開いたときに Cookie が送られず、Cookie から復帰できない。
                // セッション Cookie（SameSite 未指定でブラウザの既定の Lax）と揃え、外部サイトからの POST には送らない
                'samesite' => 'Lax',
                'path' => '/',
                'user_loader' => static function (string $username) use ($pdo, $storage): array|null {
                    $statement = $pdo->prepare(
                        'SELECT admins.id, admins.display_name, admins.password AS password_hash FROM ' . self::FROM .
                        ' WHERE admins.username = :username AND ' . self::WHERE,
                    );
                    $statement->execute(['username' => $username]);
                    $row = $statement->fetch(PDO::FETCH_ASSOC);

                    if (! is_array($row)) {
                        return null;
                    }

                    $userData = self::toUserData($row);

                    return hash_equals((string) $userData['password_fingerprint'], $storage->passwordFingerprint) ? $userData : null;
                },
            ],
        );
    }

    /**
     * セッションに保存する値を作る
     *
     * パスワードが変わったことに気づけるよう、パスワードハッシュのフィンガープリントを持たせる（ハッシュそのものはセッションに残さない）。
     * admins.version は表示名などの更新でも増えるので使わない
     *
     * @param array<array-key, mixed> $row
     *
     * @return array<array-key, mixed>
     */
    private static function toUserData(array $row): array
    {
        $row['password_fingerprint'] = self::fingerprint((string) $row['password_hash']);
        unset($row['password_hash']);

        return $row;
    }

    private static function fingerprint(
        #[SensitiveParameter]
        string $passwordHash,
    ): string {
        return hash('sha256', $passwordHash);
    }

    /**
     * ログインした後にパスワードが変わっていないか
     *
     * 無効になった管理者・削除申請中の管理者や、フィンガープリントを持たない古いセッションも false になる
     */
    private function isPasswordUnchanged(PDO $pdo, Auth $auth): bool
    {
        $userData = $auth->getUserData();
        if (! isset($userData['id'], $userData['password_fingerprint'])) {
            return false;
        }

        $statement = $pdo->prepare(
            'SELECT admins.password FROM ' . self::FROM . ' WHERE admins.id = :id AND ' . self::WHERE,
        );
        $statement->execute(['id' => $userData['id']]);
        $passwordHash = $statement->fetchColumn();

        return is_string($passwordHash)
            && hash_equals(self::fingerprint($passwordHash), (string) $userData['password_fingerprint']);
    }

    /** 照合に使った行からフィンガープリントを作るため、LoginService::login() ではなく照合とログインを分けて行う */
    private function loginWithPassword(
        PDO $pdo,
        Auth $auth,
        RememberService $rememberService,
        string $username,
        #[SensitiveParameter]
        string $password,
        bool $remember,
    ): void {
        $adapter = $this->getAdapter($pdo);
        [$name, $row] = $adapter->login(['username' => $username, 'password' => $password]);
        $this->authFactory->newLoginService($adapter, $rememberService)
            ->forceLogin($auth, $name, self::toUserData($row), Status::VALID, $remember);
    }

    /** 記憶しないログインでは、以前のログインで残った Remember me の Cookie とトークンを消す */
    #[Override]
    public function login(
        string $username,
        #[SensitiveParameter]
        string $password,
    ): void {
        try {
            $pdo = $this->getPdo();
            $auth = $this->authFactory->newInstance();
            $rememberService = $this->getRememberService($pdo);
            $this->loginWithPassword($pdo, $auth, $rememberService, $username, $password, false);
            $rememberService->forget($auth);
        } catch (PDOException $e) {
            throw new AuthStorageException('Failed to access the authentication storage', 0, $e);
        }
    }

    #[Override]
    public function rememberLogin(
        string $username,
        #[SensitiveParameter]
        string $password,
    ): void {
        try {
            $pdo = $this->getPdo();
            $auth = $this->authFactory->newInstance();
            $rememberService = $this->getRememberService($pdo);
            $this->loginWithPassword($pdo, $auth, $rememberService, $username, $password, true);
        } catch (PDOException $e) {
            throw new AuthStorageException('Failed to access the authentication storage', 0, $e);
        }
    }

    #[Override]
    public function verifyPassword(
        string $username,
        #[SensitiveParameter]
        string $password,
    ): void {
        try {
            $pdoAdapter = $this->getAdapter($this->getPdo());
            $pdoAdapter->login(['username' => $username, 'password' => $password]);
        } catch (PDOException $e) {
            throw new AuthStorageException('Failed to access the authentication storage', 0, $e);
        }
    }

    /**
     * Aura.Auth の LogoutService は、Remember me のトークンを消してからセッションを消す。
     * DB の障害でトークンを消せなくてもセッションは破棄されるよう、先にセッションを消してからトークンと Cookie を消す
     *
     * DB の障害時は、トークンも Remember me の Cookie も消えずに残り、AuthStorageException になる。
     * RememberService::forget() は DB の行を消してから Cookie を消すため、DB で例外が出ると Cookie の削除まで進まない。
     * そのため、DB が復旧した後に同じブラウザで管理画面を開くと、Cookie から自動でログインし直される。
     * 共有 PC で問題になりうるが、ログアウトはエラーになるので利用者は失敗に気づけ、復旧後にログアウトし直せば消える。
     * Cookie だけを別に消すには発行時と同じ Cookie オプションを揃える必要があり、ずれるとかえって不具合の元になるので対処していない
     */
    #[Override]
    public function logout(): void
    {
        $auth = $this->authFactory->newInstance();
        $this->authFactory->newLogoutService()->forceLogout($auth);

        try {
            $this->getRememberService($this->getPdo())->forget($auth);
        } catch (PDOException $e) {
            throw new AuthStorageException('Failed to access the authentication storage', 0, $e);
        }
    }

    /**
     * セッションを再開する。未ログインなら Remember me の Cookie からの復帰も試す
     *
     * Aura.Auth はセッションがタイムアウトすると状態を IDLE / EXPIRED にし、ANON のときしか Cookie から復帰しない。
     * タイムアウト後も復帰できるよう、いったん ANON に戻して復帰を試し、できなければ元の状態に戻す
     *
     * ログインした後にパスワードが変わっていれば、セッションを破棄する。
     * その後に Cookie から復帰できるのは、今のパスワードで発行したトークンだけ（getRememberService() を参照）
     */
    private function resume(): Auth
    {
        try {
            return $this->resumeWithRemember();
        } catch (PDOException $e) {
            throw new AuthStorageException('Failed to access the authentication storage', 0, $e);
        }
    }

    private function resumeWithRemember(): Auth
    {
        $pdo = $this->getPdo();
        $auth = $this->authFactory->newInstance();
        $rememberService = $this->getRememberService($pdo);
        $resumeService = $this->authFactory->newResumeService(
            $this->getAdapter($pdo),
            $this->sessionGcMaxlifetime,
            self::SESSION_EXPIRE_TTL,
            $rememberService,
        );
        $resumeService->resume($auth);

        if (($auth->isValid() || $auth->isRemembered()) && ! $this->isPasswordUnchanged($pdo, $auth)) {
            $this->authFactory->newLogoutService()->forceLogout($auth);
            $rememberService->resume($auth);
        }

        if ($auth->isIdle() || $auth->isExpired()) {
            $timeoutStatus = $auth->getStatus();
            $auth->setStatus(Status::ANON);
            if (! $rememberService->resume($auth)) {
                $auth->setStatus($timeoutStatus);
            }
        }

        return $auth;
    }

    #[Override]
    public function isValid(): bool
    {
        $auth = $this->resume();

        return $auth->isValid() || $auth->isRemembered();
    }

    #[Override]
    public function isRemembered(): bool
    {
        return $this->resume()->isRemembered();
    }

    #[Override]
    public function isExpired(): bool
    {
        return $this->resume()->isExpired();
    }

    #[Override]
    public function getUserName(): string|null
    {
        return $this->authFactory->newInstance()->getUserName();
    }

    #[Override]
    public function getDisplayName(): string|null
    {
        $userData = $this->getUserData();

        return $userData['display_name'] ?? null;
    }

    /** @return positive-int|null */
    #[Override]
    public function getUserId(): int|null
    {
        $userData = $this->getUserData();
        if (isset($userData['id'])) {
            $userId = (int) $userData['id'];
            assert($userId > 0);

            return $userId;
        }

        return null;
    }

    /** {@inheritdoc}*/
    #[Override]
    public function getUserData(): array
    {
        return $this->authFactory->newInstance()->getUserData();
    }

    #[Override]
    public function getAuthRedirect(): string
    {
        return $this->authRedirect;
    }

    #[Override]
    public function getUnauthRedirect(): string
    {
        return $this->unauthRedirect;
    }

    #[Override]
    public function getPasswordRedirect(): string
    {
        return $this->passwordRedirect;
    }

    #[Override]
    public function getIdentity(): AdminIdentity
    {
        $auth = $this->authFactory->newInstance();
        if (! $auth->isValid() && ! $auth->isRemembered()) {
            throw new UnauthorizedException();
        }

        $userData = $auth->getUserData();
        assert(isset($userData['id']) && is_int($userData['id']) && $userData['id'] > 0);
        assert(isset($userData['display_name']) && is_string($userData['display_name']));

        return new AdminIdentity(
            $userData['id'],
            $userData['display_name'],
        );
    }

    #[Override]
    public function getAccessControl(): AccessControl
    {
        $identity = $this->getIdentity();

        $adminPermissions = $this->adminPermissionRepository->findByAdminId($identity->id);
        if (empty($adminPermissions)) {
            return new AccessControl();
        }

        return array_reduce(
            $adminPermissions,
            static function (AccessControl $carry, AdminPermission $item) {
                return match ($item->access) {
                    Access::Allow => $carry
                        ->addResource($item->resourceName)
                        ->allow($item->resourceName, $item->permission),
                    Access::Deny => $carry
                        ->addResource($item->resourceName)
                        ->deny($item->resourceName, $item->permission)
                };
            },
            new AccessControl(),
        );
    }
}
