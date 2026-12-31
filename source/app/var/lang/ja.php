<?php

declare(strict_types=1);

// 翻訳キー ... {コンテキスト}.{画面/機能}.{項目}
// サフィックスは同一対象に複数の文言が必要な場合のみ付与する
// 例: .email と .email_placeholder が共存する場合に .email_placeholder を追加

return [
    // ◆◆◆ admin ◆◆◆
    'admin.email.already_exists' => 'このEメールアドレスはすでに登録されています',
    'admin.email.created' => 'Eメールアドレス宛てにメールを送信しました',
    'admin.email.deleted' => 'Eメールアドレスを削除しました',
    'admin.email.last_verified' => '確認済みのEメールアドレスが1件だけのため削除できません',
    'admin.email.verified' => 'Eメールアドレスを確認しました',
    'admin.email_verify.decrypt_error' => 'Eメールアドレスの確認時にエラーが発生しました',
    'admin.email_verify.expired' => '有効期限が切れました。Eメールアドレスの設定で未確認のアドレスを削除してから、もう一度登録してください',
    'admin.email_verify.wrong_email' => 'このリンクでは、ログイン中のアカウントのEメールアドレスを確認できません',
    'admin.error.unavailable' => 'エラーの内容を表示できませんでした。もう一度操作してください',
    'admin.password.updated' => 'パスワードを更新しました',
    'admin.reset_password.decrypt_error' => 'パスワードリセット時にエラーが発生しました',
    'admin.reset_password.expired' => '有効期限が切れました。もう一度やり直してください',
    'admin.reset_password.used' => 'このURLは使用済みか、無効になっています。もう一度やり直してください',
    'admin.sign_up.decrypt_error' => 'アカウント作成時にエラーが発生しました',
    'admin.sign_up.email_already_exists' => 'このEメールアドレスはすでに登録されています',
    'admin.sign_up.expired' => '有効期限が切れました。もう一度やり直してください',
    // ◆◆◆ common ◆◆◆
    'common_app_name' => 'bear-app (ja)',
    // ◆◆◆ email ◆◆◆
    // ◆◆◆ public ◆◆◆
    'public.contact_demo.back' => '戻る',
    'public.contact_demo.complete' => '送信する',
    'public.contact_demo.confirm' => '確認する',
    'public.login.error' => '認証エラー',
    'public.login.invalid_password' => '有効なパスワードを入力してください',
    'public.login.invalid_username' => '有効なユーザー名を入力してください',
    'public.login.password' => 'パスワード',
    'public.login.remember' => 'ログイン状態を保持する',
    'public.login.submit' => 'ログイン',
    'public.login.username' => 'ユーザー名',
];
