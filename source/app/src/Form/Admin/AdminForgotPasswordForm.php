<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Form\Admin;

use MyVendor\MyProject\Form\ExtendedForm;
use Override;
use Ray\WebFormModule\SetAntiCsrfTrait;

/**
 * 登録済みのアドレスかどうかはここで確かめない（入力エラーの有無で登録状況が分かってしまうため）
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
final class AdminForgotPasswordForm extends ExtendedForm
{
    use SetAntiCsrfTrait;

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
        $this->filter->useFieldMessage('emailAddress', '有効なメールアドレスを入力してください');

        /** @psalm-suppress UndefinedMethod */
        $this->setField('continue', 'submit');
    }
}
