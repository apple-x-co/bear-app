# ADR-002: インターセプターにはページ固有の分岐を置かない

## ステータス
採用済み（2026-12）

---

## 背景

このプロジェクトでは、認証や権限チェックなどの横断的関心事を Ray.Aop のインターセプターで分離している。
一方で、何をインターセプターに置き、何をページ（Resource）に書くかの基準は明文化していなかった。

[ADR-001](001-error-notice-session-id.md) の検討で、例外を捕まえてエラー画面にリダイレクトする `#[RedirectToError]` が案に挙がった。

```php
// ❌ 採用しなかった案
#[RedirectToError(ExpiredSignatureException::class, 'admin.reset_password.expired', returnName: 'Forgot password', returnPath: '/forgot-password')]
#[RedirectToError(InvalidSignatureException::class, 'admin.reset_password.decrypt_error', returnName: 'Forgot password', returnPath: '/forgot-password')]
public function onPost(...): static
```

各ページの `try/catch` の重複は減るが、以下の問題がある。

- 「どの例外で、どの文言を出し、どこへ戻すか」はそのページだけの処理で、横断的関心事ではない
- 例外、文言、戻り先を並べると、アトリビュートが宣言ではなく制御構文（`catch` 節の書き直し）になる

---

## 決定

**インターセプターに置くのは、どのページに付けても意味が変わらない処理だけにする。ページ固有の分岐はページに書く。**

### 判断のしかた

次の両方を満たすときだけ、インターセプターにする。

1. **別のページに付けても、同じ意味になる**
   使っているページの数ではなく、意味が変わらないことで判断する
2. **アトリビュートの引数が、条件や設定の宣言にとどまる**
   「この例外なら、こうする」のような分岐を引数で書き始めたら、ページに書く

### 失敗したときの扱い

| 失敗の種類 | 扱う場所 | 例 |
|---|---|---|
| どのページでも同じ対応になる | インターセプターが応答を返すか、例外を投げる | `#[AdminGuard]`、`#[AdminPasswordProtect]`、`#[RequiredPermission]`、`#[RateLimiter]` |
| ページによって対応が変わる | インターセプターは失敗を見つけるだけにして、対応はページのメソッドに任せる | `#[FormValidation]` → `onPostValidationFailed()`、`#[AdminLogin]` → `onPostAuthenticationFailed()`、`#[CloudflareTurnstile]` → `onFailure` で指定したメソッド |
| ユースケースの結果として起きる | ページが `try/catch` で扱う | `ExpiredSignatureException`、`AdminEmailAlreadyExistsException` |

インターセプターがリダイレクトすること自体は禁止しない。`#[AdminGuard]` が未ログインの管理者をログイン画面に移すのは、どのページでも同じ対応だからである。

```php
// ✅ ユースケースの例外は、ページで扱う
try {
    $this->resetAdminPasswordUseCase->execute($inputData);
} catch (ExpiredSignatureException) {
    return $this->redirectToError('admin.reset_password.expired');
}
```

---

## 却下した選択肢

### 重複していればインターセプターにまとめる
- 重複は減るが、ページ固有の処理まで外に出て、メソッドを読んでも結果が分からなくなる
- 重複を減らすだけなら、普通のクラスに切り出してページから呼べばよい

### インターセプターでのリダイレクトや例外の捕捉をすべて禁止する
- 認証のように、どのページでも同じ対応になるリダイレクトまで各ページに書くことになる
- 活動ログの `#[AdminActivityLog]` のように、例外を記録して投げ直す処理も書けなくなる

### 基準を決めず、その都度判断する
- 同じ議論を繰り返すことになり、判断もばらつく

---

## 影響

- 新しいインターセプターを追加するときと、そのレビューのときに、この基準で確認する
- `#[RedirectToError]` は作らない。各ページの `try/catch` に多少の重複が残ることは許容する
- 既存のインターセプターは、この決定を理由には変更しない

---

## 参照

- [ADR-001: エラー画面への案内を ID ごとにセッションへ保存する](001-error-notice-session-id.md)
- [Guice AOP](https://github.com/google/guice/wiki/AOP)（用途として、トランザクション、セキュリティ、ログのような横断的関心事を挙げている）
- [Guice Persist `JpaLocalTxnInterceptor`](https://github.com/google/guice/blob/master/extensions/persist/src/com/google/inject/persist/jpa/JpaLocalTxnInterceptor.java)（例外を捕まえるが、ロールバックなどの後に同じ例外を投げ直す）
- [Struts 2 `ExceptionMappingInterceptor`](https://github.com/apache/struts/blob/main/core/src/main/java/org/apache/struts2/interceptor/ExceptionMappingInterceptor.java)（例外を遷移先に変換する、今回は採用しなかった考え方の事例）
