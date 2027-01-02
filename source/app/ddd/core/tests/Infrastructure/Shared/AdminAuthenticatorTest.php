<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Shared;

use AppCore\Domain\AdminPermission\AdminPermissionRepositoryInterface;
use AppCore\Domain\Hasher\PasswordHasher;
use Aura\Auth\AuthFactory;
use Aura\Auth\Phpfunc;
use Aura\Auth\Session\SegmentInterface;
use Aura\Auth\Session\SessionInterface;
use Aura\Auth\Token\SplitToken;
use Closure;
use Override;
use PDO;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

use function dirname;
use function file_get_contents;
use function password_hash;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

use const PASSWORD_BCRYPT;

/**
 * パスワードを変えると、ログイン中のセッションが無効になることを SQLite で確かめる
 *
 * 端末ごとにセッション（Segment）を分けて、複数の端末からのログインを再現する。
 * Remember me の Cookie を送る setcookie() が PHPUnit の出力とぶつかるので、別プロセスで実行する
 */
#[RunTestsInSeparateProcesses]
final class AdminAuthenticatorTest extends TestCase
{
    private const string REMEMBER_COOKIE = 'remember';

    private string $dbFile;
    private PDO $pdo;

    #[Override]
    protected function setUp(): void
    {
        $this->dbFile = (string) tempnam(sys_get_temp_dir(), 'admin_authenticator');
        $this->pdo = new PDO('sqlite:' . $this->dbFile);
        foreach (['admins', 'admin_deletes', 'admin_remembers'] as $table) {
            $this->pdo->exec((string) file_get_contents(dirname(__DIR__, 5) . "/var/schema/sqlite/{$table}.sql"));
        }

        $this->pdo->prepare(<<<'SQL'
            INSERT INTO `admins` (`id`, `username`, `password`, `display_name`, `active`, `created_date`, `updated_date`)
            VALUES (1, 'admin1', :password, 'Admin1', 1, '2026-01-01 00:00:00', '2026-01-01 00:00:00');
            SQL)->execute(['password' => $this->hash('old-password')]);
    }

    #[Override]
    protected function tearDown(): void
    {
        unlink($this->dbFile);
    }

    public function testSessionContinuesWhilePasswordIsUnchanged(): void
    {
        $segment = $this->segment();
        $this->device($segment)->login('admin1', 'old-password');
        $this->pdo->exec("UPDATE `admins` SET `display_name` = 'Renamed', `version` = `version` + 1");

        $this->assertTrue($this->device($segment)->isValid());
        $this->assertSame(1, $this->device($segment)->getIdentity()->id);
    }

    public function testAllSessionsAreInvalidatedWhenPasswordIsReset(): void
    {
        $pc = $this->segment();
        $phone = $this->segment();
        $this->device($pc)->login('admin1', 'old-password');
        $this->device($phone)->rememberLogin('admin1', 'old-password');

        $this->changePassword();

        $this->assertFalse($this->device($pc)->isValid());
        $this->assertNull($this->device($pc)->getUserId());
        $this->assertFalse($this->device($phone)->isValid());
        $this->assertNull($this->device($phone)->getUserId());
    }

    public function testOnlyTheSessionLoggedInAgainContinues(): void
    {
        $pc = $this->segment();
        $phone = $this->segment();
        $this->device($pc)->login('admin1', 'old-password');
        $this->device($phone)->login('admin1', 'old-password');

        $this->changePassword();
        $this->device($pc)->login('admin1', 'new-password');

        $this->assertTrue($this->device($pc)->isValid());
        $this->assertFalse($this->device($phone)->isValid());
    }

    public function testSessionResumedFromRememberCookieIsInvalidated(): void
    {
        $segment = $this->segment();
        $cookie = [self::REMEMBER_COOKIE => $this->issueRememberToken()];
        $this->assertTrue($this->device($segment, $cookie)->isRemembered());
        $this->assertTrue($this->device($segment)->isValid());

        $this->changePassword();

        $this->assertFalse($this->device($segment, $cookie)->isValid());
    }

    /** 変更時のトークンの削除から漏れても、発行したときとパスワードが違えば復帰できない */
    public function testTokenIssuedWithOldPasswordCannotResume(): void
    {
        $cookie = [self::REMEMBER_COOKIE => $this->issueRememberToken()];
        $this->updatePassword();

        $this->assertFalse($this->device($this->segment(), $cookie)->isValid());
        $this->assertSame(0, $this->countTokens());
    }

    /** セッション ID の再生成は、パスワードの照合とトークンの保存の間に行われるので、そこでパスワードを変える */
    public function testTokenSavedAfterPasswordIsChangedCannotResume(): void
    {
        $segment = $this->segment();
        $cookie = [self::REMEMBER_COOKIE => $this->issueRememberToken($segment, $this->changePassword(...))];
        $this->assertSame(1, $this->countTokens());

        $this->assertFalse($this->device($segment, $cookie)->isValid());
        $this->assertSame(0, $this->countTokens());
    }

    public function testTokenWithoutFingerprintCannotResume(): void
    {
        $cookie = [self::REMEMBER_COOKIE => $this->issueRememberToken()];
        $this->pdo->exec("UPDATE `admin_remembers` SET `userdata` = '{\"id\":1,\"display_name\":\"Admin1\"}'");

        $this->assertFalse($this->device($this->segment(), $cookie)->isValid());
    }

    public function testPasswordHashIsNotStoredInSession(): void
    {
        $segment = $this->segment();
        $this->device($segment)->login('admin1', 'old-password');

        $userData = $this->device($segment)->getUserData();
        $this->assertArrayHasKey('password_fingerprint', $userData);
        $this->assertArrayNotHasKey('password_hash', $userData);
        $this->assertNotContains($this->pdo->query('SELECT `password` FROM `admins`')->fetchColumn(), $userData);
    }

    /** パスワードの変更・リセットと同じく、Remember me のトークンも消す */
    private function changePassword(): void
    {
        $this->updatePassword();
        $this->pdo->exec('DELETE FROM `admin_remembers`');
    }

    private function updatePassword(): void
    {
        $this->pdo->prepare('UPDATE `admins` SET `password` = :password')->execute(['password' => $this->hash('new-password')]);
    }

    private function countTokens(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM `admin_remembers`')->fetchColumn();
    }

    private function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 4]);
    }

    /**
     * Remember me でログインし、発行されたトークンの Cookie の値を返す
     *
     * setcookie() で送られた値は読めないので、バリデーターだけを差し替える
     *
     * @param Closure(): void|null $onRegenerateId
     */
    private function issueRememberToken(SegmentInterface|null $segment = null, Closure|null $onRegenerateId = null): string
    {
        $this->device($segment ?? $this->segment(), [], $onRegenerateId)->rememberLogin('admin1', 'old-password');

        $token = new SplitToken(new Phpfunc());
        $validator = $token->newValidator();
        $this->pdo->prepare('UPDATE `admin_remembers` SET `hashed_validator` = :hash')->execute(['hash' => $token->hash($validator)]);

        return $token->makeValue((string) $this->pdo->query('SELECT `selector` FROM `admin_remembers`')->fetchColumn(), $validator);
    }

    /**
     * リクエストごとに作り直される AdminAuthenticator を再現する
     *
     * @param array<string, string> $cookie
     * @param Closure(): void|null  $onRegenerateId
     */
    private function device(
        SegmentInterface $segment,
        array $cookie = [],
        Closure|null $onRegenerateId = null,
    ): AdminAuthenticator {
        $session = $this->createStub(SessionInterface::class);
        $session->method('resume')->willReturn(true);
        $session->method('regenerateId')->willReturnCallback(static function () use ($onRegenerateId): bool {
            if ($onRegenerateId !== null) {
                $onRegenerateId();
            }

            return true;
        });

        return new AdminAuthenticator(
            $this->createStub(AdminPermissionRepositoryInterface::class),
            new PasswordHasher(),
            self::REMEMBER_COOKIE,
            false,
            new AuthFactory($cookie, $session, $segment),
            1440,
            'sqlite:' . $this->dbFile,
            '',
            '',
            '/admin/index',
            '/admin/login',
            '/admin/password-confirm',
        );
    }

    private function segment(): SegmentInterface
    {
        return new class implements SegmentInterface {
            /** @var array<string, mixed> */
            private array $values = [];

            #[Override]
            public function get(string $key, mixed $alt = null): mixed
            {
                return $this->values[$key] ?? $alt;
            }

            #[Override]
            public function set(string $key, mixed $val): void
            {
                $this->values[$key] = $val;
            }
        };
    }
}
