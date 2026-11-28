<?php

namespace App\Http\Controllers;

use App\Mcp\Tools;
use App\Models\McpLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * MCP の入口（HTTP で JSON-RPC を受ける・2026-11-28）。Claude Code などから
 *   claude mcp add --transport http kbibase https://exbridge.jp/kbibase/mcp --header "Authorization: Bearer <KBIBASE_MCP_TOKEN>"
 * でつなぐ。合言葉は .env の KBIBASE_MCP_TOKEN（config/kbibase.php の mcp_token）。
 * 呼ばれた道具はすべて McpLog（AI の操作記録）に残す。
 */
class McpController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $token = (string) config('kbibase.mcp_token');
        $given = (string) ($request->bearerToken() ?: $request->header('X-Kbibase-Token'));
        if ($token === '' || ! hash_equals($token, $given)) {
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32001, 'message' => '合言葉が違います']], 401);
        }
        $payload = $request->json()->all();
        $batch = array_is_list($payload) && $payload !== [];
        $out = [];
        foreach ($batch ? $payload : [$payload] as $msg) {
            $r = $this->handle((array) $msg, $request);
            if ($r !== null) {
                $out[] = $r;
            }
        }
        if (! $out) {
            return response()->json(null, 202);
        }
        return response()->json($batch ? $out : $out[0], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function handle(array $m, Request $request): ?array
    {
        $id = $m['id'] ?? null;
        $method = (string) ($m['method'] ?? '');
        $params = (array) ($m['params'] ?? []);
        if ($id === null && str_starts_with($method, 'notifications/')) {
            return null;
        }
        $client = (string) ($request->header('X-Kbibase-Client') ?: 'AI');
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
                    McpLog::create(['tool' => $name, 'arguments' => $args, 'ok' => true, 'message' => $summary, 'client' => $client, 'ip' => $request->ip()]);
                    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['content' => [['type' => 'text', 'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]]]];
                } catch (\Throwable $e) {
                    McpLog::create(['tool' => $name, 'arguments' => $args, 'ok' => false, 'message' => $e->getMessage(), 'client' => $client, 'ip' => $request->ip()]);
                    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['isError' => true, 'content' => [['type' => 'text', 'text' => $e->getMessage()]]]];
                }
        }
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => 'その操作はありません: '.$method]];
    }
}
