<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Shared;

use AppCore\Domain\ErrorNotice\ErrorNotice;
use AppCore\Domain\Session\SessionInterface;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_diff_key;
use function array_keys;
use function count;
use function json_decode;
use function json_encode;
use function time;

use const JSON_THROW_ON_ERROR;

final class ErrorNoticeStoreTest extends TestCase
{
    private SessionInterface $session;
    private ErrorNoticeStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->session = new class implements SessionInterface {
            /** @var array<string, string> */
            private array $values = [];

            #[Override]
            public function set(string $key, string $val): void
            {
                $this->values[$key] = $val;
            }

            #[Override]
            public function get(string $key, string|null $alt = null): mixed
            {
                return $this->values[$key] ?? $alt;
            }

            #[Override]
            public function reset(string $key): void
            {
                unset($this->values[$key]);
            }
        };
        $this->store = new ErrorNoticeStore(new SecureRandom('salt'), $this->session);
    }

    public function testNoticesDoNotOverwriteEachOther(): void
    {
        $first = new ErrorNotice('first', 'Join', '/join');
        $second = new ErrorNotice('second', 'Emails', '/settings/emails');

        $firstId = $this->store->add($first);
        $secondId = $this->store->add($second);

        $this->assertNotSame($firstId, $secondId);
        $this->assertEquals($first, $this->store->find($firstId));
        $this->assertEquals($second, $this->store->find($secondId));
    }

    public function testFindKeepsNotice(): void
    {
        $id = $this->store->add(new ErrorNotice('message', 'Join', '/join'));

        $this->store->find($id);

        $this->assertNotNull($this->store->find($id));
    }

    public function testFindWithUnknownId(): void
    {
        $this->assertNull($this->store->find('unknown'));

        $this->store->add(new ErrorNotice('message', 'Join', '/join'));

        $this->assertNull($this->store->find('unknown'));
        $this->assertNull($this->store->find(''));
    }

    public function testNoticeExpires(): void
    {
        $this->putNotice('alive', time() - 590);
        $this->assertNotNull($this->store->find('alive'));

        $this->putNotice('expired', time() - 600);
        $this->assertNull($this->store->find('expired'));
    }

    public function testAddRemovesExpiredNotices(): void
    {
        $this->putNotice('expired', time() - 600);

        $id = $this->store->add(new ErrorNotice('message', 'Join', '/join'));

        $this->assertSame([$id], array_keys($this->stored()));
    }

    public function testAddKeepsLatestTenNotices(): void
    {
        $ids = [];
        for ($i = 0; $i < 11; $i++) {
            $ids[] = $this->store->add(new ErrorNotice('message' . $i, 'Join', '/join'));
        }

        $this->assertSame(10, count($this->stored()));
        $this->assertNull($this->store->find($ids[0]));
        $this->assertSame('message1', $this->store->find($ids[1])?->message);
        $this->assertSame('message10', $this->store->find($ids[10])?->message);
    }

    #[DataProvider('invalidNoticeProvider')]
    public function testInvalidNoticeIsSkipped(mixed $invalid): void
    {
        $valid = ['message' => 'message', 'returnName' => 'Join', 'returnUrl' => '/join', 'createdTimestamp' => time()];
        $this->session->set('errors', json_encode(['invalid' => $invalid, 'valid' => $valid], JSON_THROW_ON_ERROR));

        $this->assertNull($this->store->find('invalid'));
        $this->assertSame('message', $this->store->find('valid')?->message);

        $id = $this->store->add(new ErrorNotice('message', 'Join', '/join'));

        $this->assertSame(['valid', $id], array_keys($this->stored()));
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidNoticeProvider(): iterable
    {
        $notice = ['message' => 'message', 'returnName' => 'Join', 'returnUrl' => '/join', 'createdTimestamp' => time()];

        yield 'not an array' => ['text'];
        yield 'null' => [null];

        foreach (array_keys($notice) as $key) {
            yield $key . ' is missing' => [array_diff_key($notice, [$key => true])];
            yield $key . ' has a wrong type' => [[$key => []] + $notice];
        }
    }

    #[DataProvider('invalidSessionValueProvider')]
    public function testInvalidSessionValueIsIgnored(string $value): void
    {
        $this->session->set('errors', $value);

        $this->assertNull($this->store->find('id'));

        $id = $this->store->add(new ErrorNotice('message', 'Join', '/join'));

        $this->assertNotNull($this->store->find($id));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidSessionValueProvider(): iterable
    {
        yield 'broken json' => ['{'];
        yield 'scalar' => ['1'];
        yield 'empty' => [''];
    }

    private function putNotice(string $id, int $createdTimestamp): void
    {
        $this->session->set('errors', json_encode([
            $id => ['message' => 'message', 'returnName' => 'Join', 'returnUrl' => '/join', 'createdTimestamp' => $createdTimestamp],
        ], JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        return json_decode((string) $this->session->get('errors'), true, 512, JSON_THROW_ON_ERROR);
    }
}
