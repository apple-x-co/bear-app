<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Provide\Error;

use BEAR\Resource\ResourceObject;
use Override;

use function count;
use function is_string;
use function json_encode;
use function parse_url;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PHP_EOL;
use const PHP_URL_PATH;

/**
 * vnd.error 形式（application/vnd.error+json）のエラー応答
 *
 * - `message`: エラーの説明
 * - `logref`: ログを探すための ID（5xx のみ）
 * - `total` / `_embedded.errors`: 入力エラーの一覧（各要素も vnd.error。`path` は JSON Pointer）
 * - `_links.about`: エラーが起きたリソース（`app://self/index` のような URI はパス `/index` にする）
 *
 * @link https://github.com/blongden/vnd.error
 */
final class AppErrorPage extends ResourceObject
{
    /** @param list<array{message: string, path: string}> $errors */
    public function __construct(
        int $code,
        string $message,
        string|null $about = null,
        array $errors = [],
        string|null $logref = null,
    ) {
        $this->code = $code;
        $this->headers = ['Content-Type' => 'application/vnd.error+json'];

        $body = ['message' => $message];
        if ($logref !== null) {
            $body['logref'] = $logref;
        }

        if ($errors !== []) {
            $body['total'] = count($errors);
        }

        if ($about !== null) {
            $body['_links'] = ['about' => ['href' => self::href($about)]];
        }

        if ($errors !== []) {
            $body['_embedded'] = ['errors' => $errors];
        }

        $this->body = $body;
    }

    /** RouterMatch::$path（`app://self/index`）を、クライアントから見たパス（`/index`）にする */
    private static function href(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }

    #[Override]
    public function toString(): string
    {
        $this->view = json_encode($this->body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;

        return $this->view;
    }
}
