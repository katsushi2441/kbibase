<?php

// Kurage BI Base の設定（2026-11-28）
return [
    // 管理画面に入れる人のメールアドレス（カンマ区切り）
    'admin_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('KBIBASE_ADMIN_EMAILS', ''))))),

    // MCP の入口の合言葉（Authorization: Bearer で渡す）
    'mcp_token' => (string) env('KBIBASE_MCP_TOKEN', ''),

    // 公開デモ（proto.exbridge.jp/kbibase/）のときだけ true。架空のデータ・メールは送らない・つなぎ先は直せない・毎時元に戻す
    'demo' => (bool) env('KBIBASE_DEMO', false),
    'demo_email' => (string) env('KBIBASE_DEMO_EMAIL', 'demo@example.com'),
    'demo_password' => (string) env('KBIBASE_DEMO_PASSWORD', ''),
    'store_url' => (string) env('KBIBASE_STORE_URL', 'https://kappstore.exbridge.jp/'),
];
