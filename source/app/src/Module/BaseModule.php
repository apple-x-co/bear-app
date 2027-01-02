<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Module;

use AppCore\Application\Admin as AdminUseCase;
use AppCore\Application\Command as CommandUseCase;
use AppCore\Application\GetVerificationCodeUseCase;
use AppCore\Application\VerifyVerificationCodeUseCase;
use AppCore\Attribute\AdminBaseUrl;
use AppCore\Attribute\AdminStaticBaseUrl;
use AppCore\Attribute\EmailDir;
use AppCore\Attribute\EncryptPass;
use AppCore\Attribute\HashSalt;
use AppCore\Attribute\Japanese;
use AppCore\Attribute\LangDir;
use AppCore\Attribute\LangOverrideDir;
use AppCore\Attribute\PublicBaseUrl;
use AppCore\Attribute\PublicStaticBaseUrl;
use AppCore\Attribute\ServiceName;
use AppCore\Attribute\TrustXForwardedFor;
use AppCore\Domain\Admin\AdminEmailAddressCheckerInterface;
use AppCore\Domain\Admin\AdminPasswordUpdaterInterface;
use AppCore\Domain\Admin\AdminRepositoryInterface;
use AppCore\Domain\AdminPermission\AdminPermissionRepositoryInterface;
use AppCore\Domain\Document\DocumentReaderInterface;
use AppCore\Domain\Encrypter\EncrypterInterface;
use AppCore\Domain\Hasher\PasswordHasher;
use AppCore\Domain\Hasher\PasswordHasherInterface;
use AppCore\Domain\Http\ClientIpResolverInterface;
use AppCore\Domain\Http\HttpClientInterface;
use AppCore\Domain\Language\LanguageFactoryInterface;
use AppCore\Domain\Language\LanguageInterface;
use AppCore\Domain\Locale\Locale;
use AppCore\Domain\LoggerInterface;
use AppCore\Domain\Mail\Address;
use AppCore\Domain\Mail\AddressInterface;
use AppCore\Domain\Mail\EmailConfig;
use AppCore\Domain\Mail\EmailConfigInterface;
use AppCore\Domain\Mail\PhpTemplateRenderer;
use AppCore\Domain\Mail\TemplateRendererInterface;
use AppCore\Domain\Mail\TransportInterface;
use AppCore\Domain\SecureRandom\SecureRandomInterface;
use AppCore\Domain\Throttle\ThrottleRepositoryInterface;
use AppCore\Domain\Uri\AdminStaticUriBuilderInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use AppCore\Domain\Uri\PublicStaticUriBuilderInterface;
use AppCore\Domain\Uri\PublicUriBuilderInterface;
use AppCore\Domain\UrlSignature\UrlSignatureEncrypterInterface;
use AppCore\Domain\User\UserRepositoryInterface;
use AppCore\Infrastructure\Persistence\AdminPermissionRepository;
use AppCore\Infrastructure\Persistence\AdminRepository;
use AppCore\Infrastructure\Persistence\ThrottleRepository;
use AppCore\Infrastructure\Persistence\UserRepository;
use AppCore\Infrastructure\Shared\AdminEmailAddressChecker;
use AppCore\Infrastructure\Shared\AdminLogger;
use AppCore\Infrastructure\Shared\AdminPasswordUpdater;
use AppCore\Infrastructure\Shared\CdnProvider;
use AppCore\Infrastructure\Shared\ClientIpResolver;
use AppCore\Infrastructure\Shared\CommandLogger;
use AppCore\Infrastructure\Shared\CompactEncrypter;
use AppCore\Infrastructure\Shared\DocumentReader;
use AppCore\Infrastructure\Shared\Encrypter;
use AppCore\Infrastructure\Shared\HttpClient;
use AppCore\Infrastructure\Shared\LangOverridePathResolver;
use AppCore\Infrastructure\Shared\LanguageFactory;
use AppCore\Infrastructure\Shared\QueueMail;
use AppCore\Infrastructure\Shared\SecureRandom;
use AppCore\Infrastructure\Shared\SmtpMail;
use AppCore\Infrastructure\Shared\UrlSignatureEncrypter;
use AppCore\Infrastructure\Shared\UserLogger;
use AppCore\Presentation\Uri\AdminStaticUriBuilder;
use AppCore\Presentation\Uri\AdminUriBuilder;
use AppCore\Presentation\Uri\PublicStaticUriBuilder;
use AppCore\Presentation\Uri\PublicUriBuilder;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\ClientInterface as GuzzleInterface;
use MyVendor\MyProject\Provider\JapaneseProvider;
use MyVendor\MyProject\Provider\PhpMailerProvider;
use MyVendor\MyProject\Provider\RequestLanguageProvider;
use MyVendor\MyProject\Provider\RequestLocaleProvider;
use MyVendor\MyProject\Provider\ServerRequestProvider;
use Override;
use PHPMailer\PHPMailer\PHPMailer;
use Psr\Http\Message\ServerRequestInterface;
use Ray\Di\AbstractModule;
use Ray\Di\Scope;

use function getenv;
use function parse_str;
use function random_bytes;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final class BaseModule extends AbstractModule
{
    public function __construct(
        private readonly string $appDir,
        AbstractModule|null $module = null,
    ) {
        parent::__construct($module);
    }

    #[Override]
    protected function configure(): void
    {
        $this->core();
        $this->language();
        $this->logger();
        $this->url();
        $this->email();
        $this->repository();
        $this->usecase();

        $this->http();

        // TODO: AWS SKD の設定などはここで行う。ステージング環境や本番環境で必要な設定は ProdModule で行う。
    }

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    private function core(): void
    {
        $this->bind()->annotatedWith(ServiceName::class)->toInstance((string) getenv('SERVICE_NAME'));

        $this->bind()->annotatedWith(EncryptPass::class)->toInstance((string) getenv('ENCRYPT_PASS'));
        $this->bind(EncrypterInterface::class)->to(Encrypter::class)->in(Scope::SINGLETON);
        $this->bind(EncrypterInterface::class)->annotatedWith('compact')->to(CompactEncrypter::class)->in(Scope::SINGLETON);

        $this->bind()->annotatedWith(HashSalt::class)->toInstance(random_bytes(32));
        $this->bind(SecureRandomInterface::class)->to(SecureRandom::class)->in(Scope::SINGLETON);

        $this->bind(PasswordHasherInterface::class)->to(PasswordHasher::class)->in(Scope::SINGLETON);

        $this->bind(UrlSignatureEncrypterInterface::class)->to(UrlSignatureEncrypter::class)->in(Scope::SINGLETON);

        $this->bind(CdnProvider::class)->toInstance(CdnProvider::from((string) getenv('CDN_PROVIDER_NAME')));
        $this->bind()->annotatedWith(TrustXForwardedFor::class)->toInstance(getenv('TRUST_X_FORWARDED_FOR') === 'true');
    }

    public function language(): void
    {
        $this->bind()->annotatedWith(LangDir::class)->toInstance($this->appDir . '/var/lang');

        $langOverrideDir = (string) getenv('LANG_OVERRIDE_DIR');
        $this->bind()->annotatedWith(LangOverrideDir::class)->toInstance(
            $langOverrideDir === '' ? '' : $this->appDir . '/var/lang/' . $langOverrideDir,
        );

        $this->bind(LangOverridePathResolver::class)->in(Scope::SINGLETON);

        $this->bind(LanguageInterface::class)->annotatedWith(Japanese::class)->toProvider(JapaneseProvider::class)->in(Scope::SINGLETON);
        $this->bind(LanguageInterface::class)->toProvider(RequestLanguageProvider::class);
        $this->bind(LanguageFactoryInterface::class)->to(LanguageFactory::class)->in(Scope::SINGLETON);

        $this->bind(DocumentReaderInterface::class)->to(DocumentReader::class)->in(Scope::SINGLETON);
    }

    private function logger(): void
    {
        $this->bind(LoggerInterface::class)->annotatedWith('admin')->to(AdminLogger::class)->in(Scope::SINGLETON);
        $this->bind(LoggerInterface::class)->annotatedWith('command')->to(CommandLogger::class)->in(Scope::SINGLETON);
        $this->bind(LoggerInterface::class)->annotatedWith('user')->to(UserLogger::class)->in(Scope::SINGLETON);
    }

    private function url(): void
    {
        $this->bind()->annotatedWith(AdminStaticBaseUrl::class)->toInstance(getenv('ADMIN_STATIC_BASE_URL'));
        $this->bind()->annotatedWith(AdminBaseUrl::class)->toInstance(getenv('ADMIN_BASE_URL'));
        $this->bind()->annotatedWith(PublicStaticBaseUrl::class)->toInstance(getenv('PUBLIC_STATIC_BASE_URL'));
        $this->bind()->annotatedWith(PublicBaseUrl::class)->toInstance(getenv('PUBLIC_BASE_URL'));

        $this->bind(AdminStaticUriBuilderInterface::class)->to(AdminStaticUriBuilder::class)->in(Scope::SINGLETON);
        $this->bind(AdminUriBuilderInterface::class)->to(AdminUriBuilder::class)->in(Scope::SINGLETON);
        $this->bind(PublicStaticUriBuilderInterface::class)->to(PublicStaticUriBuilder::class)->in(Scope::SINGLETON);
        $this->bind(PublicUriBuilderInterface::class)->to(PublicUriBuilder::class)->in(Scope::SINGLETON);
    }

    private function email(): void
    {
        $this->bind()->annotatedWith('admin_address_email')->toInstance(getenv('ADMIN_EMAIL_ADDRESS'));
        $this->bind()->annotatedWith('admin_address_name')->toInstance('ADMINISTRATOR');
        $this->bind(AddressInterface::class)
             ->annotatedWith('admin')
             ->toConstructor(Address::class, [
                 'email' => 'admin_address_email',
                 'name' => 'admin_address_name',
             ])
             ->in(Scope::SINGLETON);

        $this->bind()->annotatedWith('smtp_hostname')->toInstance(getenv('SMTP_HOST'));
        $this->bind()->annotatedWith('smtp_port')->toInstance((int) getenv('SMTP_PORT'));
        $this->bind()->annotatedWith('smtp_username')->toInstance(getenv('SMTP_USER'));
        $this->bind()->annotatedWith('smtp_password')->toInstance(getenv('SMTP_PASS'));
        $smtpOptions = [];
        parse_str((string) getenv('SMTP_OPTION'), $smtpOptions);
        $this->bind()->annotatedWith('smtp_options')->toInstance($smtpOptions);
        $this->bind(EmailConfigInterface::class)
             ->annotatedWith('default')
             ->toConstructor(EmailConfig::class, [
                 'hostname' => 'smtp_hostname',
                 'port' => 'smtp_port',
                 'username' => 'smtp_username',
                 'password' => 'smtp_password', // @security-ignore
                 'options' => 'smtp_options',
             ])
             ->in(Scope::SINGLETON);
        $this->bind(PHPMailer::class)->toProvider(PhpMailerProvider::class)->in(Scope::SINGLETON);

        $this->bind()->annotatedWith(EmailDir::class)->toInstance($this->appDir . '/var/email');
        $this->bind(TransportInterface::class)->annotatedWith('SMTP')->to(SmtpMail::class)->in(Scope::SINGLETON);
        $this->bind(TransportInterface::class)->annotatedWith('queue')->to(QueueMail::class)->in(Scope::SINGLETON);

        $this->bind(TemplateRendererInterface::class)->to(PhpTemplateRenderer::class)->in(Scope::SINGLETON);
    }

    private function repository(): void
    {
        $this->bind(AdminEmailAddressCheckerInterface::class)->to(AdminEmailAddressChecker::class)->in(Scope::SINGLETON);
        $this->bind(AdminPasswordUpdaterInterface::class)->to(AdminPasswordUpdater::class)->in(Scope::SINGLETON);
        $this->bind(AdminPermissionRepositoryInterface::class)->to(AdminPermissionRepository::class)->in(Scope::SINGLETON);
        $this->bind(AdminRepositoryInterface::class)->to(AdminRepository::class)->in(Scope::SINGLETON);
        $this->bind(ThrottleRepositoryInterface::class)->to(ThrottleRepository::class)->in(Scope::SINGLETON);
        $this->bind(UserRepositoryInterface::class)->to(UserRepository::class)->in(Scope::SINGLETON);
    }

    private function usecase(): void
    {
        $this->bind(AdminUseCase\AddAdminEmailUseCase::class)->in(Scope::SINGLETON);
        $this->bind(AdminUseCase\CreateAdminUseCase::class)->in(Scope::SINGLETON);
        $this->bind(AdminUseCase\DeleteAdminEmailUseCase::class)->in(Scope::SINGLETON);
        $this->bind(AdminUseCase\DeleteAdminUseCase::class)->in(Scope::SINGLETON);
        $this->bind(AdminUseCase\ForgotAdminPasswordUseCase::class)->in(Scope::SINGLETON);
        $this->bind(AdminUseCase\GetAdminUseCase::class)->in(Scope::SINGLETON);
        $this->bind(AdminUseCase\ResetAdminPasswordUseCase::class)->in(Scope::SINGLETON);
        $this->bind(AdminUseCase\SendAdminSignUpCodeUseCase::class)->in(Scope::SINGLETON);
        $this->bind(AdminUseCase\UpdateAdminPasswordUseCase::class)->in(Scope::SINGLETON);
        $this->bind(AdminUseCase\VerifyAdminEmailUseCase::class)->in(Scope::SINGLETON);
        $this->bind(AdminUseCase\VerifyPasswordResetUrlUseCase::class)->in(Scope::SINGLETON);
        $this->bind(AdminUseCase\VerifyUrlSignatureUseCase::class)->in(Scope::SINGLETON);

        $this->bind(CommandUseCase\ImportBadPasswordUseCase::class)->in(Scope::SINGLETON);
        $this->bind(CommandUseCase\SendEmailQueueUseCase::class)->in(Scope::SINGLETON);

        $this->bind(GetVerificationCodeUseCase::class)->in(Scope::SINGLETON);
        $this->bind(VerifyVerificationCodeUseCase::class)->in(Scope::SINGLETON);
    }

    private function http(): void
    {
        $this->bind()->annotatedWith('http_client_config')->toInstance(['verify' => false]);
        $this->bind(GuzzleInterface::class)->toConstructor(
            Guzzle::class,
            ['config' => 'http_client_config'],
        );

        $this->bind(HttpClientInterface::class)->to(HttpClient::class)->in(Scope::SINGLETON);

        $this->bind(ServerRequestInterface::class)->toProvider(ServerRequestProvider::class);
        $this->bind(Locale::class)->toProvider(RequestLocaleProvider::class);
        $this->bind(ClientIpResolverInterface::class)->to(ClientIpResolver::class)->in(Scope::SINGLETON);
    }
}
