#!/usr/bin/env python3
"""本番の Kurage BI Base のダッシュボードで「期間」を選んだだけでは変わらず、「表示」を押すと変わるかを確かめる（2026-12-03）。
  /usr/bin/python3 scripts/check_apply_button.py → outputs/period_check/*.png と、切り替え前後の小見出し"""
import os, re
from playwright.sync_api import sync_playwright
env = {}
for l in open('/home/kojima/work/aixec/.env', encoding='utf-8'):
    if '=' in l and not l.startswith('#'):
        k, v = l.rstrip('\n').split('=', 1); env[k] = v.strip().strip('"').strip("'")
OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'outputs', 'apply_button_check'); os.makedirs(OUT, exist_ok=True)
BASE = 'https://exbridge.jp/kbibase'
def subs(pg):
    t = pg.inner_text('main')
    return sorted(set(re.findall(r'(今月|先月|直近\d+日|今週|先週|今日|昨日|今年|去年|全期間)（[^）]*）', t)))
with sync_playwright() as p:
    b = p.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 900}, locale='ja-JP'); pg = ctx.new_page(); errs = []
    pg.on('pageerror', lambda e: errs.append(str(e)[:200])); pg.on('console', lambda m: errs.append('console:' + m.text[:200]) if m.type == 'error' else None)
    pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
    pg.fill('input[type=email]', env['KBIBASE_ADMIN_EMAIL']); pg.fill('input[type=password]', env['KBIBASE_ADMIN_PASS'])
    pg.click('button[type=submit]'); pg.wait_for_url('**/admin', timeout=30000); pg.wait_for_load_state('networkidle')
    print('前', subs(pg)); pg.screenshot(path=OUT + '/before.png')
    sel = pg.locator('select').first
    print('select の数', pg.locator('select').count(), '選択肢', sel.locator('option').all_inner_texts()[:15] if pg.locator('select').count() else '-')
    if pg.locator('select').count():
        sel.select_option(label='先月'); pg.wait_for_timeout(4000); pg.wait_for_load_state('networkidle')
    print('選んだだけ', subs(pg), pg.url); pg.screenshot(path=OUT + '/selected.png')
    pg.get_by_role('button', name='表示').click(); pg.wait_for_timeout(5000); pg.wait_for_load_state('networkidle')
    print('表示を押した後', subs(pg)); pg.screenshot(path=OUT + '/applied.png', full_page=True)
    print('exdirect の内訳あり', 'exdirect.net にどこから来たか' in pg.inner_text('main'))
    print('URL', pg.url); print('エラー', errs)
    b.close()
