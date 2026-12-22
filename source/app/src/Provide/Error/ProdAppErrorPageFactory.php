<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Provide\Error;

use BEAR\Package\Provide\Error\ErrorPageFactoryInterface;
use BEAR\Package\Provide\Error\LogRef;
use BEAR\Package\Provide\Error\Status;
use BEAR\Resource\ResourceObject;
use BEAR\Sunday\Extension\Router\RouterMatch;
use Override;
use Throwable;

/**
 * prod で、想定外の例外のエラー応答を AppErrorPage（vnd.error）で作る
 *
 * ステータスは BEAR.Package の Status で決める（RuntimeException は 503、それ以外は 500）。
 * 5xx には、エラーログと突き合わせるための logref を付ける。
 * dev では使わない（DevVndErrorPage がスタックトレース付きの応答を返す）。
 */
final readonly class ProdAppErrorPageFactory implements ErrorPageFactoryInterface
{
    #[Override]
    public function newInstance(Throwable $e, RouterMatch $request): ResourceObject
    {
        $status = new Status($e);
        $logref = $status->code >= 500 ? (string) new LogRef($e) : null;

        return new AppErrorPage($status->code, $status->text, $request->path, [], $logref);
    }
}
