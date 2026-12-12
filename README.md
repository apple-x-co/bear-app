# bear-app

![SCREENSHOT.png](SCREENSHOT.png)

## Overview

bear-app は BEAR.Sunday フレームワークをベースにした、Web アプリケーションです。  
DDD（Domain-Driven Design）と CQRS（Command Query Responsibility Segregation）アーキテクチャを採用し、  
堅牢で保守性の高い設計を実現しています。

### 主な特徴

* **DDD + CQRS アーキテクチャ**: 340個以上の PHP ファイルによる本格的な DDD 実装
* **高度なセキュリティ**: Cloudflare Turnstile、レート制限、パスワード保護、アカウントロック
* **完全な認証・認可システム**: リソース単位の権限管理、パスワード再確認機能
* **メール管理機能**: キュー、スケジュール送信、優先度制御、テンプレートエンジン連携
* **多言語対応（i18n）**: リクエストパス・Accept-Language からの言語自動判定、翻訳ファイル・ロケール別ドキュメントによる i18n
* **REST API 対応**: HAL+JSON フォーマットサポート
* **フォーム**: Aura.Input / Aura.Filter ベースで、Fieldset・Collection の入れ子に対応（[FORM.md](FORM.md)）
* **キャッシュ**: BEAR.Sunday のキャッシュ機構（`#[Cacheable]`、ドーナツキャッシュなど）によるサーバー側・HTTP キャッシュ
* **AOP による横断的関心事の分離**: アトリビュートベースのインターセプター

### 技術要件

* PHP 8.4 以上
* MySQL 8.0 以上
* Composer
* Node.js & npm（フロントエンドビルド用）

## Framework & Library

### Backend

* Framework / [BEAR.Sunday](https://github.com/bearsunday/BEAR.Sunday)
* Template Engine / [Qiq](https://github.com/qiqphp/qiq)
* Form / [Aura.Input](https://github.com/auraphp/Aura.Input), [Aura.Filter](https://github.com/auraphp/Aura.Filter)
* Session / [Aura.Session](https://github.com/auraphp/Aura.Session)
* Auth / [Aura.Auth](https://github.com/auraphp/Aura.Auth)
* Router / [Aura.Router](https://github.com/auraphp/Aura.Router)
* Media / [Ray.MediaQuery](https://github.com/ray-di/Ray.MediaQuery)
* AOP / [Ray.AOP](https://github.com/ray-di/Ray.Aop)
* DI / [Ray.Di](https://github.com/ray-di/Ray.Di)
* Env / [env-json](https://github.com/koriym/Koriym.EnvJson)
* Mail / [PHPMailer](https://github.com/PHPMailer/PHPMailer)

### Frontend

* CSS / [Tailwind CSS](https://tailwindcss.com/)
* JavaScript bundler / [Rollup](https://rollupjs.org)

## Form sample

* [Contact](http://localhost/user/contact-demo)
* [Fieldset](http://localhost/user/fieldset-demo)
* [Multiple](http://localhost/user/multiple-demo)
* [Upload](http://localhost/user/upload-demo)

## Cache sample

* [DonutCache](http://localhost/cache-demo/donut)
* [CacheableResponse](http://localhost/cache-demo/article)

※ サーバー側のキャッシュは `prod-` コンテキストでのみ効きます。

## Demo

http://localhost/admin/login

```mermaid
graph TD;
    Login --> Index;
    Index --> Settings/Index;
    Settings/Index --> Settings/Emails;
    Settings/Emails --> EmailVerify;
    Login --> ForgotPassword;
    ForgotPassword --> CodeVerify;
    CodeVerify --> ResetPassword;
    Login --> Join;
    Join --> CodeVerify;
    CodeVerify --> SignUp;
    Index --> PasswordProtect;
    Index --> Settings/Password;
    PasswordProtect --> Settings/Password;
```

## Features

### 認証・認可機能

#### 管理者認証
* **ログイン・ログアウト**: ID & パスワード認証
* **Remember me**: 自動ログイン機能（トークンベース）
* **パスワードリセット**: メール経由のパスワードリセット
* **アカウント作成**: 招待メール経由の新規アカウント作成
* **アカウント削除**: 論理削除による安全なアカウント削除
* **パスワード再確認**: 重要な操作前のパスワード再入力（5分間有効）

#### 権限管理
* **リソース単位の権限制御**: `#[RequiredPermission]` アトリビュート
* **3段階の権限レベル**:
  - `Privilege`: 全権限
  - `Read`: 読み取り権限
  - `Write`: 書き込み権限
* **Allow/Deny ルール**: 柔軟なアクセス制御

#### ユーザー認証
* 管理者と同様の認証基盤
* `#[UserGuard]` アトリビュートによる保護

### メール機能

* **メール送信キュー**: 即時送信・スケジュール送信対応
* **優先度制御**: 優先度（normal/high）に応じた送信順序の制御
* **リトライ機能**: 送信失敗時の自動再試行
* **テンプレートエンジン連携**: HTML/テキスト形式のメールテンプレート
* **実装済みメールテンプレート**:
  - 管理者招待メール
  - パスワードリセットメール
  - メールアドレス確認メール
  - パスワード変更通知メール
  - アカウント削除通知メール
* **複数メールアドレス管理**: 管理者ごとに複数のメールアドレスを登録可能
* **メールアドレス検証**: 確認メールによる所有権確認

### 多言語対応（i18n）

* **言語自動判定**: リクエストパスのロケール接頭辞（`/ja`, `/en`）と `Accept-Language` ヘッダーから表示言語を自動検出
* **翻訳ファイルベースの i18n**: `var/lang/{locale}.php` による翻訳定義、未定義キーは日本語にフォールバック
* **ロケール別ドキュメント**: 利用規約などのロケール別 HTML ドキュメント読み込み（`DocumentReader`）
* **ドメイン単位のオーバーライド**: `LANG_OVERRIDE_DIR` による翻訳・ドキュメントのドメイン別上書き

### セキュリティ機能

#### ボット対策

* **Cloudflare Turnstile**: ログイン・パスワードリセット時のボット対策

#### レート制限

* **Throttling**: IP + URI ベースのレート制限
* **`#[RateLimiter]` アトリビュート**: 柔軟なレート制限設定
* **429 Too Many Requests**: 制限超過時の適切なレスポンス
* **クライアント IP の判定**: レート制限や活動ログの IP は、環境変数 `CDN_PROVIDER_NAME` と `TRUST_X_FORWARDED_FOR` に合わせて判定します（「4. 環境変数の設定」を参照）

#### アカウント保護

* **ログイン試行制限**: 連続10回失敗でアカウントロック（30分間）
* **パスワード保護**: 重要操作前のパスワード再確認（5分間有効）
* **危険なパスワードのブラックリスト**: よく使われる脆弱なパスワードを禁止

#### 活動ログ

管理者の重要な操作を `admin_activity_logs` テーブルに、ユーザーの重要な操作を `user_activity_logs` テーブルに記録します。

**管理者**

| 記録する操作 | `activity` | 記録する場所 |
|---|---|---|
| ログイン | `login` | `AdminAuthentication`（`#[AdminLogin]`） |
| ログアウト | `logout` | `AdminAuthentication`（`#[AdminLogout]`） |
| パスワード再確認 | `password_confirm` | `AdminAuthentication`（`#[AdminVerifyPassword]`） |
| パスワード変更 | `password_update` | `#[AdminActivityLog]` |
| 退会 | `delete` | `#[AdminActivityLog]` |
| メールアドレス追加 / 削除 | `email_add` / `email_delete` | `#[AdminActivityLog]` |

**ユーザー**

| 記録する操作 | `activity` | 記録する場所 |
|---|---|---|
| ログイン | `login` | `UserAuthentication`（`#[UserLogin]`） |
| ログアウト | `logout` | `UserAuthentication`（`#[UserLogout]`） |

ほかの操作を記録するときは `#[UserActivityLog]` を付けます（`#[AdminActivityLog]` と同じ使い方です）。今は `UserActivity` に `login` / `logout` しかないので、先に case を足してください。

**共通**


* **記録する内容**: 管理者 ID / ユーザー ID、操作、結果（`success` / `failure`）、リソース URI（`page://self/admin/login` の形。クエリは含めない）、IP アドレス、日時
* **ログイン失敗**: 入力されたユーザー名が実在する管理者（ユーザー）のものならその ID を、そうでなければ NULL を記録します。ユーザー名の欄にパスワードを入れてしまうことがあるため、入力値そのものは記録しません
* **結果の判定**: `#[AdminActivityLog]` / `#[UserActivityLog]` は、メソッドが例外を投げたら `failure`、それ以外は `success` と記録します。そのため、例外にならずに戻ってくる失敗（パスワード変更で現在のパスワードが違う、メールアドレスの重複など）は `success` になります
* **レート制限で止めた試行**: `#[RateLimiter]` で 429 にした試行は、認証の前に止めるので活動ログには記録しません。止めた回数は `throttles` の `iteration_count` に残ります
* **新しい操作を記録する**: `AdminActivity` / `UserActivity`（`source/app/ddd/core/src/Domain/AdminActivity/`・`UserActivity/`）に case を足してから、アトリビュートに渡します
* **効く場所**: `#[AdminActivityLog]` は `BaseAdminPage`、`#[UserActivityLog]` は `BaseUserPage` を継承したリソースのメソッドでだけ記録されます（`SessionAuthModule` でそのように結び付けているため）。App リソースなどに付けても記録されません
* **アトリビュートの位置**: `#[FormValidation]`・`#[CloudflareTurnstile]`・`#[AdminPasswordProtect]` より下、`#[Transactional]` より上に書きます（入力エラーや再確認前のリダイレクトを記録しないため、ロールバックで失敗の記録が消えないため）

```php
#[FormValidation]
#[AdminGuard]
#[AdminActivityLog(AdminActivity::Delete)]
#[Transactional]
#[AdminLogout]
public function onPost(...): static
```

#### 通知機能

* **パスワード変更通知**: パスワード変更時にメール通知
* **メールアドレス追加通知**: 新しいメールアドレス追加時に通知
* **メールアドレス確認**: 確認メールによる検証

### フラッシュメッセージ

* Aura.Session FlashMessenger による一時メッセージ表示
* 成功/エラー/警告メッセージの表示

### REST API

* **HAL+JSON 対応**: `Accept: application/json` ヘッダーで API レスポンス
* **リソース指向**: BEAR.Sunday の RESTful アーキテクチャ

### フォーム

基底クラス `ExtendedForm` が、Aura.Input の `Fieldset`（1 つの入れ子）と `Collection`（入れ子の繰り返し）に対応しています。
入れ子の検証、エラー取得（`home[zip]`、`deliveries[1][zip]` のようなパス表記）、描画を扱えます。

サンプルは [Fieldset](http://localhost/user/fieldset-demo) です。作り方や注意点は [FORM.md](FORM.md) を参照してください。

### キャッシュ

[BEAR.Sunday のキャッシュ機構](https://bearsunday.github.io/manuals/1.0/ja/cache.html)（`bear/query-repository`）を、アトリビュートで利用します。Module の追加は不要です。

| 用途 | アトリビュート |
|---|---|
| 一定時間キャッシュ（サーバー側 ＋ ETag ＋ `max-age`） | `#[Cacheable(expirySecond: N)]` |
| 指定した日時までキャッシュ | `#[Cacheable(expiryAt: 'key')]` |
| `Cache-Control` ヘッダーだけ付ける | `#[HttpCache(maxAge: N, sMaxAge: N)]` |
| キャッシュさせない | `#[NoHttpCache]` |
| 書き込み時に別リソースのキャッシュを破棄 / 再生成 | `#[Purge]` / `#[Refresh]` |
| 全体キャッシュ（イベント駆動・TTL なし） | `#[CacheableResponse]` |
| 部分キャッシュ（ドーナツ） | `#[DonutCache]` ＋ `#[RefreshCache]` |

**このプロジェクトでの適用方針**

* `Resource/App` と `Resource/Page/Index` のようにユーザー非依存の GET は `#[Cacheable]` でキャッシュします
* `Resource/Page/Admin`・`Resource/Page/User` は、ログイン状態・CSRF トークン・セッション値に依存するため `#[NoHttpCache]` でキャッシュさせません

**サンプル**

動作確認用のリソースを `CacheDemo/` に置いています。各クラスの doc コメントに確認手順があります。

| 場所 | 内容 |
|---|---|
| `source/app/src/Resource/App/CacheDemo/` | `#[HttpCache]`、`#[Cacheable(expiryAt: ...)]`、`#[Purge]` / `#[Refresh]` |
| `source/app/src/Resource/Page/CacheDemo/` | `#[DonutCache]`、`#[CacheableResponse]`（`#[Embed]` ＋ Qiq テンプレート） |

**注意**

* dev コンテキストでは、サーバー側のキャッシュは効きません（`ETag` や `Cache-Control` のヘッダーは確認できます）。キャッシュの動作確認は `prod-` コンテキストで行います
* `ProdModule` の `CacheVersionModule` により、デプロイのたびにキャッシュが無効になります。Web サーバーを複数台にする場合は、Redis または Memcached（`StorageRedisDsnModule` / `StorageMemcachedModule`）でキャッシュを共有します（現在は未設定）

### コマンドラインツール

* **危険なパスワードのインポート**:
  ```bash
  php ./bin/command.php post /import-bad-passwords
  ```
* **スケジュール済みメールの送信**:
  ```bash
  php ./bin/command.php post /send-email-from-email-queue
  ```
* **削除済み管理者の完全削除**:
  ```bash
  php ./bin/command.php post /delete-admins
  ```

## Architecture

### レイヤー構成

本プロジェクトは **DDD（Domain-Driven Design）** と **CQRS（Command Query Responsibility Segregation）** を採用しています。

#### 1. Domain 層（ドメイン層）

* **場所**: `source/app/ddd/core/src/Domain/`
* **責務**: ビジネスロジックの中核
* **構成要素**:
  - Entity / Value Object
  - Domain Service（22個のサブドメイン）
  - Repository Interface
  - Domain Exception

**実装済みドメイン**:
- AccessControl（権限管理）
- Admin（管理者）
- AdminActivity（管理者の活動ログ）
- AdminPermission（管理者権限）
- AdminToken（トークン）
- Auth（認証）
- Captcha（キャプチャ）
- Document（ロケール別ドキュメント）
- Encrypter（暗号化）
- FlashMessenger（フラッシュメッセージ）
- Hasher（ハッシュ）
- Language（多言語）
- Locale（ロケール判定）
- Mail（メール）
- SecureRandom（安全な乱数）
- Session（セッション）
- Throttle（レート制限）
- Uri（URIビルダー）
- UrlSignature（URL署名）
- User（ユーザー）
- UserActivity（ユーザーの活動ログ）
- VerificationCode（検証コード）

#### 2. Application 層（アプリケーション層）

* **場所**: `source/app/ddd/core/src/Application/`
* **責務**: ユースケースの実装
* **構成要素**:
  - Use Case（15個）
  - InputData / OutputData

**実装済みユースケース**:
- CreateAdminUseCase
- DeleteAdminUseCase
- UpdateAdminPasswordUseCase
- CreateAdminEmailUseCase
- VerifyAdminEmailUseCase
- ForgotAdminPasswordUseCase
- ResetAdminPasswordUseCase
- JoinAdminUserCase
- SendEmailFromEmailQueueUseCase
- など

#### 3. Infrastructure 層（インフラ層）

* **場所**: `source/app/ddd/core/src/Infrastructure/`
* **責務**: 技術的実装の詳細
* **構成要素**:
  - Entity（データベース Entity）
  - Persistence（Repository 実装）
  - Query / Command（CQRS の Query/Command）
  - Shared（共通実装）

#### 4. Presentation 層（プレゼンテーション層）

* **場所**: `source/app/src/`
* **責務**: ユーザーインターフェース
* **構成要素**:
  - Resource Object（BEAR.Sunday のリソース）
  - Form
  - Interceptor（AOP）
  - Template

### CQRS 実装

* **Query（読み取り）**: Ray.MediaQuery を使用した SQL ファイルベースのクエリ
  - 場所: `source/app/ddd/core/src/Infrastructure/Query/`
  - SQL: `source/app/var/sql/`
* **Command（書き込み）**: Repository パターンによるドメインモデル操作
  - 場所: `source/app/ddd/core/src/Infrastructure/Persistence/`

### AOP（Aspect-Oriented Programming）

Ray.Aop を使用したアトリビュートベースのインターセプター実装。

**実装済みインターセプター**（12個）:
- AdminAuthGuardian（認証チェック）
- AdminAuthentication（ログイン・ログアウト）
- AdminActivityRecorder（活動ログ）
- UserActivityRecorder（活動ログ）
- AdminPasswordProtector（パスワード保護）
- AdminAuthorization（権限チェック）
- CloudflareTurnstileVerification（ボット対策）
- Throttling（レート制限）
- など

### DI（Dependency Injection）

Ray.Di を使用したコンストラクタインジェクション。

**設定場所**: `source/app/src/Module/`
- AppModule
- DevModule / ProdModule
- HtmlModule / HalModule

## Database

### サポート DBMS

MySQL 8.0 以上

### 主要テーブル

#### 管理者関連

| テーブル名          | 説明                                 |
|---------------------|--------------------------------------|
| `admins`            | 管理者アカウント                     |
| `admin_emails`      | 管理者メールアドレス（複数登録可能） |
| `admin_permissions` | 管理者権限（リソース・権限レベル）   |
| `admin_tokens`      | Remember me トークン                 |
| `admin_deletes`     | 削除済み管理者（論理削除）           |
| `admin_activity_logs` | 管理者の活動ログ                   |

#### ユーザー関連

| テーブル名 | 説明               |
|------------|--------------------|
| `users`    | ユーザーアカウント |
| `user_activity_logs` | ユーザーの活動ログ |

#### メール関連

| テーブル名               | 説明             |
|--------------------------|------------------|
| `email_queues`           | メール送信キュー |
| `email_queue_recipients` | メール受信者     |

#### セキュリティ関連

| テーブル名           | 説明                       |
|----------------------|----------------------------|
| `throttles`          | レート制限記録（IP + URI） |
| `verification_codes` | 検証コード（メール確認用） |
| `bad_passwords`      | 危険なパスワードリスト     |

### スキーマ管理

* **スキーマファイル**: `source/app/var/schema/mysql/`
* **SQL ファイル**: `source/app/var/sql/`
* **参照整合性**: 主要な外部キー制約に `ON UPDATE CASCADE ON DELETE RESTRICT` を設定

## Directory Structure

```
source/app/
├── bin/                          # コマンドラインツール
│   ├── command.php              # コマンド実行
│   └── page.php                 # ページ実行
├── ddd/core/                     # DDD 実装（190個のファイル）
│   ├── src/
│   │   ├── Domain/              # ドメイン層（22サブドメイン）
│   │   ├── Application/         # アプリケーション層（15 UseCase）
│   │   └── Infrastructure/      # インフラ層
│   │       ├── Entity/          # DB Entity
│   │       ├── Persistence/     # Repository 実装
│   │       └── Query/           # CQRS Query/Command
│   └── tests/                   # テストコード
├── src/                          # プレゼンテーション層
│   ├── Annotation/              # アトリビュート定義（15個）
│   ├── Interceptor/             # AOP インターセプター（12個）
│   ├── Resource/                # BEAR.Sunday リソース
│   │   ├── Page/               # ページリソース（Admin/User）
│   │   ├── App/                # API リソース
│   │   └── Command/            # コマンドリソース
│   ├── Form/                    # フォーム定義
│   ├── InputQuery/              # 入力バリデーション
│   ├── Module/                  # DI モジュール設定
│   ├── Provider/                # プロバイダー（10個）
│   └── TemplateEngine/          # Qiq テンプレート設定
├── var/
│   ├── schema/                  # DB スキーマ（MySQL）
│   ├── sql/                     # SQL 定義ファイル
│   ├── qiq/template/           # Qiq テンプレート
│   ├── email/                   # メールテンプレート
│   └── lang/                    # 多言語ファイル（ja.php/en.php、ロケール別ドキュメント、ドメイン別オーバーライド）
└── public/                       # ドキュメントルート
    ├── index.php                # エントリーポイント
    └── admin-src/               # フロントエンドソース（Tailwind CSS）
```

## Setup

### 1. 依存パッケージのインストール

```bash
cd source/app
composer install
```

### 2. フロントエンドのビルド

```bash
cd source/app/public/admin-src
npm install
npm run build
npm run tailwindcss
```

### 3. データベースのセットアップ

#### MySQL の場合

```bash
# データベース作成
mysql -u root -p
CREATE DATABASE bear_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON bear_app.* TO 'your_user'@'localhost';

# スキーマのインポート
mysql -u your_user -p bear_app < source/app/var/schema/mysql/schema.sql
```

### 4. 環境変数の設定

`source/app/env.dist.json` をコピーして `source/app/env.json` を作成し、データベース接続情報などを設定します。

```json
{
  "DB_DSN": "mysql:host=localhost;dbname=bear_app",
  "DB_USER": "your_user",
  "DB_PASS": "your_password"
}
```

#### クライアント IP の判定

レート制限や活動ログに使うクライアントの IP は、次の 2 つの環境変数で判定のしかたを決めます。どちらも必須です。

| 環境変数 | 値 | 意味 |
|---|---|---|
| `CDN_PROVIDER_NAME` | `none` / `amazon` / `cloudflare` | 前に置いている CDN。`amazon` なら `CloudFront-Viewer-Address`、`cloudflare` なら `CF-Connecting-IP` を使う |
| `TRUST_X_FORWARDED_FOR` | `true` / `false` | ロードバランサー（ALB など）が付けた `X-Forwarded-For` の最後の IP を使うか |

* **ロードバランサーの後ろで動かすときは `TRUST_X_FORWARDED_FOR` を `true` にします。** `false` のままだと、すべてのリクエストがロードバランサーの IP になり、レート制限を全員で共有してしまいます
* **ロードバランサーがないときは `false` にします。** `X-Forwarded-For` はクライアントが好きに書けるので、`true` にすると、値を変えるだけでレート制限を避けられてしまいます
* `env.json` に書かなかった項目は `env.dist.json` の値（`TRUST_X_FORWARDED_FOR` は `false`）で埋まるので、書き忘れても起動エラーになりません。ロードバランサーの後ろで動かすときは、必ず `true` を書いてください

### 5. Web サーバーの起動

```bash
cd docker
./docker-startup.sh
```

### 6. 管理画面へアクセス

```
http://localhost/admin/login
```

## Development

### コーディング規約

* PSR-12 準拠
* PHPStan Level 6

### テスト実行

```bash
cd source/app
composer tests
```

### フロントエンド開発

```bash
cd source/app/public/admin-src
npm run build
npm run tailwindcss
```
