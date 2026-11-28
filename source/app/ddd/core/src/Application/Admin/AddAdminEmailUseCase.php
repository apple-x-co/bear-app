<?php

declare(strict_types=1);

namespace AppCore\Application\Admin;

use AppCore\Attribute\AdminBaseUrl;
use AppCore\Domain\Admin\AdminEmail;
use AppCore\Domain\Admin\AdminEmailAddressCheckerInterface;
use AppCore\Domain\Admin\AdminEmailAlreadyExistsException;
use AppCore\Domain\Admin\AdminRepositoryInterface;
use AppCore\Domain\Admin\EmailUrlSignature;
use AppCore\Domain\Admin\NewAdminEmail;
use AppCore\Domain\LoggerInterface;
use AppCore\Domain\Mail\Address;
use AppCore\Domain\Mail\AddressInterface;
use AppCore\Domain\Mail\Email;
use AppCore\Domain\Mail\TransportInterface;
use AppCore\Domain\UrlSignature\UrlSignatureEncrypterInterface;
use BEAR\Sunday\Extension\Router\RouterInterface;
use DateTimeImmutable;
use Ray\Di\Di\Named;
use Throwable;

use function array_reduce;
use function array_values;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class AddAdminEmailUseCase
{
    /** @SuppressWarnings("PHPMD.LongVariable") */
    public function __construct(
        #[Named('admin')]
        private AddressInterface $adminAddress,
        #[AdminBaseUrl]
        private string $adminBaseUrl,
        private AdminEmailAddressCheckerInterface $adminEmailAddressChecker,
        private AdminRepositoryInterface $adminRepository,
        #[Named('admin')]
        private LoggerInterface $logger,
        #[Named('SMTP')]
        private TransportInterface $transport,
        private RouterInterface $router,
        private UrlSignatureEncrypterInterface $urlSignatureEncrypter,
    ) {
    }

    /** @throws AdminEmailAlreadyExistsException いずれかの管理者（自分も含む）がすでに使っている. */
    public function execute(AddAdminEmailInputData $inputData): void
    {
        if ($this->adminEmailAddressChecker->exists($inputData->emailAddress)) {
            throw new AdminEmailAlreadyExistsException($inputData->emailAddress);
        }

        $admin = $this->adminRepository->findById($inputData->adminId);

        $admin = $admin->addEmail(new NewAdminEmail($inputData->emailAddress));
        $this->adminRepository->update($admin);

        $expiresAt = (new DateTimeImmutable())->modify('+10 minutes');
        $emailUrlSignature = new EmailUrlSignature(
            $inputData->adminId,
            $expiresAt,
            $inputData->emailAddress,
        );
        $encrypted = $this->urlSignatureEncrypter->encrypt($emailUrlSignature);

        $this->transport->send(
            (new Email())
                ->setFrom($this->adminAddress)
                ->setTo([new Address($inputData->emailAddress)])
                ->setTemplateId('admin_email_verification')
                ->setTemplateVars([
                    'displayName' => $admin->displayName,
                    'expiresAt' => $expiresAt,
                    'adminBaseUrl' => $this->adminBaseUrl,
                    'verificationPathName' => $this->router->generate(
                        '/admin/email-verify',
                        ['signature' => $encrypted],
                    ),
                ]),
        );

        $notifyAddresses = array_values(
            array_reduce(
                $admin->emails,
                static function (array $carry, AdminEmail|NewAdminEmail $item) {
                    if ($item->verifiedDate === null) {
                        return $carry;
                    }

                    $carry[] = new Address($item->emailAddress);

                    return $carry;
                },
                [],
            ),
        );

        if (empty($notifyAddresses)) {
            return;
        }

        try {
            $this->transport->send(
                (new Email())
                    ->setFrom($this->adminAddress)
                    ->setTo($notifyAddresses)
                    ->setTemplateId('admin_email_created')
                    ->setTemplateVars([
                        'displayName' => $admin->displayName,
                        'emailAddress' => $inputData->emailAddress,
                    ]),
            );
        } catch (Throwable $throwable) {
            $this->logger->log((string) $throwable);
        }
    }
}
