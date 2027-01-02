<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Query;

use Override;
use PDO;
use PHPUnit\Framework\TestCase;

use function dirname;
use function file_get_contents;

/** メールアドレスで管理者を探す SQL が、未確認のアドレスをどう扱うかを SQLite で確かめる */
final class AdminItemByEmailSqlTest extends TestCase
{
    private const string VERIFIED = 'verified@example.com';
    private const string UNVERIFIED = 'unverified@example.com';

    private PDO $pdo;

    #[Override]
    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->exec($this->read('schema/sqlite/admins.sql'));
        $this->pdo->exec($this->read('schema/sqlite/admin_emails.sql'));

        // 同じ管理者が、確認済みと未確認のアドレスを 1 つずつ持つ
        $this->pdo->exec(<<<'SQL'
            INSERT INTO `admins` (`id`, `username`, `password`, `display_name`, `active`, `created_date`, `updated_date`)
            VALUES (1, 'admin', 'hash', 'Admin', 1, '2026-01-01 00:00:00', '2026-01-01 00:00:00');
            INSERT INTO `admin_emails` (`admin_id`, `email_address`, `verified_date`, `created_date`, `updated_date`)
            VALUES (1, 'verified@example.com', '2026-01-01 00:00:00', '2026-01-01 00:00:00', '2026-01-01 00:00:00'),
                   (1, 'unverified@example.com', NULL, '2026-01-01 00:00:00', '2026-01-01 00:00:00');
            SQL);
    }

    public function testPasswordResetFindsOnlyVerifiedAddress(): void
    {
        $this->assertTrue($this->isFound('admin_item_by_verified_email', self::VERIFIED));
        $this->assertFalse($this->isFound('admin_item_by_verified_email', self::UNVERIFIED));
    }

    /** アドレスの重複確認では、未確認のアドレスも登録済みとみなす */
    public function testDuplicateCheckFindsUnverifiedAddress(): void
    {
        $this->assertTrue($this->isFound('admin_item_by_email', self::VERIFIED));
        $this->assertTrue($this->isFound('admin_item_by_email', self::UNVERIFIED));
    }

    private function isFound(string $sqlId, string $emailAddress): bool
    {
        $statement = $this->pdo->prepare($this->read('sql/admins/' . $sqlId . '.sql'));
        $statement->execute(['emailAddress' => $emailAddress]);

        return $statement->fetch() !== false;
    }

    private function read(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 5) . '/var/' . $path);
    }
}
