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

## これから作るもの

1. データのつなぎ先（読むだけ）: まず X-Direct（kvcart）の SQLite
2. 数字の定義集（受注・売上・粗利などの数え方）
3. 保存した集計（SQL・条件・結果・確認済みの印）
4. ダッシュボード（数字のカード・グラフ・絞り込み）
5. MCP の入口（定義集を読む・読むだけの集計・保存・ダッシュボードに置く）と操作の記録
6. 定期のメール
