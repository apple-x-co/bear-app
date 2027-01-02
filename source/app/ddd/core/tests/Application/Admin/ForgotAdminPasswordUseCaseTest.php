<?php

declare(strict_types=1);

namespace AppCore\Application\Admin;

use AppCore\Domain\Admin\PasswordResetUrlSignature;
use AppCore\Domain\Mail\Address;
use AppCore\Domain\Mail\Email;
use AppCore\Domain\Mail\TransportInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use AppCore\Domain\UrlSignature\UrlSignatureEncrypterInterface;
use AppCore\Domain\UrlSignature\UrlSignatureInterface;
use AppCore\Infrastructure\Entity\AdminVerifiedEmailEntity;
use AppCore\Infrastructure\Query\AdminQueryInterface;
use AppCore\Infrastructure\Query\VerificationCodeCommandInterface;
use AppCore\Infrastructure\Shared\SecureRandom;
use PHPUnit\Framework\TestCase;

use function strlen;

final class ForgotAdminPasswordUseCaseTest extends TestCase
{
    public function testSignatureMatchesCurrentPassword(): void
    {
        $signature = $this->issuedSignature($this->admin('admin@example.com'), 1);

        $this->assertTrue($signature->matches('current-hash'));
    }

    /** 登録のないアドレスや未確認のアドレスでも、同じ長さの署名を作る。メールは送らない */
    public function testUnregisteredAddressGetsSameShapeOfSignature(): void
    {
        $registered = $this->issuedSignature($this->admin('admin@example.com'), 1);
        $unregistered = $this->issuedSignature(null, 0);

        $this->assertSame(strlen($registered->serialize('abc')), strlen($unregistered->serialize('abc')));
    }

    /** DB の照合順序で、アクセント記号だけが違うアドレス（á と a）の管理者が見つかっても、メールを送らない */
    public function testLookalikeAddressIsTreatedAsUnregistered(): void
    {
        $signature = $this->issuedSignature($this->admin('admin@exámple.com'), 0);

        $this->assertFalse($signature->matches('current-hash'));
    }

    /** 大文字と小文字だけが違うときは、登録されているアドレスにメールを送り、署名にもそのアドレスを使う */
    public function testCaseVariantUsesRegisteredAddress(): void
    {
        $signature = $this->issuedSignature($this->admin('Admin@Example.com'), 1);

        $this->assertSame('Admin@Example.com', $signature->address);
        $this->assertTrue($signature->matches('current-hash'));
    }

    private function admin(string $emailAddress): AdminVerifiedEmailEntity
    {
        return new AdminVerifiedEmailEntity(1, 'current-hash', 'Admin', 1, $emailAddress);
    }

    private function issuedSignature(AdminVerifiedEmailEntity|null $admin, int $mailCount): PasswordResetUrlSignature
    {
        $adminQuery = $this->createStub(AdminQueryInterface::class);
        $adminQuery->method('itemByVerifiedEmailAddress')->willReturn($admin);
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->exactly($mailCount))
            ->method('send')
            ->with($this->callback(
                static fn (Email $email): bool => $email->getTo()[0]->getEmail() === $admin?->emailAddress,
            ));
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
