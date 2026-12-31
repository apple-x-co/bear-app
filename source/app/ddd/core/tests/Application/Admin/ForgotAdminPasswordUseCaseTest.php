<?php

declare(strict_types=1);

namespace AppCore\Application\Admin;

use AppCore\Domain\Admin\PasswordResetUrlSignature;
use AppCore\Domain\Mail\Address;
use AppCore\Domain\Mail\TransportInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use AppCore\Domain\UrlSignature\UrlSignatureEncrypterInterface;
use AppCore\Domain\UrlSignature\UrlSignatureInterface;
use AppCore\Infrastructure\Entity\AdminEntity;
use AppCore\Infrastructure\Query\AdminQueryInterface;
use AppCore\Infrastructure\Query\VerificationCodeCommandInterface;
use AppCore\Infrastructure\Shared\SecureRandom;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

use function strlen;

final class ForgotAdminPasswordUseCaseTest extends TestCase
{
    public function testSignatureMatchesCurrentPassword(): void
    {
        $now = new DateTimeImmutable();
        $signature = $this->issuedSignature(new AdminEntity(1, 'admin', 'current-hash', 'Admin', 1, $now, $now, 1), 1);

        $this->assertTrue($signature->matches('current-hash'));
    }

    /** 登録のないアドレスでも、同じ長さの署名を作る。メールは送らない */
    public function testUnregisteredAddressGetsSameShapeOfSignature(): void
    {
        $now = new DateTimeImmutable();
        $registered = $this->issuedSignature(new AdminEntity(1, 'admin', 'current-hash', 'Admin', 1, $now, $now, 1), 1);
        $unregistered = $this->issuedSignature(null, 0);

        $this->assertSame(strlen($registered->serialize('abc')), strlen($unregistered->serialize('abc')));
    }

    private function issuedSignature(AdminEntity|null $admin, int $mailCount): PasswordResetUrlSignature
    {
        $adminQuery = $this->createStub(AdminQueryInterface::class);
        $adminQuery->method('itemByEmailAddress')->willReturn($admin);
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->exactly($mailCount))->method('send');
        $command = $this->createStub(VerificationCodeCommandInterface::class);
        $command->method('add')->willReturn(['uuid' => 'uuid']);

        $issued = null;
        $encrypter = $this->createStub(UrlSignatureEncrypterInterface::class);
        $encrypter->method('encrypt')->willReturnCallback(
            static function (UrlSignatureInterface $urlSignature) use (&$issued): string {
                $issued = $urlSignature;

                return 'encrypted';
            },
        );

        (new ForgotAdminPasswordUseCase(
            new Address('from@example.com'),
            $adminQuery,
            new SecureRandom('salt'),
            $transport,
            $this->createStub(AdminUriBuilderInterface::class),
            $command,
            $encrypter,
        ))->execute(new ForgotAdminPasswordInputData('admin@example.com'));

        $this->assertInstanceOf(PasswordResetUrlSignature::class, $issued);

        return $issued;
    }
}
