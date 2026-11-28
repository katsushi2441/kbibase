#!/usr/bin/env bash
# Kurage BI Base の公開デモを proto.exbridge.jp/kbibase/ に置く（2026-11-28）。
#   本体: ~/kbibase_demo_app（公開フォルダの外。本番の ~/kbibase_app とは別）
#   入口: ~/web/proto_exbridge_jp/kbibase/（public/ の中身＋ demo/img → demo-img/）
# データは架空の会社「くらげ商事」。毎時 kdeck のゴール kbibase-demo-reset が `kbibase:demo-seed --fresh` で元に戻す。
# デモのログイン（公開する）は aixec/.env の KBIBASE_DEMO_EMAIL・KBIBASE_DEMO_PASSWORD。
set -euo pipefail
cd "$(dirname "$0")/../app"
set -a; . /home/kojima/work/aixec/.env; set +a
: "${KBIBASE_DEMO_PASSWORD:?aixec/.env に KBIBASE_DEMO_PASSWORD が無い}"
export SSHPASS="$HETEML_SSH_PASS"
SSH="sshpass -e ssh -o StrictHostKeyChecking=no -p $HETEML_SSH_PORT"
DEST="$HETEML_SSH_USER@$HETEML_SSH_HOST"
PHP=/home/users/1/exbridge/bin/php
rsync -az --delete -e "$SSH" \
  --exclude '.env' --exclude 'storage/logs/*' --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/views/*' --exclude 'database/*.sqlite' --exclude 'database/*.sqlite.new' --exclude 'node_modules' --exclude 'tests' --exclude '.git' \
  ./ "$DEST:kbibase_demo_app/"
TMP=$(mktemp -d); cp -a public/. "$TMP/"
sed -i "s#__DIR__.'/../#__DIR__.'/../../../kbibase_demo_app/#g" "$TMP/index.php"
# デモの説明ページ（/kbibase/）は検索に載せる。管理画面（/kbibase/admin…）だけ noindex
python3 - "$TMP/.htaccess" <<'PY'
import sys
p = sys.argv[1]; s = open(p).read()
s = s.replace('  Header always set X-Robots-Tag "noindex, nofollow"\n',
              '  <If "%{THE_REQUEST} =~ m#^[A-Z]+ /kbibase/(admin|livewire)#">\n    Header always set X-Robots-Tag "noindex, nofollow"\n  </If>\n')
assert '/kbibase/(admin|livewire)#' in s
open(p, 'w').write(s)
PY
mkdir -p "$TMP/demo-img"; cp -a ../demo/img/. "$TMP/demo-img/" 2>/dev/null || true
rsync -az -e "$SSH" "$TMP/" "$DEST:web/proto_exbridge_jp/kbibase/"
rm -rf "$TMP"
$SSH "$DEST" bash -s <<REMOTE
set -e
cd ~/kbibase_demo_app
mkdir -p storage/logs storage/framework/sessions storage/framework/cache/data storage/framework/views bootstrap/cache
if [ ! -f .env ]; then
  cat > .env <<ENV
APP_NAME="Kurage BI Base"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://proto.exbridge.jp/kbibase
APP_TIMEZONE=Asia/Tokyo
APP_LOCALE=ja
APP_FALLBACK_LOCALE=ja
LOG_CHANNEL=single
LOG_LEVEL=warning
DB_CONNECTION=sqlite
SESSION_DRIVER=file
SESSION_PATH=/kbibase
CACHE_STORE=file
QUEUE_CONNECTION=sync
MAIL_MAILER=log
KBIBASE_DEMO=true
KBIBASE_ADMIN_EMAILS=
KBIBASE_MCP_TOKEN=
ENV
  $PHP artisan key:generate --force >/dev/null
fi
# デモのログインと販売ページの URL は毎回 aixec/.env の値に合わせる
grep -v -E '^(KBIBASE_DEMO_EMAIL|KBIBASE_DEMO_PASSWORD|KBIBASE_STORE_URL)=' .env > .env.tmp
printf 'KBIBASE_DEMO_EMAIL=%s\nKBIBASE_DEMO_PASSWORD=%s\nKBIBASE_STORE_URL="%s"\n' '${KBIBASE_DEMO_EMAIL:-demo@example.com}' '${KBIBASE_DEMO_PASSWORD}' '${KBIBASE_STORE_URL:-https://kappstore.exbridge.jp/app.php?id=c96057eb101e86e2#ref=kbibase-demo}' >> .env.tmp
mv .env.tmp .env; chmod 600 .env
touch database/database.sqlite
$PHP artisan migrate --force >/dev/null
$PHP artisan kbibase:demo-seed --fresh
$PHP artisan optimize >/dev/null
REMOTE
code=$(curl -s -o /dev/null -w '%{http_code}' https://proto.exbridge.jp/kbibase/)
echo "published: https://proto.exbridge.jp/kbibase/ (HTTP $code)"
