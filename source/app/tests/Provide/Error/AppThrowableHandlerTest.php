<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Provide\Error;

use BEAR\Resource\Exception\ResourceNotFoundException;
use BEAR\Resource\ResourceObject;
use BEAR\Sunday\Extension\Error\ErrorInterface;
use BEAR\Sunday\Extension\Router\RouterMatch;
use BEAR\Sunday\Extension\Transfer\TransferInterface;
use Exception;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;

use function json_decode;

use const JSON_THROW_ON_ERROR;

final class AppThrowableHandlerTest extends TestCase
{
    private ResourceObject|null $transferred = null;
    private Exception|null $delegated = null; // phpcs:ignore SlevomatCodingStandard.Exceptions.ReferenceThrowableOnly.ReferencedGeneralException
    private bool $fallbackTransferred = false;
    private AppThrowableHandler $handler;

    #[Override]
    protected function setUp(): void
    {
        $responder = new class ($this->transferred) implements TransferInterface {
            /** @param-out ResourceObject|null $ro */
            public function __construct(private ResourceObject|null &$ro)
            {
            }

            /** @param array<string, mixed> $server */
            #[Override]
            public function __invoke(ResourceObject $ro, array $server): void
            {
                $this->ro = $ro;
            }
        };
        $fallback = new class ($this->delegated, $this->fallbackTransferred) implements ErrorInterface {
            public function __construct(
                private Exception|null &$e, // phpcs:ignore SlevomatCodingStandard.Exceptions.ReferenceThrowableOnly.ReferencedGeneralException
                private bool &$transferred,
            ) {
            }

            #[Override]
            public function handle(Exception $e, RouterMatch $request): static // phpcs:ignore SlevomatCodingStandard.Exceptions.ReferenceThrowableOnly.ReferencedGeneralException
            {
                $this->e = $e;

                return $this;
            }

            #[Override]
            public function transfer(): void
            {
                $this->transferred = true;
            }
        };

        $this->handler = new AppThrowableHandler($responder, $fallback, new ExceptionStatusMapper(true));
    }

    public function testSchemaError(): void
    {
        $this->handler->handle(ExceptionStatusMapperTest::schemaException(), new RouterMatch('post', '/foo'))->transfer();

        $this->assertInstanceOf(ResourceObject::class, $this->transferred);
        $this->assertSame(400, $this->transferred->code);
        $this->assertSame('application/vnd.error+json', $this->transferred->headers['Content-Type']);
        $this->assertSame([
            'message' => 'Bad Request',
            'total' => 2,
            '_links' => ['about' => ['href' => '/foo']],
            '_embedded' => [
                'errors' => [
                    ['message' => 'The property name is required', 'path' => '/name'],
                    ['message' => 'The property city is required', 'path' => '/home/city'],
                ],
            ],
        ], json_decode($this->transferred->toString(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testNotFound(): void
    {
        $this->handler->handle(new ResourceNotFoundException('app://self/no-such', 404), new RouterMatch('get', 'app://self/no-such'))->transfer();

        $this->assertInstanceOf(ResourceObject::class, $this->transferred);
        $this->assertSame(404, $this->transferred->code);
        $this->assertSame([
            'message' => 'Not Found',
            '_links' => ['about' => ['href' => '/no-such']],
        ], json_decode($this->transferred->toString(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testUnexpectedExceptionIsDelegated(): void
    {
        $e = new RuntimeException('unexpected');
        $this->handler->handle($e, new RouterMatch('get', '/index'))->transfer();

        $this->assertNull($this->transferred);
        $this->assertSame($e, $this->delegated);
        $this->assertTrue($this->fallbackTransferred);
    }

    public function testErrorIsWrappedBeforeDelegation(): void
    {
        $this->handler->handle(new TypeError('type'), new RouterMatch('get', '/index'))->transfer();

        $this->assertNull($this->transferred);
        $this->assertInstanceOf(Exception::class, $this->delegated); // phpcs:ignore SlevomatCodingStandard.Exceptions.ReferenceThrowableOnly.ReferencedGeneralException
        $this->assertInstanceOf(TypeError::class, $this->delegated->getPrevious());
        $this->assertTrue($this->fallbackTransferred);
    }
}
