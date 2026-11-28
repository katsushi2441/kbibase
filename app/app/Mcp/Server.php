<?php

namespace App\Mcp;

use App\Models\McpLog;

/**
 * MCP の処理（JSON-RPC 1通ぶん）。2026-11-28
 * 入口は2つあり、どちらもここを通る:
 *  - HTTP: POST /mcp（McpController。合言葉で守る）
 *  - SSH : php artisan kbibase:mcp-call（手元の mcp/kbibase_mcp_ssh.php が SSH で呼ぶ。heteml の WAF は
 *          SQL を含む HTTP の本文を止めるので、SQL を扱う当社の Claude Code はこちらを使う）
 */
class Server
{
    public static function handle(array $m, string $client = 'AI', ?string $ip = null): ?array
    {
        $id = $m['id'] ?? null;
        $method = (string) ($m['method'] ?? '');
        $params = (array) ($m['params'] ?? []);
        if ($id === null && str_starts_with($method, 'notifications/')) {
            return null;
        }
        switch ($method) {
            case 'initialize':
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => [
                    'protocolVersion' => (string) ($params['protocolVersion'] ?? '2025-06-18'),
                    'capabilities' => ['tools' => (object) []],
                    'serverInfo' => ['name' => 'Kurage BI Base', 'version' => '0.1'],
                    'instructions' => '業務のデータを読むだけで集計する BI です。集計の前に list_metrics で数え方を読み、describe_source で使える表と列を確かめてください。結果には実行した SQL を添えて答えてください。保存した集計は確認待ちで入り、人が確認済みにするまでダッシュボードに出ません。',
                ]];
            case 'ping':
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => (object) []];
            case 'tools/list':
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => Tools::definitions()]];
            case 'tools/call':
                $name = (string) ($params['name'] ?? '');
                $args = (array) ($params['arguments'] ?? []);
                try {
                    [$result, $summary] = Tools::call($name, $args, $client);
                    McpLog::create(['tool' => $name, 'arguments' => $args, 'ok' => true, 'message' => $summary, 'client' => $client, 'ip' => $ip]);
                    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['content' => [['type' => 'text', 'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]]]];
                } catch (\Throwable $e) {
                    McpLog::create(['tool' => $name, 'arguments' => $args, 'ok' => false, 'message' => $e->getMessage(), 'client' => $client, 'ip' => $ip]);
                    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['isError' => true, 'content' => [['type' => 'text', 'text' => $e->getMessage()]]]];
                }
        }
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => 'その操作はありません: '.$method]];
    }
}
