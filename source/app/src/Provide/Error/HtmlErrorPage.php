<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Provide\Error;

use BEAR\Resource\ResourceObject;

use function htmlspecialchars;

use const ENT_QUOTES;

/**
 * 描画済みの HTML エラーページ
 *
 * $view に直接入れるので Qiq を通らない。エラーページの描画中に例外が起きて、再びエラー処理に戻ることがない。
 *
 * @link https://github.com/bearsunday/BEAR.Kata/blob/1.x/src/Provide/Error/HtmlErrorPage.php
 */
final class HtmlErrorPage extends ResourceObject
{
    /** @param list<array{message: string, path: string}> $errors */
    public function __construct(int $code, string $statusText, string $message, array $errors = [])
    {
        $this->code = $code;
        $this->headers = ['Content-Type' => 'text/html; charset=utf-8'];
        $escapedStatusText = htmlspecialchars($statusText, ENT_QUOTES);
        $escapedMessage = htmlspecialchars($message, ENT_QUOTES);
        $list = $this->renderErrors($errors);
        $this->view = <<<HTML
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8"><meta name="robots" content="noindex">
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>{$code} {$escapedStatusText}</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/mdst-ui@2.1.1/dist/modest-ui.min.css" integrity="sha384-vvWqIunAFUNzSlUJFi2LxSP3dtAJihQNvA5hIyKE5yfEhMBvfi4CMbOkUC0muP4s" crossorigin="anonymous" />
</head>
<body class="mdst-ui">
<h1>{$code} {$escapedStatusText}</h1><p>{$escapedMessage}</p>{$list}
</body>
</html>
HTML;
    }

    /** @param list<array{message: string, path: string}> $errors */
    private function renderErrors(array $errors): string
    {
        if ($errors === []) {
            return '';
        }

        $items = '';
        foreach ($errors as $error) {
            $items .= '<li>' . htmlspecialchars($error['path'] . ': ' . $error['message'], ENT_QUOTES) . '</li>';
        }

        return "<ul>{$items}</ul>";
    }
}
