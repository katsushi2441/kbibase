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

## これから作るもの

1. MCP の入口（定義集を読む・読むだけの集計・保存・ダッシュボードに置く）と操作の記録
2. 定期のメール
3. ダッシュボードの絞り込み（期間・担当など）
