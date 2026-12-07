# BookShelf — 書籍レビューアプリ

## アプリケーション概要

BookShelfは、書籍の登録・検索・レビュー・評価・読書計画などを
管理できる書籍管理Webアプリケーションです。

COACHTECHの新模擬案件として、Laravelを使用して開発しました。

書籍情報の共有だけでなく、お気に入り登録、レビューへのいいね、
読書レポート、読書計画、リマインダー通知などの機能を提供します。

## 主な機能

### 基本機能

- ユーザー登録・ログイン・ログアウト
- 書籍一覧・詳細表示
- 書籍登録・編集・削除
- ジャンル登録・編集・削除
- レビュー投稿・編集・削除
- お気に入り登録・解除
- レビューへのいいね登録・解除
- 書籍評価ランキング
- 書籍REST API
- ページネーション
- 日本語バリデーション
- Policyによる認可制御

### 応用機能

- 書籍タイトル・著者名による検索
- ジャンルによる絞り込み
- キーワードとジャンルの複合検索
- 登録日順・タイトル順・評価順の並び替え
- Google Books APIによるISBN検索
- Laravel SanctumによるAPI認証
- マイ読書レポート
- 読書計画の登録・編集・削除
- 読書計画のステータス管理
- 読書期限のリマインダー通知
- 通知一覧・既読管理
- 未読通知件数の表示
- レスポンシブ対応

## アーキテクチャ

本プロジェクトはCOACHTECH指定の
Traditional Web + REST APIアーキテクチャを採用しています。

### Traditional Web

- Bladeテンプレートによる画面表示
- Laravel Fortifyによるセッション認証
- routes/web.phpによるルーティング
- app/Http/Controllers配下のコントローラー
- FormRequestによる入力値検証
- Policyによる認可
- Eloquent ORMによるデータベース操作

### REST API

- JSON形式によるレスポンス
- routes/api.phpによるルーティング
- app/Http/Controllers/Api/V1配下のコントローラー
- API Resourceによるレスポンス整形
- Laravel Sanctumによるトークン認証
- 書籍一覧・書籍詳細のGET APIは公開
- 書籍のPOST・PUT・DELETE APIは認証必須
- GET /api/userは認証必須

### システム構成

```mermaid
flowchart TD
    Browser[Webブラウザ]
    Client[外部APIクライアント]
    Web[Webルーティング]
    API[APIルーティング]
    Fortify[Fortify セッション認証]
    Sanctum[Sanctum トークン認証]
    WC[Web Controller]
    AC[API Controller]
    Logic[FormRequest / Policy / Service]
    Model[Eloquent Model]
    DB[(MySQL 8.4)]
    Google[Google Books API]
    Scheduler[Laravel Scheduler]
    Command[Console Command]
    Notification[Database Notification]

    Browser --> Web
    Web --> Fortify
    Web --> WC
    Fortify --> WC
    Client --> API
    API --> AC
    API --> Sanctum
    Sanctum --> AC
    WC --> Logic
    AC --> Logic
    Logic --> Model
    Model --> DB
    Logic --> Google
    Scheduler --> Command
    Command --> Model
    Command --> Notification
    Notification --> DB
```

## ER図

現在のマイグレーションファイルに基づく、
基本機能および応用機能のデータベース構成です。

```mermaid
erDiagram

    users ||..o{ books : registers
    users ||..o{ reviews : writes
    users ||--o{ favorites : adds
    users ||--o{ review_likes : likes
    users ||..o{ reading_plans : creates

    books ||--o{ book_genre : belongs
    genres ||--o{ book_genre : contains

    books ||..o{ reviews : receives
    books ||--o{ favorites : receives
    books ||..o{ reading_plans : targets

    reviews ||--o{ review_likes : receives

    reading_plans ||..o{ reading_plan_reminder_logs : records

    users ||..o{ notifications : receives
    users ||..o{ personal_access_tokens : owns

    users {
        bigint id PK
        varchar name
        varchar email UK
        timestamp email_verified_at "nullable"
        varchar password
        varchar remember_token "nullable"
        timestamp created_at
        timestamp updated_at
    }

    books {
        bigint id PK
        bigint user_id FK
        varchar title
        varchar author
        varchar isbn UK
        date published_date "nullable"
        text description "nullable"
        varchar image_url "nullable"
        timestamp created_at
        timestamp updated_at
    }

    genres {
        bigint id PK
        varchar name UK
        timestamp created_at
        timestamp updated_at
    }

    book_genre {
        bigint book_id PK, FK
        bigint genre_id PK, FK
    }

    reviews {
        bigint id PK
        bigint user_id FK
        bigint book_id FK
        tinyint rating
        text comment
        timestamp created_at
        timestamp updated_at
    }

    favorites {
        bigint user_id PK, FK
        bigint book_id PK, FK
    }

    review_likes {
        bigint user_id PK, FK
        bigint review_id PK, FK
    }

    reading_plans {
        bigint id PK
        bigint user_id FK
        bigint book_id FK
        date target_date
        varchar status
        timestamp completed_at "nullable"
        timestamp created_at
        timestamp updated_at
    }

    reading_plan_reminder_logs {
        bigint id PK
        bigint reading_plan_id FK
        varchar reminder_type
        date target_date
        timestamp created_at
        timestamp updated_at
    }

    notifications {
        uuid id PK
        varchar type
        varchar notifiable_type
        bigint notifiable_id
        text data
        timestamp read_at "nullable"
        timestamp created_at
        timestamp updated_at
    }

    personal_access_tokens {
        bigint id PK
        varchar tokenable_type
        bigint tokenable_id
        varchar name
        varchar token UK
        text abilities "nullable"
        timestamp last_used_at "nullable"
        timestamp expires_at "nullable"
        timestamp created_at
        timestamp updated_at
    }
```

ER図の実線は識別関連、破線は非識別関連を表します。
中間テーブルでは外部キーが複合主キーの一部となるため、
識別関連として表記しています。

通知およびAPIトークンの関連は論理的なポリモーフィック関連です。
データベースの外部キー制約ではありません。

### 主なリレーション

| 関係 | リレーション |
| --- | --- |
| ユーザーと書籍 | 1対多 |
| ユーザーとレビュー | 1対多 |
| 書籍とレビュー | 1対多 |
| 書籍とジャンル | 多対多 |
| ユーザーとお気に入り書籍 | 多対多 |
| ユーザーとレビューへのいいね | 多対多 |
| ユーザーと読書計画 | 1対多 |
| 書籍と読書計画 | 1対多 |
| 読書計画と通知履歴 | 1対多 |
| ユーザーと通知 | ポリモーフィック |
| ユーザーとAPIトークン | ポリモーフィック |

### 主なデータベース制約

| テーブル | 制約 |
| --- | --- |
| users | emailのユニーク制約 |
| books | isbnのユニーク制約 |
| genres | nameのユニーク制約 |
| book_genre | book_idとgenre_idの複合主キー |
| reviews | user_idとbook_idの複合ユニーク制約 |
| reviews | ratingを1〜5に制限するCHECK制約 |
| favorites | user_idとbook_idの複合主キー |
| review_likes | user_idとreview_idの複合主キー |
| reading_plan_reminder_logs | reading_plan_id、reminder_type、target_dateの複合ユニーク制約 |
| personal_access_tokens | tokenのユニーク制約 |

reading_plansではstatusとtarget_dateの複合インデックスを設定しています。

同一ユーザー・同一書籍の進行中の読書計画を1件に制限する処理は、
アプリケーション側のバリデーション、トランザクション、
ユーザーレコードの行ロックによって管理しています。

notificationsおよびpersonal_access_tokensは
Laravelのポリモーフィックリレーションを使用しています。

これらのリレーションは論理的な関連であり、
通常の外部キー制約ではありません。

ER図では主要機能に関連するテーブルを掲載しています。
Laravel標準のpassword_reset_tokens、failed_jobs、
マイグレーション管理用のmigrationsは省略しています。

## 使用技術

| 項目 | 使用技術・確認時のバージョン |
| --- | --- |
| OS | Windows 11 / WSL2 |
| 開発環境 | Docker Desktop / Laravel Sail 1.69.0 |
| 言語 | PHP 8.5.12 |
| フレームワーク | Laravel 10.50.4 |
| データベース | MySQL 8.4.10 |
| Web認証 | Laravel Fortify 1.36.2 |
| API認証 | Laravel Sanctum 3.3.3 |
| テンプレート | Blade |
| CSS | Tailwind CSS 3 |
| JavaScript | Alpine.js / JavaScript |
| ビルドツール | Vite 5.4.21 |
| Node.js | 24.22.3 |
| npm | 12.2.2 |
| Composer | 2.11.2 |
| REPL | Laravel Tinker 2.11.1 |
| テスト | PHPUnit 10.5.66 |
| カバレッジ計測 | Xdebug 3.5.3 |
| コード整形 | Laravel Pint 1.30.4 |
| バージョン管理 | Git / GitHub |
| 外部API | Google Books API |
| DB管理 | phpMyAdmin |

バージョンは開発・検証時点のものです。
Dockerイメージの取得時期によってパッチバージョンが異なる場合があります。

## 開発環境構築

本プロジェクトはCOACHTECHの要件シートに記載された
環境構築手順を基準として開発しています。

初期プロジェクトの構築にはPHP 8.2のComposer用コンテナを使用し、
アプリケーションの実行にはPHP 8.5のLaravel Sail環境を使用します。

以下は完成済みの本リポジトリをクローンして、
開発・採点用の環境を再構築するための手順です。

### 1. 必要な環境

- Git
- Docker Desktop
- Docker Compose
- WSL2（Windowsの場合）

ホスト側へのPHP・Composer・Node.jsのインストールは不要です。

以下のコマンドはWSL2上での実行を想定しています。

### 2. リポジトリのクローン

```bash
git clone https://github.com/hrms-hub/bookshelf-app.git
cd bookshelf-app
```

Laravelプロジェクトのソースコード、Sailの設定、実装済みのBladeテンプレート、
マイグレーション、依存関係のロックファイルは
本リポジトリに含まれています。

そのため、composer create-projectやsail:installを
再実行する必要はありません。

### 3. 環境設定ファイルの作成

```bash
cp .env.example .env
```

.envの該当項目を以下のように設定します。

```dotenv
APP_NAME=BookShelf
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=sail
DB_PASSWORD=password
```

DB_HOSTにはlocalhostではなくmysqlを指定してください。

上記のパスワードはCOACHTECH指定のローカル開発用設定です。
本番環境では使用しないでください。

### 4. Composer依存関係のインストール

COACHTECH指定のComposer用Dockerイメージを使用します。

```bash
docker run --rm \
  -u "$(id -u):$(id -g)" \
  -v "$(pwd):/var/www/html" \
  -w /var/www/html \
  -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
  laravelsail/php82-composer:latest \
  composer install
```

composer.lockに従って依存関係をインストールします。

PHP 8.2は初期構築時の依存関係インストールに使用するものであり、
アプリケーションの実行環境はPHP 8.5です。

composer updateは原則として実行しないでください。

### 5. Laravel Sailの起動

Docker Desktopを起動した状態で実行します。

```bash
./vendor/bin/sail up -d
```

起動状況を確認します。

```bash
docker compose ps
```

MySQLが接続可能になってから、以降の手順へ進んでください。

PHP 8.5、MySQL 8.4、phpMyAdminの設定は
compose.yamlに含まれています。

PHPのバージョンを確認します。

```bash
./vendor/bin/sail php -v
```

PHP 8.5.xであることを確認してください。

### 6. アプリケーションキーの生成

```bash
./vendor/bin/sail artisan key:generate
```

既存環境のAPP_KEYは不用意に再生成しないでください。

### 7. マイグレーションと初期データ登録

新規構築した開発環境で以下を実行します。

```bash
./vendor/bin/sail artisan migrate --seed
```

Seederによって以下のサンプルデータを登録します。

- ユーザー
- ジャンル
- 書籍
- レビュー
- お気に入り
- レビューへのいいね
- 読書計画

既存の開発用DBに対してmigrate:freshを実行しないでください。

#### 初期データの仕様

| データ | 登録内容 |
| --- | --- |
| ユーザー | 5人 |
| ジャンル | 10種類 |
| 書籍 | 11冊 |
| 書籍登録者 | ユーザーからランダムに選択 |
| レビュー | 各書籍2〜4件、合計22〜44件 |
| レビュー評価 | 1〜5のランダム値 |
| レビューコメント | 評価別の14種類のテンプレート |
| お気に入り | 19件 |
| レビューへのいいね | レビュー件数に応じて変動 |
| 読書計画 | 6件 |

同一ユーザー・同一書籍のレビューは重複させず、
自分自身のレビューへのいいねも登録しません。

上記の件数は新規データベースへの初回投入を前提としています。
ランダム生成のため、登録者やレビューの分布は実行ごとに変動します。

既存データベースへの再投入を前提とした処理ではありません。

### 8. フロントエンドのセットアップ

Vite、Tailwind CSS 3、Alpine.js、
@tailwindcss/formsの設定は本リポジトリに含まれています。

package-lock.jsonに従って依存関係をインストールします。

```bash
./vendor/bin/sail npm ci
```

開発中は別ターミナルでViteを起動し、
起動した状態を維持してください。

既知の脆弱性があるため、Vite開発サーバーを
外部ネットワークへ公開しないでください。
採点時などの動作確認では、npm run buildによる
ビルド済みアセットの利用を推奨します。

```bash
./vendor/bin/sail npm run dev
```

開発サーバーを使用せずに動作確認する場合は、
Viteを停止してから以下を実行します。

```bash
./vendor/bin/sail npm run build
```

### 9. ブラウザからアクセス

| サービス | URL |
| --- | --- |
| BookShelf | http://localhost |
| ログイン | http://localhost/login |
| ユーザー登録 | http://localhost/register |
| phpMyAdmin | http://localhost:8080 |

### 10. 開発環境の停止

Vite開発サーバーを使用している場合は、
Ctrl+Cで停止します。

```bash
./vendor/bin/sail stop
```

Dockerボリュームを削除するdown -vは使用しないでください。

### COACHTECH提供Bladeテンプレート

提供元：

https://github.com/coachtech-prepared-file/Preparedblade-mockcase-BookShelf

| ブランチ | 用途 |
| --- | --- |
| basic | 基本機能用テンプレート |
| advanced | 応用機能用テンプレート |

本プロジェクトには提供テンプレートを基にした
実装済みのresourcesディレクトリが含まれています。

完成済みの本リポジトリを利用する場合は、
提供テンプレートを再インポートする必要はありません。

再インポートすると実装済みの処理が上書きされる可能性があります。

### 日本語化

config/app.phpのlocaleをjaに設定し、
lang/jaディレクトリに日本語メッセージファイルを配置しています。

COACHTECHの指定に従い、laravel-lang系パッケージは使用しません。

## 動作確認用アカウント

Seederによって登録されるローカル開発用アカウントです。

| 名前 | メールアドレス | パスワード |
| --- | --- | --- |
| 山田太郎 | yamada@example.com | password |
| 鈴木花子 | suzuki@example.com | password |
| 田中一郎 | tanaka@example.com | password |
| 佐藤美咲 | sato@example.com | password |
| 高橋健太 | takahashi@example.com | password |

これらのアカウントは開発・動作確認専用です。
本番環境では使用しないでください。

## 主な画面

| 画面 | URL |
| --- | --- |
| 書籍一覧 | /books |
| 書籍詳細 | /books/{id} |
| 書籍登録 | /books/create |
| ジャンル管理 | /genres |
| お気に入り | /favorites |
| 評価ランキング | /ranking |
| マイ読書レポート | /reports |
| 読書計画 | /reading-plans |
| 通知一覧 | /notifications |

ゲストは書籍一覧・書籍詳細・ランキングを閲覧できます。
登録・編集などの操作にはログインが必要です。

## Google Books API

ISBN検索時の13桁の数字チェックは
IsbnSearchRequest（FormRequest）で実施しています。
ISBNチェックデジットの検証は行いません。

書籍登録画面でISBNを入力し、
Google Books APIから書籍情報を取得できます。

Google CloudでBooks APIを有効化し、
取得したAPIキーを.envに設定してください。

```dotenv
GOOGLE_BOOKS_API_KEY=取得したAPIキー
```

設定変更後：

```bash
./vendor/bin/sail artisan config:clear
```

APIキーはGitHubに登録しないでください。

GoogleBooksServiceで外部通信、タイムアウト、
エラー処理、出版日の正規化を管理しています。

外部APIの登録状況によっては、書籍情報や出版日を
取得できない場合があります。

## REST API

ベースURL：

```text
http://localhost/api/v1
```

### エンドポイント

| メソッド | エンドポイント | 認証 | 概要 |
| --- | --- | --- | --- |
| GET | /books | 不要 | 書籍一覧・検索・絞り込み |
| GET | /books/{id} | 不要 | 指定した書籍の詳細取得 |
| POST | /books | 必要 | 新規書籍の登録 |
| PUT | /books/{id} | 必要 | 所有する書籍の更新 |
| DELETE | /books/{id} | 必要 | 所有する書籍の削除 |

上記のエンドポイントには/api/v1を付加します。

### 認証ユーザー情報取得API

| メソッド | パス | 認証 | 概要 |
| --- | --- | --- | --- |
| GET | /api/user | 必要 | 認証ユーザーの情報取得 |

このエンドポイントは/api/v1配下ではありません。

### 書籍一覧APIの検索パラメータ

| パラメータ | 内容 |
| --- | --- |
| keyword | 書籍タイトル・著者名 |
| genre | ジャンルID |
| page | ページ番号 |
| per_page | 取得件数（既定20件、最大100件） |

### 公開APIの利用例

```bash
curl -H "Accept: application/json" \
  "http://localhost/api/v1/books?per_page=10"
```

```bash
curl -H "Accept: application/json" \
  "http://localhost/api/v1/books/1"
```

### Sanctumトークンの発行

開発用DBのサンプルユーザーを利用します。

```bash
./vendor/bin/sail artisan tinker
```

Tinker内で以下を実行します。

```php
$user = App\Models\User::where('email', 'yamada@example.com')->firstOrFail();

$user->createToken('api-test', ['*'], now()->addHour())->plainTextToken;
```

発行されたトークンを控え、Tinkerを終了します。

```php
exit
```

### 認証付きAPIの利用例

WSL上でトークンを入力します。

```bash
read -rs -p "API Token: " TOKEN
echo
```

書籍登録の例：

```bash
curl -X POST \
  "http://localhost/api/v1/books" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d '{
    "title": "APIテスト書籍",
    "author": "テスト著者",
    "isbn": "9780000000001",
    "published_date": "2025-01-01",
    "description": "API動作確認用の書籍",
    "genres": [1]
  }'
```

ISBNは未登録の値、genresは実在するジャンルIDを指定してください。

PUT・DELETEには対象書籍のIDを指定します。
更新・削除は書籍の所有者のみ実行できます。

利用終了後はシェル変数を削除します。

```bash
unset TOKEN
```

不要になったトークンはTinkerで対象を確認して削除できます。

```php
$user = App\Models\User::where('email', 'yamada@example.com')->firstOrFail();

$user->tokens()->where('name', 'api-test')->delete();
```

### HTTPステータスコード

| コード | 内容 |
| --- | --- |
| 200 | 取得・更新成功 |
| 201 | 登録成功 |
| 204 | 削除成功 |
| 401 | 認証エラー |
| 403 | 権限エラー |
| 404 | 対象書籍が存在しない |
| 422 | バリデーションエラー |

書籍の登録者は認証ユーザーから自動設定します。
リクエストからuser_idを指定することはできません。

## 読書計画

読書計画には以下の3種類のステータスがあります。

| ステータス | 内容 |
| --- | --- |
| in_progress | 進行中 |
| completed | 読了 |
| expired | 期限切れ |

- 同一ユーザー・同一書籍の進行中計画は1件まで
- 読了済み・期限切れの書籍は再登録可能
- 読書期限は当日以降
- 読了済み・期限切れの計画は編集不可
- 他のユーザーの計画は操作不可

トランザクションと行ロックによる排他制御を実装しています。

## リマインダー通知

以下のタイミングでデータベース通知を作成します。

- 読書期限の3日前
- 読書期限の当日
- 読書期限の3日後

期限を過ぎた進行中の読書計画は期限切れに更新します。

通知ログの複合ユニーク制約、トランザクション、
行ロックによって重複通知を防止します。

### Schedulerの起動

WSLの別ターミナルで以下を実行します。

```bash
./vendor/bin/sail artisan schedule:work
```

毎朝9時（Asia/Tokyo）にリマインダー処理を実行する設定です。

停止する場合はCtrl+Cを押してください。

### スケジュールの確認

```bash
./vendor/bin/sail artisan schedule:list
```

### リマインダーの手動実行

```bash
./vendor/bin/sail artisan reading-plans:remind
```

手動実行でも読書計画の状態更新や通知作成が行われます。
単なる読み取り専用コマンドではありません。

## テスト環境

### データベースの分離

| 環境 | データベース | 設定ファイル |
| --- | --- | --- |
| 開発環境 | laravel | .env |
| テスト環境 | bookshelf_testing | .env.testing |

テスト実行による開発用データの消失を防ぐため、
テスト専用データベースを使用しています。

### テスト専用DBの作成

MySQLコンテナの起動後に実行します。

以下はDB_USERNAME=sailの場合の新規構築用設定です。

```bash
docker compose exec -T mysql sh -c '
MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -u root \
-e "CREATE DATABASE IF NOT EXISTS bookshelf_testing;
GRANT ALL PRIVILEGES ON bookshelf_testing.* TO '\''sail'\''@'\''%'\'';"
'
```

既存のbookshelf_testingは削除しません。

### テスト環境設定ファイルの作成

.env.testingが存在しない場合に実行します。

```bash
cp .env .env.testing
```

.env.testingの該当項目を以下のように設定します。

```dotenv
APP_ENV=testing

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=bookshelf_testing
DB_USERNAME=sail
DB_PASSWORD=password

CACHE_DRIVER=array
SESSION_DRIVER=array
QUEUE_CONNECTION=sync
MAIL_MAILER=array
```

DB_PASSWORDは実際の開発環境のMySQL設定と一致させてください。

.envおよび.env.testingはGitの管理対象外です。

### テスト時の安全対策

phpunit.xmlで以下の値を強制設定しています。

- APP_ENV=testing
- DB_CONNECTION=mysql
- DB_DATABASE=bookshelf_testing

BasicFeatureTestCaseではRefreshDatabaseの実行前に
以下の項目を検証しています。

- アプリケーションの実行環境
- データベース接続方式
- 実際に接続しているデータベース名

条件を満たさない場合はテストを停止し、
データベースの初期化処理を実行しません。

### テスト用DBへの接続確認

```bash
./vendor/bin/sail artisan config:clear

./vendor/bin/sail artisan tinker --env=testing \
  --execute="dump(app()->environment(), config('database.default'), Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db);"
```

期待する値：

```text
"testing"
"mysql"
"bookshelf_testing"
```

上記の値を確認してから自動テストを実行してください。

### 自動テスト

```bash
./vendor/bin/sail artisan test
```

### カバレッジ計測

```bash
XDEBUG_MODE=coverage ./vendor/bin/sail artisan test --coverage
```

### コードスタイルの確認

```bash
./vendor/bin/sail pint --test
```

### セキュリティ監査

```bash
./vendor/bin/sail composer audit
./vendor/bin/sail npm audit
```

既知の脆弱性が検出される点については、
後述の「既知の制約・今後の課題」を参照してください。

## 最終テスト結果

2026年12月7日時点の検証結果です。

| 項目 | 結果 |
| --- | --- |
| 自動テスト | 110件合格 |
| 失敗テスト | 0件 |
| アサーション | 1,481件 |
| コードカバレッジ | 92.3% |
| カバレッジ目標 | 80%以上 |
| テスト実行時間 | 8.20秒 |
| Laravel Pint | 140ファイル合格 |
| 戻り値の型宣言率（簡易集計） | 158/158メソッド（100%） |
| フロントエンドビルド | 成功 |
| git diff --check | エラーなし |

設計資料のテスト項目は基本52件、応用44件の合計96件です。

自動テスト110件の合格は、設計資料の96項目すべてとの
個別照合が完了したことを意味するものではありません。

## 主なディレクトリ構成

```text
bookshelf-app/
├── app/
│   ├── Console/
│   ├── Enums/
│   ├── Http/
│   │   ├── Controllers/
│   │   ├── Requests/
│   │   └── Resources/
│   ├── Models/
│   ├── Notifications/
│   ├── Policies/
│   └── Services/
├── config/
├── database/
│   ├── factories/
│   ├── migrations/
│   └── seeders/
├── resources/
│   └── views/
├── routes/
│   ├── api.php
│   └── web.php
├── tests/
│   ├── Feature/
│   └── Unit/
├── .env.example
├── compose.yaml
├── composer.json
├── composer.lock
├── package.json
├── phpunit.xml
└── README.md
```

## セキュリティ対策

- Fortifyによるユーザー認証
- パスワードのハッシュ化
- CSRF対策
- FormRequestなどによる入力値検証
- Policyによる認可制御
- SanctumによるAPI認証
- 無効・期限切れAPIトークンの拒否
- 認証ユーザーからの登録者ID設定
- トランザクションと排他制御
- ユニーク制約による重複防止
- 開発用DBとテスト用DBの分離
- APIキーなどの機密情報のGit管理除外

## 既知の制約・今後の課題

### Laravelのセキュリティサポート

本アプリケーションでは模擬案件の開発環境を維持するため、
Laravel 10を使用しています。

Laravel 10はセキュリティサポートが終了しています。

2026年12月2日の検証時点でComposer auditにより
laravel/frameworkに関する5件の脆弱性情報が検出されています。

主な内容：

- 並行処理に関する出力インジェクション
- デバッグ画面に関するXSS
- 一時署名付きURLのパス処理
- メールアドレス検証に関するCRLFインジェクション

上記は重複報告を含むため、脆弱性の種類としては4種類です。

セキュリティ監査は未合格です。
本番公開前にはサポート対象バージョンへのアップグレードと
再検証が必要です。

### npm依存関係のセキュリティ

2026年12月7日の新規環境構築時にnpm auditを実施し、
2件の脆弱性報告（moderate 1件、high 1件）が検出されました。

主な対象はesbuild 0.21.5と、それに依存するViteです。

esbuildの開発サーバーに関する脆弱性：
https://github.com/advisories/GHSA-67mh-4wv8-2f99

npm audit fix --forceはViteのメジャーバージョン変更を伴うため、
指定された開発環境との互換性を維持する目的で実行していません。

npm 12ではesbuildのインストールスクリプトがブロックされましたが、
npm ciおよびnpm run buildは正常に完了しました。

脆弱性は未解消です。
開発サーバーを外部ネットワークに公開せず、
本番公開前には依存関係の更新と再検証が必要です。

### PHP 8.5とSanctumの互換性

PHP 8.5とLaravel Sanctum 3.3.3の組み合わせで、
createTokenメソッドのnullable引数に関する
非推奨警告が確認されています。

vendor配下のライブラリを直接変更する対応は行っていません。

### 同時リクエストの検証

読書計画の排他制御および関連する自動テストは実装済みですが、
実際に複数の同時リクエストを発生させる競合検証は未実施です。

### Schedulerの定時実行

スケジュール設定、手動実行、通知作成、
重複通知防止の動作は確認済みです。

実際の午前9時の定時実行については未検証です。

### 環境構築手順

2026年12月7日に既存開発環境と分離した検証環境を構築し、
ローカルリポジトリからの新規クローンによる再現性を確認しました。

| 検証項目 | 結果 |
| --- | --- |
| Composer依存関係のインストール | 成功 |
| Laravel Sailの起動 | 成功 |
| マイグレーション14件 | 成功 |
| Seeder7種類 | 成功 |
| npm ci | 成功 |
| Viteビルド | 成功 |
| WebページのHTTPレスポンス | 正常 |
| 公開書籍一覧API | 正常 |
| ブラウザ動作確認12項目 | 正常 |
| テスト専用DBの構築 | 成功 |
| 自動テスト | 110件合格 |
| コードカバレッジ | 92.2% |

上記はコード品質改善前の新規環境構築結果です。

その後、Seederの応用要件対応、ISBN検索のFormRequest化、
型宣言およびPHPDocの改善を行いました。

修正後の既存開発環境では全110件の自動テストに合格し、
コードカバレッジ92.3%を確認しています。

修正済みSeederについては、検証環境に専用DBを新規作成し、
全マイグレーションとSeederの実行を確認しました。

検証時の初期データは書籍11冊、レビュー35件であり、
書籍ごとのレビュー数、評価範囲、重複防止、
評価別コメントおよび日本語データの整合性を確認しています。

Dockerイメージは既存のイメージを利用しており、
キャッシュや既存イメージを使用しない完全な新規ビルドは未検証です。

### 本番環境への公開

本アプリケーションは学習・模擬案件用です。

本番公開時には依存ライブラリの更新、
HTTPS、環境変数の管理、バックアップ、監視、
Schedulerの常時稼働などの追加対策が必要です。

## 開発目的

COACHTECHの新模擬案件を通じて、
LaravelによるWebアプリケーション開発、
データベース設計、認証・認可、REST API、
自動テスト、コード品質および保守性について学習しました。

## 作成者

原 政人

COACHTECH 新模擬案件 BookShelf

GitHub: https://github.com/hrms-hub
