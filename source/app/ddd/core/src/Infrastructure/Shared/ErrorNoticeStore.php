<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Shared;

use AppCore\Domain\ErrorNotice\ErrorNotice;
use AppCore\Domain\ErrorNotice\ErrorNoticeStoreInterface;
use AppCore\Domain\SecureRandom\SecureRandomInterface;
use AppCore\Domain\Session\SessionInterface;
use Override;

use function array_filter;
use function array_slice;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function time;

use const JSON_THROW_ON_ERROR;

/**
 * エラー画面への案内を、ID ごとにセッションへ保存する
 *
 * 1 つのキーに JSON の一覧で持ち、期限切れと件数を超えた古い案内は保存するときに取り除く
 *
 * @phpstan-type StoredNotice array{message: string, returnName: string, returnUrl: string, createdTimestamp: int}
 * @psalm-type StoredNotice = array{message: string, returnName: string, returnUrl: string, createdTimestamp: int}
 */
final readonly class ErrorNoticeStore implements ErrorNoticeStoreInterface
{
    private const string SESSION_KEY = 'errors';
    private const int ID_LENGTH = 16;
    private const int LIFETIME_SECONDS = 600;
    private const int MAX_NOTICES = 10;

    public function __construct(
        private SecureRandomInterface $secureRandom,
        private SessionInterface $session,
    ) {
    }

    #[Override]
    public function add(ErrorNotice $errorNotice): string
    {
        $id = $this->secureRandom->alphabetNumeric(self::ID_LENGTH);

        $notices = $this->load();
        $notices[$id] = [
            'message' => $errorNotice->message,
            'returnName' => $errorNotice->returnName,
            'returnUrl' => $errorNotice->returnUrl,
            'createdTimestamp' => time(),
        ];

        $this->session->set(
            self::SESSION_KEY,
            json_encode(array_slice($notices, -self::MAX_NOTICES, null, true), JSON_THROW_ON_ERROR),
        );

        return $id;
    }

    #[Override]
    public function find(string $id): ErrorNotice|null
    {
        $notice = $this->load()[$id] ?? null;
        if ($notice === null) {
            return null;
        }

        return new ErrorNotice($notice['message'], $notice['returnName'], $notice['returnUrl']);
    }

    /**
     * 期限内の案内を、古い順に返す
     *
     * @return array<array-key, StoredNotice>
     */
    private function load(): array
    {
        $json = $this->session->get(self::SESSION_KEY);
        if (! is_string($json)) {
            return [];
        }

        /** @var array<array-key, StoredNotice>|null $notices このクラスだけが書き込む */
        $notices = json_decode($json, true);
        if (! is_array($notices)) {
            return [];
        }

        $oldest = time() - self::LIFETIME_SECONDS;

        return array_filter($notices, static fn (array $notice): bool => $notice['createdTimestamp'] > $oldest);
    }
}
