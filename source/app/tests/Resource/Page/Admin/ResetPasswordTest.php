<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin;

use AppCore\Domain\Auth\AdminContextInterface;
use AppCore\Domain\UrlSignature\UrlSignature;
use AppCore\Domain\UrlSignature\UrlSignatureEncrypterInterface;
use BEAR\Resource\ResourceInterface;
use DateTimeImmutable;
use MyVendor\MyProject\Injector;
use Override;
use PHPUnit\Framework\TestCase;
use Ray\Di\InjectorInterface;

final class ResetPasswordTest extends TestCase
{
    private InjectorInterface $injector;
    private ResourceInterface $resource;

    #[Override]
    protected function setUp(): void
    {
        $this->injector = Injector::getInstance('html-app');
        $this->resource = $this->injector->getInstance(ResourceInterface::class);
    }

    public function testOnGetWithBrokenSignature(): void
    {
        $ro = $this->resource->get('page://self/admin/reset-password', ['signature' => 'broken']);

        $this->assertSame(303, $ro->code);
        $this->assertStringEndsWith('/error', $ro->headers['Location']);
        $this->assertSame('admin.reset_password.decrypt_error', $this->errorMessage());
    }

    public function testOnGetWithExpiredSignature(): void
    {
        $ro = $this->resource->get('page://self/admin/reset-password', ['signature' => $this->expiredSignature()]);

        $this->assertSame(303, $ro->code);
        $this->assertStringEndsWith('/error', $ro->headers['Location']);
        $this->assertSame('admin.reset_password.expired', $this->errorMessage());
    }

    private function expiredSignature(): string
    {
        $encrypter = $this->injector->getInstance(UrlSignatureEncrypterInterface::class);

        return $encrypter->encrypt(new UrlSignature(new DateTimeImmutable('-1 minute'), 'admin@example.com'));
    }

    private function errorMessage(): mixed
    {
        return $this->injector->getInstance(AdminContextInterface::class)->getSessionValue('error:message');
    }
}
