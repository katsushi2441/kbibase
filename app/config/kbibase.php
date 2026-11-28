<?php

// Kurage BI Base の設定（2026-11-28）
return [
    // 管理画面に入れる人のメールアドレス（カンマ区切り）
    'admin_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('KBIBASE_ADMIN_EMAILS', ''))))),

    // MCP の入口の合言葉（Authorization: Bearer で渡す）
    'mcp_token' => (string) env('KBIBASE_MCP_TOKEN', ''),
];
