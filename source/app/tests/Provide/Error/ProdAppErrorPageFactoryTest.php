<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Provide\Error;

use BEAR\Package\Provide\Error\LogRef;
use BEAR\Sunday\Extension\Router\RouterMatch;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function json_decode;

use const JSON_THROW_ON_ERROR;

final class ProdAppErrorPageFactoryTest extends TestCase
{
    public function testInternalServerError(): void
    {
        $e = new LogicException('SQLSTATE[HY000] secret detail');
        $page = (new ProdAppErrorPageFactory())->newInstance($e, new RouterMatch('get', '/index'));

        $this->assertSame(500, $page->code);
        $this->assertSame('application/vnd.error+json', $page->headers['Content-Type']);
        $this->assertSame([
            'message' => 'Internal Server Error',
            'logref' => (string) new LogRef($e),
            '_links' => ['about' => ['href' => '/index']],
        ], json_decode($page->toString(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testRuntimeExceptionIsServiceUnavailable(): void
    {
        $page = (new ProdAppErrorPageFactory())->newInstance(new RuntimeException('db down'), new RouterMatch('get', '/index'));

        $this->assertSame(503, $page->code);
        $this->assertSame('Service Unavailable', json_decode($page->toString(), true, 512, JSON_THROW_ON_ERROR)['message']);
    }
}
