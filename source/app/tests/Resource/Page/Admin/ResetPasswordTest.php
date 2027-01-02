<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin;

use AppCore\Application\Admin\ResetAdminPasswordUseCase;
use AppCore\Application\Admin\VerifyPasswordResetUrlUseCase;
use AppCore\Domain\Admin\PasswordResetUrlSignature;
use AppCore\Domain\Auth\AdminContextInterface;
use AppCore\Domain\ErrorNotice\ErrorNoticeStoreInterface;
use AppCore\Domain\Hasher\PasswordHasherInterface;
use AppCore\Domain\Mail\AddressInterface;
use AppCore\Domain\Mail\TransportInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use AppCore\Domain\UrlSignature\UrlSignature;
use AppCore\Domain\UrlSignature\UrlSignatureEncrypterInterface;
use AppCore\Infrastructure\Entity\AdminVerifiedEmailEntity;
use AppCore\Infrastructure\Query\AdminPasswordResetCommandInterface;
use AppCore\Infrastructure\Query\AdminQueryInterface;
use AppCore\Infrastructure\Query\AdminRememberCommandInterface;
use BEAR\Resource\ResourceInterface;
use DateTimeImmutable;
use MyVendor\MyProject\Injector;
use MyVendor\MyProject\InputQuery\Admin\ResetPasswordInput;
use Override;
use PHPUnit\Framework\TestCase;
use Ray\Di\InjectorInterface;
use Ray\MediaQuery\Result\AffectedRows;
use Ray\WebFormModule\FormInterface;
use RuntimeException;

use function parse_str;
use function parse_url;

use const PHP_URL_QUERY;

final class ResetPasswordTest extends TestCase
{
    private const string CURRENT_HASH = 'current-hash';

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
        $this->assertStringStartsWith($this->errorUrl() . '?id=', $ro->headers['Location']);
        $this->assertSame('admin.reset_password.decrypt_error', $this->errorMessage($ro->headers['Location']));
    }

    public function testOnGetWithExpiredSignature(): void
    {
        $ro = $this->resource->get('page://self/admin/reset-password', ['signature' => $this->expiredSignature()]);

        $this->assertSame(303, $ro->code);
        $this->assertStringStartsWith($this->errorUrl() . '?id=', $ro->headers['Location']);
        $this->assertSame('admin.reset_password.expired', $this->errorMessage($ro->headers['Location']));
    }

    public function testOnPostWithBrokenSignature(): void
    {
        $ro = $this->page()->onPost($this->input('broken'));

        $this->assertSame(303, $ro->code);
        $this->assertStringStartsWith($this->errorUrl() . '?id=', $ro->headers['Location']);
        $this->assertSame('admin.reset_password.decrypt_error', $this->errorMessage($ro->headers['Location']));
    }

    public function testOnPostWithExpiredSignature(): void
    {
        $ro = $this->page()->onPost($this->input($this->expiredSignature()));

        $this->assertSame(303, $ro->code);
        $this->assertStringStartsWith($this->errorUrl() . '?id=', $ro->headers['Location']);
        $this->assertSame('admin.reset_password.expired', $this->errorMessage($ro->headers['Location']));
    }

    public function testOnGetWithValidSignature(): void
    {
        $ro = $this->page($this->admin(self::CURRENT_HASH))->onGet($this->signature());

        $this->assertSame(200, $ro->code);
    }

    public function testOnGetWithUsedSignature(): void
    {
        $ro = $this->page($this->admin('changed-hash'))->onGet($this->signature());

        $this->assertSame(303, $ro->code);
        $this->assertSame('admin.reset_password.used', $this->errorMessage($ro->headers['Location']));
    }

    /** DB の障害は、署名のエラーとして扱わずにそのまま投げる（ログに残し、サーバーエラーにするため） */
    public function testOnGetDoesNotHideDatabaseFailure(): void
    {
        $adminQuery = $this->createStub(AdminQueryInterface::class);
        $adminQuery->method('itemByVerifiedEmailAddress')->willThrowException(new RuntimeException('DB is down'));
        $page = new ResetPassword(
            $this->injector->getInstance(AdminUriBuilderInterface::class),
            $this->injector->getInstance(ErrorNoticeStoreInterface::class),
            $this->injector->getInstance(FormInterface::class, 'admin_password_reset_form'),
            new VerifyPasswordResetUrlUseCase($adminQuery, $this->injector->getInstance(UrlSignatureEncrypterInterface::class)),
            $this->injector->getInstance(ResetAdminPasswordUseCase::class),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('DB is down');

        $page->onGet($this->signature());
    }

    public function testOnPostWithValidSignature(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->once())->method('send');
        $reset = $this->createMock(AdminPasswordResetCommandInterface::class);
        $reset->expects($this->once())
            ->method('__invoke')
            ->with(1, $this->anything(), 3)
            ->willReturn(new AffectedRows(1));
        $adminRememberCommand = $this->createMock(AdminRememberCommandInterface::class);
        $adminRememberCommand->expects($this->once())->method('deleteByAdminId')->with(1);

        $ro = $this->page($this->admin(self::CURRENT_HASH), $reset, $transport, $adminRememberCommand)->onPost($this->input($this->signature()));

        $this->assertSame(303, $ro->code);
        $this->assertSame($this->loginUrl(), $ro->headers['Location']);
    }

    public function testOnPostWithUsedSignature(): void
    {
        $ro = $this->page($this->admin('changed-hash'))->onPost($this->input($this->signature()));

        $this->assertSame(303, $ro->code);
        $this->assertSame('admin.reset_password.used', $this->errorMessage($ro->headers['Location']));
    }

    /** 確認した後に、同時に送信された別のリクエストが先に更新したとき */
    public function testOnPostWhenAnotherRequestUpdatedFirst(): void
    {
        $reset = $this->createStub(AdminPasswordResetCommandInterface::class);
        $reset->method('__invoke')->willReturn(new AffectedRows(0));

        $ro = $this->page($this->admin(self::CURRENT_HASH), $reset)->onPost($this->input($this->signature()));

        $this->assertSame(303, $ro->code);
        $this->assertSame('admin.reset_password.used', $this->errorMessage($ro->headers['Location']));
    }

    /** 登録のないアドレスや未確認のアドレスでも、登録のあるアドレスと同じ動きにする */
    public function testUnregisteredAddressBehavesLikeRegistered(): void
    {
        $this->assertSame(200, $this->page(null)->onGet($this->signature())->code);

        $ro = $this->page(null)->onPost($this->input($this->signature()));

        $this->assertSame(303, $ro->code);
        $this->assertSame($this->loginUrl(), $ro->headers['Location']);
    }

    /** DB の照合順序で、アクセント記号だけが違うアドレス（á と a）の管理者が見つかっても、登録のないアドレスと同じ動きにする */
    public function testLookalikeAddressBehavesLikeUnregistered(): void
    {
        $this->assertSame(
            200,
            $this->page($this->admin('changed-hash', 'admin@exámple.com'))->onGet($this->signature())->code,
        );

        $ro = $this->page($this->admin(self::CURRENT_HASH, 'admin@exámple.com'))->onPost($this->input($this->signature()));

        $this->assertSame(303, $ro->code);
        $this->assertSame($this->loginUrl(), $ro->headers['Location']);
    }

    /** 管理者登録の署名は、パスワードリセットには使えない */
    public function testSignUpSignatureIsRejected(): void
    {
        $signature = $this->injector->getInstance(UrlSignatureEncrypterInterface::class)->encrypt(
            new UrlSignature(new DateTimeImmutable('+10 minutes'), 'admin@example.com'),
        );
        $page = $this->page($this->admin(self::CURRENT_HASH));

        $this->assertSame(
            'admin.reset_password.decrypt_error',
            $this->errorMessage($page->onGet($signature)->headers['Location']),
        );
        $this->assertSame(
            'admin.reset_password.decrypt_error',
            $this->errorMessage($page->onPost($this->input($signature))->headers['Location']),
        );
    }

    /**
     * インターセプターを通さずに作る。onPost の #[FormValidation]（CSRF トークンの確認）と
     * #[Transactional] を飛ばして、署名の扱いだけを確かめるため。DB とメールは差し替え、指定しなければ呼ばれないことを確かめる
     */
    private function page(
        AdminVerifiedEmailEntity|null $admin = null,
        AdminPasswordResetCommandInterface|null $reset = null,
        TransportInterface|null $transport = null,
        AdminRememberCommandInterface|null $adminRememberCommand = null,
    ): ResetPassword {
        $adminQuery = $this->createStub(AdminQueryInterface::class);
        $adminQuery->method('itemByVerifiedEmailAddress')->willReturn($admin);
        if ($reset === null) {
            $reset = $this->createMock(AdminPasswordResetCommandInterface::class);
            $reset->expects($this->never())->method('__invoke');
        }

        if ($transport === null) {
            $transport = $this->createMock(TransportInterface::class);
            $transport->expects($this->never())->method('send');
        }

        if ($adminRememberCommand === null) {
            $adminRememberCommand = $this->createMock(AdminRememberCommandInterface::class);
            $adminRememberCommand->expects($this->never())->method('deleteByAdminId');
        }

        $encrypter = $this->injector->getInstance(UrlSignatureEncrypterInterface::class);

        $page = new ResetPassword(
            $this->injector->getInstance(AdminUriBuilderInterface::class),
            $this->injector->getInstance(ErrorNoticeStoreInterface::class),
            $this->injector->getInstance(FormInterface::class, 'admin_password_reset_form'),
            new VerifyPasswordResetUrlUseCase($adminQuery, $encrypter),
            new ResetAdminPasswordUseCase(
                $this->injector->getInstance(AddressInterface::class, 'admin'),
                $adminQuery,
                $reset,
                $adminRememberCommand,
                $this->injector->getInstance(PasswordHasherInterface::class),
                $transport,
                $encrypter,
            ),
        );
        $page->setAdminContext($this->injector->getInstance(AdminContextInterface::class));

        return $page;
    }

    private function input(string $signature): ResetPasswordInput
    {
        return new ResetPasswordInput('new-password', $signature, 'token', null);
    }

    private function admin(string $hashedPassword, string $emailAddress = 'admin@example.com'): AdminVerifiedEmailEntity
    {
        return new AdminVerifiedEmailEntity(1, $hashedPassword, 'Admin', 3, $emailAddress);
    }

    private function signature(): string
    {
        return $this->injector->getInstance(UrlSignatureEncrypterInterface::class)->encrypt(
            PasswordResetUrlSignature::issue(new DateTimeImmutable('+10 minutes'), 'admin@example.com', self::CURRENT_HASH),
        );
    }

    private function expiredSignature(): string
    {
        $encrypter = $this->injector->getInstance(UrlSignatureEncrypterInterface::class);

        return $encrypter->encrypt(
            PasswordResetUrlSignature::issue(new DateTimeImmutable('-1 minute'), 'admin@example.com', self::CURRENT_HASH),
        );
    }

    /** 設定したベース URL（ADMIN_BASE_URL）を含む、エラー画面の URL */
    private function errorUrl(): string
    {
        return (string) $this->injector->getInstance(AdminUriBuilderInterface::class)->build('/error');
    }

    private function loginUrl(): string
    {
        return (string) $this->injector->getInstance(AdminUriBuilderInterface::class)->build('/login');
    }

    private function errorMessage(string $location): string|null
    {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $id = $query['id'] ?? null;
        $this->assertIsString($id);

        return $this->injector->getInstance(ErrorNoticeStoreInterface::class)->find($id)?->message;
    }
}
