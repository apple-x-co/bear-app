<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Provide\Error;

use BEAR\Resource\Code;
use BEAR\Sunday\Extension\Error\ErrorInterface;
use BEAR\Sunday\Extension\Error\ThrowableHandlerInterface;
use BEAR\Sunday\Extension\Router\RouterMatch as Request;
use BEAR\Sunday\Extension\Transfer\TransferInterface;
use ErrorException;
use Exception;
use Override;
use Throwable;

use const E_ERROR;

/**
 * HTML 用の Throwable ハンドラ
 *
 * ExceptionStatusMapper が対応付けた例外は HtmlErrorPage で返す。
 * 想定外の例外は ErrorInterface（QiqErrorHandler）に任せる（dev は DebugTrace、prod は Error テンプレート）。
 *
 * @link https://github.com/bearsunday/BEAR.Kata/blob/1.x/src/Provide/Error/HtmlThrowableHandler.php
 */
final class HtmlThrowableHandler implements ThrowableHandlerInterface
{
    private bool $delegated = false;
    private int $status = Code::ERROR;
    private string $message = '';

    /** @var list<array{message: string, path: string}> */
    private array $errors = [];

    public function __construct(
        private readonly TransferInterface $responder,
        private readonly ErrorInterface $fallback,
        private readonly ExceptionStatusMapper $mapper,
    ) {
    }

    #[Override]
    public function handle(Throwable $e, Request $request): ThrowableHandlerInterface
    {
        $status = $this->mapper->status($e);
        if ($status === null) {
            $this->delegated = true;
            $this->fallback->handle(self::asException($e), $request);

            return $this;
        }

        $this->delegated = false;
        $this->status = $status;
        $this->message = $this->mapper->message($e, $status);
        $this->errors = $this->mapper->errors($e);

        return $this;
    }

    #[Override]
    public function transfer(): void
    {
        if ($this->delegated) {
            $this->fallback->transfer();

            return;
        }

        $statusText = $this->mapper->statusText($this->status);
        ($this->responder)(new HtmlErrorPage($this->status, $statusText, $this->message ?: $statusText, $this->errors), []);
    }

    /** ErrorInterface::handle() は Exception しか受け取らないため、Error を包む */
    private static function asException(Throwable $e): Exception // phpcs:ignore SlevomatCodingStandard.Exceptions.ReferenceThrowableOnly.ReferencedGeneralException
    {
        if ($e instanceof Exception) {
            return $e;
        }

        return new ErrorException($e->getMessage(), (int) $e->getCode(), E_ERROR, $e->getFile(), $e->getLine(), $e);
    }
}
