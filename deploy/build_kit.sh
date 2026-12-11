#!/usr/bin/env bash
# 配布用の zip（kappstore で売るもの）を作る（2026-11-28）。
#   outputs/kbibase-kit-YYYYMMDD.zip  … app/（vendor は本番用だけ・画面の css と js 入り）・mcp/・INSTALL.md・LICENSE
# .env・データベース・ログ・テストは入れない。当社の情報は置き換えて、最後に kit_forbidden.txt で確かめる。composer は Docker の composer:2 で動かす（PHP 8.3 に固定した platform のまま）。
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
STAMP=$(date +%Y%m%d)
WORK=$(mktemp -d)
KIT="$WORK/kbibase"
mkdir -p "$KIT" "$ROOT/outputs"
rsync -a --exclude '.env' --exclude 'vendor' --exclude 'node_modules' --exclude 'tests' --exclude '.git' \
  --exclude 'storage/logs/*' --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/views/*' --exclude 'database/*.sqlite' --exclude 'database/*.sqlite.new' \
  --exclude 'bootstrap/cache/*.php' --exclude 'CLAUDE.md' --exclude 'AGENTS.md' --exclude '.phpunit*' --exclude 'phpunit.xml' \
  "$ROOT/app/" "$KIT/app/"
docker run --rm -u "$(id -u)" -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -v "$KIT/app:/app" -w /app composer:2 \
  composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet --no-scripts
docker run --rm -u "$(id -u)" -e HOME=/tmp -v "$KIT/app:/app" -w /app composer:2 php artisan package:discover --ansi >/dev/null
rm -f "$KIT/app/bootstrap/cache/"*.php

# 配布用に置き換える（2026-12-11）: 当社のサーバー・パソコンの場所・社内の仕組みの名前を、どの会社でも通じる書き方にする。
# 置き換えは形で探す。見つからないもの（リポジトリ側で外したもの）は知らせて先へ進み、残っていないことは最後の grep で確かめる。
python3 - "$KIT" <<'PY'
import pathlib, re, sys
kit = pathlib.Path(sys.argv[1])
def sub(rel, pairs):
    p = kit / rel; s = p.read_text(encoding='utf-8')
    for pat, rep in pairs:
        s, n = re.subn(pat, rep, s)
        if not n: print(f"  （見つからない）{rel}: {pat}")
    p.write_text(s, encoding='utf-8')
# 画面の送信を止めるのはレンタルサーバーの WAF（どの画面・コマンドの注記も同じ言い方にする）
for f in sorted((kit / 'app').rglob('*.php')):
    if '/vendor/' in str(f): continue
    s = f.read_text(encoding='utf-8')
    if 'heteml の WAF' in s: f.write_text(s.replace('heteml の WAF', 'レンタルサーバーの WAF'), encoding='utf-8')
sub('app/app/Console/Commands/McpCall.php', [(r"heteml に SSH で入って", "サーバーに SSH で入って"), (r"SSH に入れるのは当社だけなので", "SSH に入れるのはサーバーの管理者だけなので")])
sub('app/app/Http/Controllers/McpController.php', [(r"当社の Claude Code は SSH の入口", "SQL を扱うときは SSH の入口")])
sub('app/app/Mcp/Server.php', [(r"SQL を扱う当社の Claude Code はこちらを使う", "SQL を扱うときはこちらがおすすめ")])
sub('app/app/Services/ReadOnlyQuery.php', [(r"heteml（8\.3）と手元（8\.5）", "PHP 8.3 と 8.5")])
sub('app/app/Filament/Resources/DataSources/Schemas/DataSourceForm.php', [(r"X-Direct の受注・商品", "通販サイトの受注・商品")])
sub('app/database/migrations/2026_11_28_072354_create_data_sources_table.php', [(r"例: X-Direct の受注", "例: 通販サイトの受注")])
sub('app/app/Console/Commands/SendReports.php', [(r"heteml には crontab が無いので、当社の kdeck（定期の仕組み）が\n \* 1時間に1回 SSH でこのコマンドを動かす。",
    "cron などの定期の仕組みで、\n * 1時間に1回このコマンドを動かす。")])
sub('app/public/.htaccess', [(r"# Kurage BI Base（https://[^）]+）— [0-9-]+\n# [a-z.]+ 全体の CSP は", "# Kurage BI Base\n# サイト全体の CSP が")])
PY

# MCP の SSH の入口: 接続先・PHP の場所は環境変数で渡す（当社のサーバー・パソコンの場所は入れない）
mkdir -p "$KIT/mcp"
python3 - "$ROOT/mcp/kbibase_mcp_ssh.php" "$KIT/mcp/kbibase_mcp_ssh.php" <<'PY'
import sys
s = open(sys.argv[1], encoding='utf-8').read()
for a, b in [
    ("heteml に SSH で入って Kurage BI Base を呼ぶ（2026-11-28）", "サーバーに SSH で入って Kurage BI Base を呼ぶ"),
    ("heteml の WAF は、HTTP の本文に", "レンタルサーバーの WAF は、HTTP の本文に"),
    ("当社が heteml を管理するのと同じ SSH で、", "SSH で、"),
    ("php /home/kojima/work/kbibase/mcp/kbibase_mcp_ssh.php", "php /path/to/mcp/kbibase_mcp_ssh.php"),
    ("SSH の接続先とパスワードは aixec/.env（", "SSH の接続先とパスワードは KBIBASE_ENV_FILE のファイル（"),
    ("getenv('KBIBASE_ENV_FILE') ?: '/home/kojima/work/aixec/.env'", "getenv('KBIBASE_ENV_FILE') ?: (getenv('HOME') . '/.kbibase-ssh.env')"),
    ("getenv('KBIBASE_PHP') ?: '/home/users/1/exbridge/bin/php'", "getenv('KBIBASE_PHP') ?: 'php'"),
    ("/** heteml で kbibase:mcp-call を動かし", "/** サーバーで kbibase:mcp-call を動かし"),
    ('"aixec/.env に HETEML_SSH_HOST・USER・PASS がありません', '"KBIBASE_ENV_FILE のファイル（既定は ~/.kbibase-ssh.env）に HETEML_SSH_HOST・USER・PASS がありません'),
]:
    assert a in s, a
    s = s.replace(a, b)
open(sys.argv[2], 'w', encoding='utf-8').write(s)
PY
cp "$ROOT/INSTALL.md" "$ROOT/LICENSE" "$KIT/"

# 確かめる: 社内の情報（kit_forbidden.txt の言葉）・秘密が残っていないこと（vendor は除く）。
# 言葉の一覧は公開しないので、手元だけの kbibase-sales に置く。
FORBID="${KBIBASE_KIT_FORBIDDEN:-/home/kojima/work/kbibase-sales/kit_forbidden.txt}"
[ -s "$FORBID" ] || { echo "！ $FORBID が無い（配布物を確かめられないので zip を作らない）" >&2; rm -rf "$WORK"; exit 1; }
if grep -rn -I -E -f "$FORBID" "$KIT" --exclude-dir=vendor --exclude-dir=css --exclude-dir=js --exclude-dir=fonts --exclude='*.svg' --exclude=welcome.blade.php; then
  echo "！ 配布物に社内の情報が残っている（上の行）。zip を作らない" >&2; rm -rf "$WORK"; exit 1
fi
find "$KIT" \( -name '.env' -o -name '*.sqlite' -o -name '*.log' -o -name '*.key' \) | grep . && { echo "！ .env・DB・ログが入っている" >&2; rm -rf "$WORK"; exit 1; } || true
OUT="$ROOT/outputs/kbibase-kit-$STAMP.zip"
rm -f "$OUT"; (cd "$WORK" && zip -qr "$OUT" kbibase)
rm -rf "$WORK"
ls -la "$OUT"; unzip -l "$OUT" | tail -1
