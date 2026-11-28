# Kurage BI Base 導入の手順

AI が集計を作り、人が確かめた集計だけをダッシュボードと定期のメールで共有する BI です。
Laravel 13 と Filament 5（どちらも MIT ライセンス）で作っています。

## 動作環境

- PHP 8.3 以上（pdo_sqlite・mbstring・openssl・intl・fileinfo）
- 共有レンタルサーバーで動きます。Java や Node.js のサーバーは要りません
- 管理画面のデータ（保存した集計・定義集・記録）は SQLite に入ります
- **集計するデータ（つなぎ先）は SQLite のファイルです。** 業務システムのデータを SQLite で書き出して置くか、SQLite で動いている業務システムのファイルを指します。MySQL などへの直接の接続は、この版には入っていません

配布物の `app/` には、本番に必要な部品（vendor・画面の css と js）が入っています。composer は要りません。

## 1. 置く

`app/` の中身を、公開フォルダの**外**に置きます（例: `~/kbibase_app`）。

公開フォルダには `app/public/` の中身だけを置きます（例: `~/www/kbibase/`）。その `index.php` の中の `__DIR__.'/../` を、本体の場所に書き換えます。

```php
// 例: 公開フォルダが ~/www/kbibase/ で、本体が ~/kbibase_app のとき
require __DIR__.'/../../kbibase_app/vendor/autoload.php';
$app = require_once __DIR__.'/../../kbibase_app/bootstrap/app.php';
```

サーバーのドキュメントルートを `app/public` にできる場合は、書き換えは要りません。

## 2. 設定

```sh
cd ~/kbibase_app
cp .env.example .env
php artisan key:generate
```

`.env` で次を決めます。

| 項目 | 内容 |
|---|---|
| `APP_URL` | 公開するURL（例: `https://example.com/kbibase`） |
| `SESSION_PATH` | 公開するパス（例: `/kbibase`）。同じドメインのほかのページと Cookie を分けます |
| `KBIBASE_ADMIN_EMAILS` | 管理画面に入れる人のメールアドレス（カンマ区切り） |
| `MAIL_*` | 定期のメールの送り方（sendmail か SMTP）と差出人 |
| `KBIBASE_MCP_TOKEN` | HTTP で MCP を使うときの合言葉（使わないなら空のまま） |

```sh
touch database/database.sqlite
php artisan migrate --force
php artisan make:filament-user        # 管理者を作る（メールは KBIBASE_ADMIN_EMAILS に入れたもの）
php artisan optimize
```

`https://example.com/kbibase/admin` を開いてログインします。

## 3. 見本で試す（任意）

```sh
php artisan kbibase:demo-seed
```

架空の会社「くらげ商事」の約2年分の受注データ（`database/demo_business.sqlite`）と、そのつなぎ先・数字の定義・確認済みの集計・ダッシュボードが入ります。消すときは、管理画面で消すか `--fresh`（集計・定義・つなぎ先・記録を消してから入れ直す）を使います。

## 4. 自社のデータをつなぐ

管理画面の「データのつなぎ先」で登録します。

- データベース: SQLite のファイルのパス
- 見てよい表: 集計に使う表だけ
- 見せない列: 個人情報など（`表.列` か `列`）。AI からも見えなくなります

集計は読み取り専用で開き、実行できるのはデータを読む SQL（SELECT か WITH で始まる1文）だけです。件数（最大 10,000 行）と時間（30 秒）に上限があります。

## 5. 数字の定義集と集計

「数字の定義集」に、受注・売上などの数え方を書きます。AI は集計の前に必ず読みます。

期間で切り替える集計は、SQL に日付を直接書かずに `created_at >= {{from}} AND created_at < {{to}}` と書きます。ダッシュボードの「期間」で選んだ日付が入ります。

AI が保存した集計は「確認待ち」で入ります。人が中身を見て「確認済みにする」を押したものだけが、ダッシュボードと定期のメールに出ます。

## 6. AI をつなぐ（MCP）

道具は9つです（つなぎ先・定義集を読む、読むだけで集計、集計を保存、ダッシュボードに置く など）。AI の操作は「AIの操作記録」にすべて残ります。

- **SSH で（おすすめ）**: 手元のパソコンで `mcp/kbibase_mcp_ssh.php` を MCP のサーバーとして登録します。SSH でサーバーに入り `php artisan kbibase:mcp-call` を動かします。接続先は環境変数 `KBIBASE_ENV_FILE`（HETEML_SSH_HOST・PORT・USER・PASS を書いたファイル）、`KBIBASE_APP_DIR`、`KBIBASE_PHP` で変えられます
  ```sh
  claude mcp add kbibase -s user -- php /path/to/mcp/kbibase_mcp_ssh.php
  ```
- **HTTP で**: `POST https://example.com/kbibase/mcp`（`Authorization: Bearer <KBIBASE_MCP_TOKEN>`）。レンタルサーバーの WAF が、本文に SQL がある通信を止めることがあります。その場合は SSH を使ってください

## 7. 定期のメール

保存した集計の編集画面の「定期のメール」で、間隔・時刻・送り先を決めます。送るのは確認済みの集計だけです。

1時間に1回、次のコマンドを動かしてください（cron など）。送る時刻を過ぎた集計だけを送ります。

```sh
cd ~/kbibase_app && php artisan kbibase:send-reports
```

`--dry-run` で送る予定のものだけを出し、`--question=ID --to=宛先` で1件だけ試しに送れます。

## レンタルサーバーで気をつけること

- サイト全体の Content-Security-Policy が `unsafe-eval` を許さないと、管理画面（Livewire・Alpine.js）が動きません。`public/.htaccess` でこのフォルダだけ置き換えています。お使いのサーバーに合わせて直してください
- 管理画面のフォームは、操作のたびに中身をサーバーに送ります。WAF が SQL を含む通信を止めるサーバーがあるため、編集画面では SQL を表示だけにしています（SQL を作る・変えるのは AI の役目です）
- `public/.htaccess` は検索エンジンに載せない設定（noindex）にしています

## ライセンス

MIT ライセンス（`LICENSE`）。Laravel・Filament ほか同梱の部品は、それぞれのライセンスに従います。
