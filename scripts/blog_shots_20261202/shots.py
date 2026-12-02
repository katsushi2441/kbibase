#!/usr/bin/env python3
"""ブログ（2026-12-02 ROASとカゴ落ち）に入れる画面の画像を、本番の Kurage BI Base のダッシュボードから集計ごとに撮る。
受注金額・広告からの売上など売上の数字が写る期間では撮らない（キャンペーンは今月＝まだ広告からの注文なし）。上の固定のバーは隠す。
出力 outputs/blog_shots_20261202/<名前>.png
  /usr/bin/python3 scripts/blog_shots_20261202/shots.py"""
import os
from playwright.sync_api import sync_playwright
env = {}
for l in open('/home/kojima/work/aixec/.env', encoding='utf-8'):
    if '=' in l and not l.startswith('#'):
        k, v = l.rstrip('\n').split('=', 1); env[k] = v.strip().strip('"').strip("'")
OUT = '/home/kojima/work/kbibase/outputs/blog_shots_20261202'; os.makedirs(OUT, exist_ok=True)
SHOTS = [('今月', 'campaign', 'キャンペーン別の広告の成果'), ('今月', 'products', 'クリックの多い商品'), ('先月', 'daily', 'exdirect.net の日別の来た人')]
with sync_playwright() as p:
    b = p.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000}, locale='ja-JP', device_scale_factor=1.5); pg = ctx.new_page()
    pg.goto('https://exbridge.jp/kbibase/admin/login'); pg.wait_for_load_state('networkidle')
    pg.fill('input[type=email]', env['KBIBASE_ADMIN_EMAIL']); pg.fill('input[type=password]', env['KBIBASE_ADMIN_PASS'])
    pg.click('button[type=submit]'); pg.wait_for_url('**/admin', timeout=30000); pg.wait_for_load_state('networkidle')
    cur = None
    for period, name, text in SHOTS:
        if period != cur:
            pg.locator('select').first.select_option(label=period); pg.wait_for_timeout(5000); pg.wait_for_load_state('networkidle'); cur = period
            pg.add_style_tag(content='.fi-topbar,.fi-topbar-ctn{display:none!important}')
        h = pg.get_by_text(text, exact=False).first
        h.scroll_into_view_if_needed(); pg.wait_for_timeout(800)
        h.locator('xpath=ancestor::section[1]').first.screenshot(path=f'{OUT}/{name}.png')
        print(name, period, 'ok')
    b.close()
