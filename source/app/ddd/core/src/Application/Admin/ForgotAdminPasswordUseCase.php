<?php

declare(strict_types=1);

namespace AppCore\Application\Admin;

use AppCore\Domain\Admin\PasswordResetUrlSignature;
use AppCore\Domain\Mail\Address;
use AppCore\Domain\Mail\AddressInterface;
use AppCore\Domain\Mail\Email;
use AppCore\Domain\Mail\TransportInterface;
use AppCore\Domain\SecureRandom\SecureRandomInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use AppCore\Domain\UrlSignature\UrlSignatureEncrypterInterface;
use AppCore\Infrastructure\Query\AdminQueryInterface;
use AppCore\Infrastructure\Query\VerificationCodeCommandInterface;
use DateTimeImmutable;
use Ray\Di\Di\Named;

use function strtolower;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class ForgotAdminPasswordUseCase
{
    /** @SuppressWarnings("PHPMD.LongVariable") */
    public function __construct(
        #[Named('admin')]
        private AddressInterface $adminAddress,
        private AdminQueryInterface $adminQuery,
        private SecureRandomInterface $secureRandom,
        #[Named('SMTP')]
        private TransportInterface $transport,
        private AdminUriBuilderInterface $adminUriBuilder,
        private VerificationCodeCommandInterface $verificationCodeCommand,
        private UrlSignatureEncrypterInterface $urlSignatureEncrypter,
    ) {
    }

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    public function execute(ForgotAdminPasswordInputData $inputData): ForgotAdminPasswordOutputData
    {
        $expiresAt = (new DateTimeImmutable())->modify('+10 minutes');
        $code = $this->secureRandom->randomNumbers(12);

        // 登録されていないアドレスと未確認のアドレスにはメールを送らない。それ以外は同じ処理にして、画面の動きから登録状況が分からないようにする
        $adminEntity = $this->adminQuery->itemByVerifiedEmailAddress($inputData->emailAddress);
        // DB の照合順序（utf8mb4_0900_ai_ci）はアクセント記号と大文字・小文字を区別しないので、admin@exámple.com と入力しても
        // admin@example.com の管理者が見つかる。アクセント記号が違えば別人のアドレスなので、登録されていないアドレスとして扱う。
        // 大文字・小文字だけの違いは、同じアドレスとみなす
        if ($adminEntity !== null && strtolower($adminEntity->emailAddress) !== strtolower($inputData->emailAddress)) {
            $adminEntity = null;
        }

        // メールの宛先と署名には、入力されたアドレスではなく、登録されているアドレスを使う
        $emailAddress = $adminEntity === null ? $inputData->emailAddress : $adminEntity->emailAddress;

        if ($adminEntity !== null) {
            $this->transport->send(
                (new Email())
                    ->setFrom($this->adminAddress)
                    ->setTo([new Address($emailAddress)])
                    ->setTemplateId('admin_password_forgot')
                    ->setTemplateVars([
                        'displayName' => $adminEntity->displayName,
                        'expiresAt' => $expiresAt,
                        'code' => $code,
                    ]),
            );
        }

        // 登録されていないアドレスと未確認のアドレスでは、パスワードハッシュの代わりにランダムな値を使う
        $urlSignature = PasswordResetUrlSignature::issue(
            $expiresAt,
            $emailAddress,
            $adminEntity === null ? $this->secureRandom->alphabetNumeric(60) : $adminEntity->password,
        );
        $encrypted = $this->urlSignatureEncrypter->encrypt($urlSignature);

        $array = $this->verificationCodeCommand->add(
            $inputData->emailAddress,
            (string) $this->adminUriBuilder->build(
                '/reset-password',
                ['signature' => $encrypted],
            ),
            (string) $code,
            $expiresAt,
        );

        return new ForgotAdminPasswordOutputData(
            (string) $this->adminUriBuilder->build('/code-verify', ['uuid' => $array['uuid']]),
        );
    }
}
