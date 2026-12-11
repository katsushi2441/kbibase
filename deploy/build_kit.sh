#!/usr/bin/env bash
# 配布用の zip（kappstore で売るもの）を作る（2026-11-28）。
#   outputs/kbibase-kit-YYYYMMDD.zip  … app/（vendor は本番用だけ・画面の css と js 入り）・mcp/・INSTALL.md・LICENSE
# .env・データベース・ログ・テストは入れない。社内の情報が入っていないことを、最後に kit_forbidden.txt（手元だけ）で確かめる。composer は Docker の composer:2 で動かす（PHP 8.3 に固定した platform のまま）。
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

mkdir -p "$KIT/mcp"; cp "$ROOT/mcp/kbibase_mcp_ssh.php" "$KIT/mcp/"
cp "$ROOT/INSTALL.md" "$ROOT/LICENSE" "$KIT/"

# 確かめる: 社内の情報（kit_forbidden.txt の言葉）・秘密が残っていないこと（vendor は除く）。
# 言葉の一覧は公開しないので、手元だけの kbibase-sales に置く。
FORBID="${KBIBASE_KIT_FORBIDDEN:-$ROOT/../kbibase-sales/kit_forbidden.txt}"
[ -s "$FORBID" ] || { echo "！ $FORBID が無い（配布物を確かめられないので zip を作らない）" >&2; rm -rf "$WORK"; exit 1; }
if grep -rn -I -E -f "$FORBID" "$KIT" --exclude-dir=vendor --exclude-dir=css --exclude-dir=js --exclude-dir=fonts --exclude='*.svg' --exclude=welcome.blade.php; then
  echo "！ 配布物に社内の情報が残っている（上の行）。zip を作らない" >&2; rm -rf "$WORK"; exit 1
fi
find "$KIT" \( -name '.env' -o -name '*.sqlite' -o -name '*.log' -o -name '*.key' \) | grep . && { echo "！ .env・DB・ログが入っている" >&2; rm -rf "$WORK"; exit 1; } || true
OUT="$ROOT/outputs/kbibase-kit-$STAMP.zip"
rm -f "$OUT"; (cd "$WORK" && zip -qr "$OUT" kbibase)
rm -rf "$WORK"
ls -la "$OUT"; unzip -l "$OUT" | tail -1
