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

## これから作るもの

1. 数字の定義集（受注・売上・粗利などの数え方）
2. 保存した集計（SQL・条件・結果・確認済みの印）
3. ダッシュボード（数字のカード・グラフ・絞り込み）
4. MCP の入口（定義集を読む・読むだけの集計・保存・ダッシュボードに置く）と操作の記録
5. 定期のメール
