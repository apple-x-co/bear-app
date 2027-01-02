<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Shared;

use AppCore\Domain\AdminPermission\AdminPermissionRepositoryInterface;
use AppCore\Domain\Hasher\PasswordHasher;
use Aura\Auth\AuthFactory;
use Aura\Auth\Exception\PasswordIncorrect;
use Aura\Auth\Phpfunc;
use Aura\Auth\Remember\PdoRememberStorage;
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

    /** セッション ID の再生成は、パスワードの照合とトークンの保存の間に行われるので、そこでパスワードを変える */
    public function testRememberLoginFailsWhenPasswordIsChangedBeforeTokenIsSaved(): void
    {
        $segment = $this->segment();

        try {
            $this->device($segment, [], $this->changePassword(...))->rememberLogin('admin1', 'old-password');
            $this->fail('PasswordIncorrect was not thrown');
        } catch (PasswordIncorrect) {
            $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM `admin_remembers`')->fetchColumn());
            $this->assertNull($this->device($segment)->getUserId());
            $this->assertFalse($this->device($segment)->isValid());
        }
    }

    public function testRememberLoginKeepsToken(): void
    {
        $segment = $this->segment();
        $this->device($segment)->rememberLogin('admin1', 'old-password');

        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM `admin_remembers`')->fetchColumn());
        $this->assertTrue($this->device($segment)->isValid());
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
        $this->pdo->prepare('UPDATE `admins` SET `password` = :password')->execute(['password' => $this->hash('new-password')]);
        $this->pdo->exec('DELETE FROM `admin_remembers`');
    }

    private function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 4]);
    }

    private function issueRememberToken(): string
    {
        $token = new SplitToken(new Phpfunc());
        $selector = $token->newSelector();
        $validator = $token->newValidator();
        (new PdoRememberStorage($this->pdo, 'admin_remembers'))
            ->create($selector, $token->hash($validator), 'admin1', [], 2000000000);

        return $token->makeValue($selector, $validator);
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
