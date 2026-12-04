<?php
// backfill.py の plan.json（~/kv_tmp_plan.json）で、経路が空の注文にだけ経路を書く。控えを取ってから
chdir('/home/users/1/exbridge/web/exbridge_jp/exdirect'); require 'kv_shop.php'; require 'kv_lib.php';
$plan = json_decode(file_get_contents(getenv('HOME') . '/kv_tmp_plan.json'), true); @unlink(getenv('HOME') . '/kv_tmp_plan.json');
if (!$plan) { exit("計画が空\n"); }
$db = kv_db(); $tag = '.bak-20261204-order-channel-backfill';
if (!is_file(KV_DATA . "/shop.sqlite$tag")) { $db->exec("VACUUM INTO 'kv_data/shop.sqlite$tag'"); }
$up = $db->prepare("UPDATE orders SET channel=?, channel_detail=? WHERE id=? AND (channel IS NULL OR channel='')");
$n = 0; $db->beginTransaction();
foreach ($plan as $p) { $up->execute([$p['channel'], $p['detail'] . ($p['detail'] !== '' ? ' ' : '') . '（アクセスの記録から後で埋めた）', (int)$p['id']]); $n += $up->rowCount(); }
$db->commit();
echo "書いた $n 件 ", $db->query('PRAGMA quick_check')->fetchColumn(), "\n";
