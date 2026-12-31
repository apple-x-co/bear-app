# ADR-003: Application 層から Query / Command のインターフェースを直接使ってよい

## ステータス
採用済み（2026-12）

---

## 背景

`CLAUDE.md` には「Application 層は Domain 層のみに依存」と書いていた。
一方で、実際のユースケースの多くは、Infrastructure 層にある Query / Command のインターフェース（Ray.MediaQuery の `#[DbQuery]`）を直接使っている。

```php
use AppCore\Infrastructure\Query\AdminQueryInterface;

final readonly class ForgotAdminPasswordUseCase
{
    public function __construct(
        private AdminQueryInterface $adminQuery,
        // ...
    ) {
    }
}
```

これは CQRS を採用したうえで意図した書き方だが、ルールとずれているため、レビューのたびにレイヤー違反として指摘される。

---

## 決定

**Application 層は、Infrastructure 層の Query / Command のインターフェースと、それが返す Entity を直接使ってよい。**

### 依存してよいもの

| Application 層から使うもの | 可否 |
|---|---|
| Domain 層のクラスとインターフェース | ✅ |
| `Infrastructure/Query/` のインターフェース | ✅ |
| `Infrastructure/Entity/` の Entity（Query の戻り値） | ✅ |
| `Infrastructure/Persistence/`・`Infrastructure/Shared/` などの実装クラス | ❌ Domain 層のインターフェースを通して使う |

Domain 層は、これまでどおり他の層に依存しない。

### 書き込みでの使い分け

| 書き込みの内容 | 使うもの | 例 |
|---|---|---|
| 集約の状態を変え、業務ルールの確認が必要 | Repository（インターフェースは Domain 層） | 管理者の作成、メールアドレスの追加・確認（`AdminRepositoryInterface`） |
| 集約のルールが関わらない、単純な書き込み | Command を直接使う | パスワードハッシュの更新（`AdminPasswordUpdateInterface`）、検証コードの記録（`VerificationCodeCommandInterface`） |

書き込む前に、集約のほかの値を見て可否を決める必要が出てきたら、Repository に移す。

### 理由

- CQRS では、読み取りに集約や Repository を通す必要がない。Domain 層のインターフェースを挟んでも、同じメソッドを呼び直すだけの実装と変換処理が増える
- 依存するのは実装ではなくインターフェースなので、テストでは DB なしで差し替えられる
- SQL は `var/sql/` のファイルに分かれているので、SQL の書き方がユースケースに入り込むことはない

---

## 却下した選択肢

### すべて Domain 層のインターフェースを経由する
- 層の依存の向きは揃うが、Query ごとにインターフェース、実装、変換処理が増える
- 増えたコードの多くは呼び出しを中継するだけで、業務ルールを表さない

### ルールを変えず、実装とのずれを残す
- 同じ指摘と議論を繰り返すことになり、新しいコードでどちらに合わせるかも決まらない

---

## 影響

- テーブルの列を変えて Entity が変わると、それを使うユースケースやテストにも影響することがある。これは許容する
- 既存のユースケースは、この決定を理由には変更しない
- `CLAUDE.md` の依存関係のルールを、この決定に合わせて更新する

---

## 参照

- [ADR-002: インターセプターにはページ固有の分岐を置かない](002-interceptor-responsibility.md)
