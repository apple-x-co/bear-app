<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Provide\Error;

use AppCore\Domain\Admin\AdminNotFoundException;
use AppCore\Domain\Auth\ForbiddenException;
use AppCore\Domain\Auth\UnauthorizedException;
use AppCore\Domain\Mail\TemplateNotFoundException;
use BEAR\Resource\Exception\JsonSchemaRequestException;
use BEAR\Resource\Exception\MethodNotAllowedException;
use BEAR\Resource\Exception\ResourceNotFoundException;
use BEAR\Resource\JsonSchema\ConstraintViolation;
use BEAR\Resource\JsonSchema\JsonSchemaError;
use BEAR\Resource\JsonSchema\JsonSchemaErrors;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ExceptionStatusMapperTest extends TestCase
{
    public function testStatus(): void
    {
        $mapper = new ExceptionStatusMapper(false);

        $this->assertSame(400, $mapper->status(self::schemaException()));
        $this->assertSame(404, $mapper->status(new ResourceNotFoundException('app://self/foo', 404)));
        $this->assertSame(405, $mapper->status(new MethodNotAllowedException('Foo::onDelete()', 405)));
        $this->assertNull($mapper->status(new RuntimeException('unexpected')));
    }

    public function testDomainNotFoundIsNotFound(): void
    {
        $this->assertSame(404, (new ExceptionStatusMapper(false))->status(new AdminNotFoundException('1')));
    }

    public function testUnauthorized(): void
    {
        $mapper = new ExceptionStatusMapper(false);

        $this->assertSame(401, $mapper->status(new UnauthorizedException()));
        $this->assertSame('Unauthorized', $mapper->message(new UnauthorizedException(), 401));
    }

    public function testForbidden(): void
    {
        $this->assertSame(403, (new ExceptionStatusMapper(false))->status(new ForbiddenException('settings,Read')));
        $this->assertSame('settings,Read', (new ExceptionStatusMapper(false))->message(new ForbiddenException('settings,Read'), 403));
        $this->assertSame('Forbidden', (new ExceptionStatusMapper(true))->message(new ForbiddenException('settings,Read'), 403));
    }

    public function testServerSideNotFoundIsUnexpected(): void
    {
        // メールテンプレートが無いのはサーバー側の不具合なので 404 にしない
        $this->assertNull((new ExceptionStatusMapper(false))->status(new TemplateNotFoundException('/path/to/template')));
    }

    public function testMessageShowsExceptionMessageByDefault(): void
    {
        $mapper = new ExceptionStatusMapper(false);

        $this->assertSame('app://self/foo', $mapper->message(new ResourceNotFoundException('app://self/foo', 404), 404));
    }

    public function testMessageHidesExceptionMessageInProd(): void
    {
        $mapper = new ExceptionStatusMapper(true);

        $this->assertSame('Not Found', $mapper->message(new ResourceNotFoundException('app://self/foo', 404), 404));
    }

    public function testSchemaErrorMessageIsStatusText(): void
    {
        $this->assertSame('Bad Request', (new ExceptionStatusMapper(false))->message(self::schemaException(), 400));
    }

    public function testErrors(): void
    {
        $mapper = new ExceptionStatusMapper(true);

        $this->assertSame([
            ['message' => 'The property name is required', 'path' => '/name'],
            ['message' => 'The property city is required', 'path' => '/home/city'],
        ], $mapper->errors(self::schemaException()));
        $this->assertSame([], $mapper->errors(new ResourceNotFoundException('app://self/foo', 404)));
    }

    public static function schemaException(): JsonSchemaRequestException
    {
        return new JsonSchemaRequestException(
            '[name] The property name is required; [home.city] The property city is required; by /path/to/schema.json',
            400,
            new JsonSchemaErrors([
                new JsonSchemaError('name', '/name', 'The property name is required', new ConstraintViolation('required', [])),
                new JsonSchemaError('home.city', '/home/city', 'The property city is required', new ConstraintViolation('required', [])),
            ]),
        );
    }
}
