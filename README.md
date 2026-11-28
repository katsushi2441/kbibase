# Kurage BI Base（kbibase）

AI が集計を作り、Laravel ＋ Filament が保存・表示・共有を受け持つ、MCP 対応の BI。
構想: https://exbridge.jp/vibeblog/2026-11-28-bi-tool-ai-laravel-filament.html

## いまの状態（2026-11-28）

- Laravel 13.44 ＋ Filament 5.12 のひな形。heteml（PHP 8.3.37）で動作を確認
- 公開先: https://exbridge.jp/kbibase/admin （ログイン必須・noindex・robots で拒否）
- 管理者: aixec/.env の KBIBASE_ADMIN_EMAIL / KBIBASE_ADMIN_PASS。入れる人は KBIBASE_ADMIN_EMAILS（config/kbibase.php）

## 置き方

- 本体: heteml の `~/kbibase_app`（公開フォルダの外）
- 入口: `~/web/exbridge_jp/kbibase/`（public/ の中身。index.php は本体を `../../../kbibase_app` から読む）
- `bash deploy/deploy.sh` で送る（.env・storage の中身・データベースは送らない）
- 依存の取得は手元の Docker（`composer:2`）。`composer.json` の platform は PHP 8.3 に固定（heteml に合わせる）

## heteml で踏んだこと

- exbridge.jp 全体の CSP が `unsafe-eval` を許さないため、Filament（Alpine.js・Livewire）が動かず、ログインが進まない。
  `public/.htaccess` で、この下だけ CSP を置き換えている
- 本番（APP_ENV=production）では、User に `FilamentUser::canAccessPanel` が無いと 403。メールアドレスで許可している
- Cookie は `SESSION_PATH=/kbibase` で、exbridge.jp のほかのページと混ざらないようにしている

## データのつなぎ先（読むだけ）— できた（2026-11-28）

- 管理画面「データのつなぎ先」で登録する。見てよい表（allowed_tables）と、見せない列（denied_columns。`表.列` か `列`）を持つ
- 集計は `App\Services\ReadOnlyQuery` が行う
  - 元の SQLite は読むだけで開く（書き込みはデータベースの側で拒まれる）
  - 見てよい表は、見せない列を外した一時ビュー（TEMP VIEW）を同じ名前で作って元の表を隠す。見てはいけない表は空の一時ビューで隠す
  - SQL は SELECT か WITH で始まる1文だけ。書き換え・PRAGMA・ATTACH・`main.`／`temp.` を付けた直接の読み込み・`sqlite_master` などは拒む
  - 件数（既定 1,000・最大 10,000 行）と時間（30 秒）に上限
- 最初のつなぎ先: X-Direct（kvcart）の本番の SQLite。受注の個人情報の列（名前・会社・メール・電話・住所・送り先・IP・メモ・送り状番号・カードの記録など）は隠している

## 数字の定義集 — できた（2026-11-28）

- 管理画面「数字の定義集」。数字ごとに、名前・単位・数え方の説明・数える日付・見本の SQL を持つ。AI は集計の前に必ず読む
- X-Direct の定義: 受注件数・受注金額（税込）・入金済み金額（税込）・出荷済み件数・売れた商品の数・掲載中の商品数
  （どれもキャンセルと隠した注文＝試験の注文を除く。合計は 商品代金−値引き＋消費税＋送料）

## 保存した集計 — できた（2026-11-28）

- 管理画面「保存した集計」。集計ごとに、名前・つなぎ先・読むだけの SQL・使った数字の定義・見せ方（表・数字1つ・棒・折れ線）・確認の状態を持つ
- 詳細の画面に「結果」（最初の200行）と「中身（どう数えたか）」（確認・作った人・データ・使った定義・SQL）を出す
- 「実行する」で ReadOnlyQuery を通して実行し、結果を残す。「確認済みにする」は人が中身を確かめてから押す
- SQL を直すと、確認済みの印は外れる（中身が変わったので確かめ直す）。保存のときに読むだけの1文かを確かめる
- 時刻は日本時間（APP_TIMEZONE=Asia/Tokyo）。SQLite の now は世界標準時なので、「今月」は `date('now', '+9 hours', 'start of month')` で区切る
- X-Direct の見本（AI が作って確認待ち）: 日別の受注件数と受注金額・メーカー別の受注（今月）・今月の受注金額

## ダッシュボード — できた（2026-11-28）

- 確認済み（verified）で「ダッシュボードに出す」の印が付いた集計だけを、並び順（dashboard_sort）で並べる。確認待ちは出さない
- 見せ方ごとの部品: 数字1つ＝カード（QuestionStat）、棒・折れ線＝グラフ（QuestionChart。2つ目の数は右の目盛り）、表＝表（QuestionTable）
- 結果は最後の実行から5分たっていれば実行し直す（読むだけなので軽い）。各部品に「確認済み・何時点」を出す
- 出せる集計が無いときは、確認済みにする手順を案内する

## MCP の入口と AI の操作記録 — できた（2026-11-28）

- 道具（9つ）: list_sources・describe_source・list_metrics・run_query（読むだけ）・list_questions・get_question・
  save_question（必ず確認待ちで入る）・add_to_dashboard（確認済みになるまで出ない）・read_dashboard
- 処理は `App\Mcp\Server` で共通。呼ばれた道具は「AIの操作記録」（McpLog・見るだけ）にすべて残す
- 入口は2つ
  - **SSH（当社の Claude Code はこちら）**: `mcp/kbibase_mcp_ssh.php`（手元で動く stdio の MCP）が、heteml に SSH で入って
    `php artisan kbibase:mcp-call` を呼ぶ。SSH の接続先とパスワードは aixec/.env から読み、Claude Code の設定には書かない。
    接続は ControlMaster で10分使い回す
    - 登録: `claude mcp add kbibase -s user -- php /home/kojima/work/kbibase/mcp/kbibase_mcp_ssh.php`
  - **HTTP**: `POST https://exbridge.jp/kbibase/mcp`（Authorization: Bearer KBIBASE_MCP_TOKEN）。
    ただし heteml の WAF は本文に SQL があると 403 で止めるので、SQL を送る道具（run_query・save_question）は使えない
    （中身を隠して WAF を通り抜ける作りはしない）

### 定期のメール

- 保存した集計の編集画面の「定期のメール」で、間隔（毎日・毎週◯曜・毎月◯日）・時刻（日本時間）・送り先を決める
- 送るのは**確認済みの集計だけ**。送る直前に実行し直し、結果の表（最初の50行）・使った数字の定義・SQL・画面へのリンクを付けて送る
- 送る時刻から6時間を過ぎた回は飛ばす（止まっていた仕組みが動き出したときに、古い回をまとめて送らない）
- 詳細画面の「試しに送る」で、いまの結果を1か所だけに送れる（送った印は付かない）
- 送れた・送れなかったは「メールの送信記録」（ReportLog・見るだけ）に残す
- 送信: heteml の sendmail（`MAIL_MAILER=sendmail`・`MAIL_SENDMAIL_PATH="/usr/sbin/sendmail -t -i"`。heteml の sendmail は `-bs` に対応しておらず止まる）。差出人は info@exbridge.jp
- 動かす仕組み: heteml には crontab が無いので、当社の kdeck のゴール `kbibase-send-reports`（毎時）が
  `kurage_web/backend/kbibase_report_jobs.py` で SSH に入り `php artisan kbibase:send-reports` を動かす
  - 手で試す: `php artisan kbibase:send-reports --dry-run`・`--question=ID --to=宛先`

### 画面から SQL を送らない

heteml の WAF は、送る中身に SQL があると 403 で止める。Filament の編集画面はフォームの中身を操作のたびに送るので、
SQL の欄があると、どの欄を直しても保存できなくなる。そのため:

- 集計・定義集の編集画面では SQL を**表示だけ**にし、フォームの中身からも外す（保存しても SQL は変わらない）
- 集計を新しく作る・SQL を変えるのは AI（MCP・SSH 経由の save_question）の役目。画面の「新規作成」は出さない

### ダッシュボードの期間の絞り込み

- 集計の SQL に、日付を直接書かずに `created_at >= {{from}} AND created_at < {{to}}` と書く（引用符は付けない）
  - `{{from}}` は期間の最初の日の 00:00:00、`{{to}}` は最後の日の翌日の 00:00:00（日本時間の文字列）
  - 入るのはこちらで作った日時の文字列だけ（選んだ値がそのまま SQL に入ることはない）
- ダッシュボードの「期間」で、今日・昨日・今週・先週・今月・先月・直近7日・直近30日・今年・去年・全期間・日付を指定 から選ぶ
- 選ばないときや、メール・詳細画面では、集計ごとの「いつもの期間」（既定は今月）を使う
- `{{from}}`・`{{to}}` の無い集計は、期間を選んでも変わらない
- MCP: run_query に period（custom なら from・to）、save_question に default_period を渡せる

## これから作るもの

- 担当者などでの絞り込み（つなぎ先に担当者の列があるデータで必要になったら）
