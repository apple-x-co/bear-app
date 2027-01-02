<?php

declare(strict_types=1);

namespace AppCore\Application\Admin;

use AppCore\Domain\Admin\Admin;
use AppCore\Domain\Admin\AdminEmail;
use AppCore\Domain\Admin\AdminRepositoryInterface;
use AppCore\Domain\Hasher\PasswordHasherInterface;
use AppCore\Domain\LoggerInterface;
use AppCore\Domain\Mail\Address;
use AppCore\Domain\Mail\Email;
use AppCore\Domain\Mail\TransportInterface;
use AppCore\Infrastructure\Query\AdminPasswordUpdateInterface;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class UpdateAdminPasswordUseCaseTest extends TestCase
{
    /** 未確認のアドレスは他人のものかもしれないので、確認済みのアドレスにだけ通知する */
    public function testNotifiesOnlyVerifiedAddresses(): void
    {
        $now = new DateTimeImmutable();
        $adminRepository = $this->createStub(AdminRepositoryInterface::class);
        $adminRepository->method('findById')->willReturn(new Admin(1, 'admin', 'hash', 'Admin', true, [
            new AdminEmail(1, 'unverified@example.com', null, $now, $now),
            new AdminEmail(2, 'verified1@example.com', $now, $now, $now),
            new AdminEmail(3, 'verified2@example.com', $now, $now, $now),
        ], $now, $now));

        $sentAddresses = [];
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willReturnCallback(
            static function (Email $email) use (&$sentAddresses): void {
                $sentAddresses[] = $email->getTo()[0]->getEmail();
            },
        );

        (new UpdateAdminPasswordUseCase(
            new Address('from@example.com'),
            $adminRepository,
            $this->createStub(AdminPasswordUpdateInterface::class),
            $this->createStub(PasswordHasherInterface::class),
            $this->createStub(LoggerInterface::class),
            $transport,
        ))->execute(new UpdateAdminPasswordInputData(1, 'admin', 'new-password'));

        $this->assertSame(['verified1@example.com', 'verified2@example.com'], $sentAddresses);
    }
}
