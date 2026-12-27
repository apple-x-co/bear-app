<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page\Admin;

use AppCore\Domain\ErrorNotice\ErrorNotice;
use AppCore\Domain\ErrorNotice\ErrorNoticeStoreInterface;
use AppCore\Domain\Language\LanguageInterface;
use AppCore\Domain\Uri\AdminUriBuilderInterface;
use BEAR\RepositoryModule\Annotation\NoHttpCache;
use MyVendor\MyProject\Resource\Page\BaseAdminPage;

/** @psalm-suppress ClassMustBeFinal BEAR.Sunday の AOP がリソースを継承して織り込むため final にしない */
#[NoHttpCache]
class Error extends BaseAdminPage
{
    public function __construct(
        protected readonly AdminUriBuilderInterface $adminUriBuilder,
        private readonly ErrorNoticeStoreInterface $errorNoticeStore,
        private readonly LanguageInterface $language,
    ) {
    }

    /** @param string $id 案内の ID。無い、または期限切れのときは汎用の案内を表示する */
    public function onGet(string $id = ''): static
    {
        $errorNotice = $this->errorNoticeStore->find($id) ?? new ErrorNotice(
            'admin.error.unavailable',
            'Index',
            (string) $this->adminUriBuilder->build('/index'),
        );

        $this->body['message'] = $this->language->get($errorNotice->message);
        $this->body['returnName'] = $errorNotice->returnName;
        $this->body['returnUrl'] = $errorNotice->returnUrl;

        return $this;
    }
}
