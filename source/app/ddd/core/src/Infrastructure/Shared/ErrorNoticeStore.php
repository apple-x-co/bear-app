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
use function is_int;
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
 * @phpstan-type StoredNoticeItem array{message: string, returnName: string, returnUrl: string, createdTimestamp: int}
 * @psalm-type StoredNoticeItem = array{message: string, returnName: string, returnUrl: string, createdTimestamp: int}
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
     * 有効な案内を、古い順に返す。期限切れや、以前のバージョンが保存した形の合わない案内は読み飛ばす
     *
     * @return array<array-key, StoredNoticeItem>
     */
    private function load(): array
    {
        $json = $this->session->get(self::SESSION_KEY);
        if (! is_string($json)) {
            return [];
        }

        $notices = json_decode($json, true);
        if (! is_array($notices)) {
            return [];
        }

        return array_filter($notices, self::isValid(...));
    }

    /**
     * 必要な項目が揃っていて型が正しく、期限内か
     *
     * @phpstan-assert-if-true =StoredNoticeItem $notice
     * @psalm-assert-if-true StoredNoticeItem $notice
     */
    private static function isValid(mixed $notice): bool
    {
        return is_array($notice)
            && is_string($notice['message'] ?? null)
            && is_string($notice['returnName'] ?? null)
            && is_string($notice['returnUrl'] ?? null)
            && is_int($notice['createdTimestamp'] ?? null)
            && $notice['createdTimestamp'] > time() - self::LIFETIME_SECONDS;
    }
}
