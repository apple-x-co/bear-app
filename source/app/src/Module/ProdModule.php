<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Module;

use BEAR\Package\AbstractAppModule;
use BEAR\Package\Context\ProdModule as PackageProdModule;
use BEAR\Package\Provide\Error\ErrorPageFactoryInterface;
use BEAR\QueryRepository\CacheVersionModule;
use BEAR\Resource\Module\OptionsMethodModule;
use MyVendor\MyProject\Provide\Error\ProdAppErrorPageFactory;
use MyVendor\MyProject\TemplateEngine\QiqProdModule;
use Override;

use function time;

final class ProdModule extends AbstractAppModule
{
    #[Override]
    protected function configure(): void
    {
        $this->install(new QiqProdModule($this->appMeta->appDir . '/var/tmp'));

        // 想定外の例外のエラー応答を vnd.error（AppErrorPage）で作る。
        // PackageProdModule も ErrorPageFactoryInterface を束縛するので、それより前に書く
        $this->bind(ErrorPageFactoryInterface::class)->to(ProdAppErrorPageFactory::class);

        $this->install(new PackageProdModule());
        $this->override(new OptionsMethodModule());
        $this->install(new CacheVersionModule((string) time()));

        // 本番では Remember me の Cookie を HTTPS でだけ送る
        $this->bind()->annotatedWith('remember_cookie_secure')->toInstance(true);

        // 本番ではエラー応答に例外のメッセージ（内部の URI やクラス名）を出さない
        $this->bind()->annotatedWith('error_hide_message')->toInstance(true);

        // TODO: install memcached or redis
    }
}
