<?php
// 読むだけ: 経路が空の注文（受注番号・日時・支払い）
chdir('/home/users/1/exbridge/web/exbridge_jp/exdirect'); require 'kv_shop.php'; require 'kv_lib.php';
echo json_encode(kv_db()->query("SELECT id, code, created_at, payment FROM orders WHERE (channel IS NULL OR channel='') AND created_at >= '2026-11-01' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);
