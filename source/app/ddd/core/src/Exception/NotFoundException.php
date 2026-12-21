<?php

declare(strict_types=1);

namespace AppCore\Exception;

/**
 * 識別子で探したエンティティが存在しない
 *
 * HTTP とは関係のないドメインの事実。Presentation 層（ExceptionStatusMapper）は既定で 404 にする。
 * 参照先が無いことが「入力の誤り」になる場面（例: POST の body で指定された id）では、Resource や UseCase で catch して 400 / 422 に変える。
 * サーバー側の不具合（設定ファイルやテンプレートが無いなど）には使わない。
 */
abstract class NotFoundException extends RuntimeException
{
}
