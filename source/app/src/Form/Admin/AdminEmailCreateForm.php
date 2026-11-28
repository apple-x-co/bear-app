<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Form\Admin;

use AppCore\Domain\Admin\AdminEmailAddressCheckerInterface;
use MyVendor\MyProject\Form\ExtendedForm;
use Override;
use Ray\Di\Di\Inject;
use Ray\WebFormModule\SetAntiCsrfTrait;
use stdClass;

/** @psalm-suppress PropertyNotSetInConstructor */
final class AdminEmailCreateForm extends ExtendedForm
{
    use SetAntiCsrfTrait;

    private AdminEmailAddressCheckerInterface $emailChecker;

    #[Inject]
    public function setEmailChecker(AdminEmailAddressCheckerInterface $emailChecker): void
    {
        $this->emailChecker = $emailChecker;
    }

    #[Override]
    public function init(): void
    {
        /** @psalm-suppress UndefinedMethod */
        $this->setField('emailAddress', 'email')
             ->setAttribs([
                 'autofocus' => '',
                 'autocomplete' => 'email',
                 'placeholder' => '',
                 'required' => 'required',
                 'title' => '有効なメールアドレスを入力してください',
             ]);
        $this->filter->validate('emailAddress')->is('email');
        /** @psalm-suppress TooManyArguments */
        $this->filter
            ->validate('emailAddress')
            ->is('callback', function (stdClass $subject, string $field) {
                return ! $this->emailChecker->exists($subject->$field);
            });
        $this->filter->useFieldMessage('emailAddress', '有効なメールアドレスを入力してください');

        /** @psalm-suppress UndefinedMethod */
        $this->setField('create', 'submit');
    }
}
