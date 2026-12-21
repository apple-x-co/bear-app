<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Provide\Error;

use AppCore\Domain\Auth\ForbiddenException;
use AppCore\Domain\Auth\UnauthorizedException;
use AppCore\Exception\NotFoundException;
use BEAR\Resource\Code;
use BEAR\Resource\Exception\BadRequestException;
use BEAR\Resource\Exception\JsonSchemaRequestException;
use Ray\Di\Di\Named;
use Throwable;

/** @link https://github.com/bearsunday/BEAR.Kata/blob/1.x/src/Provide/Error/ExceptionStatusMapper.php */
final readonly class ExceptionStatusMapper
{
    public function __construct(
        #[Named('error_hide_message')]
        private bool $hideMessage,
    ) {
    }

    /** Mapped HTTP status for a throwable, or null when it is unexpected (→ 500). */
    public function status(Throwable $e): int|null
    {
        // ↓ original
//        if ($e instanceof ValidationException || $e instanceof JsonSchemaRequestException) {
//            return Code::BAD_REQUEST;
//        }
        // ↑ original

        if ($e instanceof UnauthorizedException) {
            return Code::UNAUTHORIZED;
        }

        if ($e instanceof ForbiddenException) {
            return Code::FORBIDDEN;
        }

        // 既定で 404。参照先が無いのが入力の誤りになる場面では、Resource や UseCase で catch して変える
        if ($e instanceof NotFoundException) {
            return Code::NOT_FOUND;
        }

        if ($e instanceof JsonSchemaRequestException) {
            return Code::BAD_REQUEST;
        }

        if ($e instanceof BadRequestException) {
            $code = $e->getCode();

            return $code >= 400 && $code < 600 ? $code : Code::BAD_REQUEST;
        }

        return null;
    }

    /** User-facing message for a throwable already mapped to $status. */
    public function message(Throwable $e, int $status): string
    {
        // ↓ original
//        if ($e instanceof ValidationException) {
//            return 'Validation failed.';
//        }
        // ↑ original

        // 入力エラーの詳細は errors() で返す
        if ($e instanceof JsonSchemaRequestException) {
            return $this->statusText($status);
        }

        // 例外のメッセージは内部の URI やクラス名を含むことがある（ResourceNotFound / MethodNotAllowed など）。
        // hideMessage が true（prod）のときは、ステータスの説明だけにする
        if ($this->hideMessage || $e->getMessage() === '') {
            return $this->statusText($status);
        }

        return $e->getMessage();
    }

    /**
     * 入力エラーの一覧。無ければ `[]`
     *
     * vnd.error の `_embedded.errors` にそのまま入れる形（`path` は JSON Pointer）
     *
     * @return list<array{message: string, path: string}>
     */
    public function errors(Throwable $e): array
    {
        // ↓ original
//        return $e instanceof ValidationException ? $e->errors : [];
        // ↑ original

        if (! $e instanceof JsonSchemaRequestException) {
            return [];
        }

        $errors = [];
        foreach ($e->getErrors() as $error) {
            $errors[] = ['message' => $error->message, 'path' => $error->pointer];
        }

        return $errors;
    }

    /** Reason phrase for an HTTP status (e.g. 404 → "Not Found"). */
    public function statusText(int $status): string
    {
        return (new Code())->statusText[$status] ?? 'Error';
    }
}
