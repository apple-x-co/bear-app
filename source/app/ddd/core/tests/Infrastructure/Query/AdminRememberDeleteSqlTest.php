<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Query;

use Aura\Auth\Remember\PdoRememberStorage;
use Override;
use PDO;
use PHPUnit\Framework\TestCase;

use function dirname;
use function file_get_contents;

/** Remember me のトークンを消す SQL が、対象の管理者のトークンだけをすべて消すことを SQLite で確かめる */
final class AdminRememberDeleteSqlTest extends TestCase
{
    private PDO $pdo;

    #[Override]
    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->exec($this->read('schema/sqlite/admins.sql'));
        $this->pdo->exec($this->read('schema/sqlite/admin_remembers.sql'));
        $this->pdo->exec(<<<'SQL'
            INSERT INTO `admins` (`id`, `username`, `password`, `display_name`, `active`, `created_date`, `updated_date`)
            VALUES (1, 'admin1', 'hash', 'Admin1', 1, '2026-01-01 00:00:00', '2026-01-01 00:00:00'),
                   (2, 'admin2', 'hash', 'Admin2', 1, '2026-01-01 00:00:00', '2026-01-01 00:00:00');
            SQL);
    }

    public function testDeletesAllTokensOfTheAdminOnly(): void
    {
        $storage = new PdoRememberStorage($this->pdo, 'admin_remembers');
        $storage->create('admin1-pc', 'hash', 'admin1', [], 2000000000);
        $storage->create('admin1-phone', 'hash', 'admin1', [], 2000000000);
        $storage->create('admin2-pc', 'hash', 'admin2', [], 2000000000);

        $this->pdo->prepare($this->read('sql/admins/admin_remember_delete_by_admin_id.sql'))->execute(['adminId' => 1]);

        // Cookie からの復帰（RememberService）は、findBySelector() が null なら失敗する
        $this->assertNull($storage->findBySelector('admin1-pc'));
        $this->assertNull($storage->findBySelector('admin1-phone'));
        $this->assertNotNull($storage->findBySelector('admin2-pc'));
    }

    private function read(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 5) . '/var/' . $path);
    }
}
