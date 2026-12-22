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
 * JSON 用の Throwable ハンドラ
 *
 * ExceptionStatusMapper が対応付けた例外は AppErrorPage（vnd.error）で返す。
 * 想定外の例外は ErrorInterface に任せる（ログ記録・dev はスタックトレース・prod は汎用ページ）。
 * html コンテキストでは、HtmlModule が HtmlThrowableHandler に差し替える。
 *
 * @link https://github.com/bearsunday/BEAR.Kata/blob/1.x/src/Provide/Error/AppThrowableHandler.php
 */
final class AppThrowableHandler implements ThrowableHandlerInterface
{
    private AppErrorPage|null $errorPage = null;
    private bool $delegated = false;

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
        $this->errorPage = new AppErrorPage(
            $status,
            $this->mapper->message($e, $status),
            $request->path,
            $this->mapper->errors($e),
        );

        return $this;
    }

    #[Override]
    public function transfer(): void
    {
        if ($this->delegated) {
            $this->fallback->transfer();

            return;
        }

        ($this->responder)($this->errorPage ?? new AppErrorPage(Code::ERROR, $this->mapper->statusText(Code::ERROR)), []);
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
