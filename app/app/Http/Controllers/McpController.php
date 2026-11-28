<?php

namespace App\Http\Controllers;

use App\Mcp\Server;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * MCP の HTTP の入口（JSON-RPC・合言葉で守る）。2026-11-28
 * heteml の WAF は SQL を含む本文を止めるため、SQL を送る道具（run_query・save_question）は HTTP からは使えない。
 * 当社の Claude Code は SSH の入口（php artisan kbibase:mcp-call）を使う。処理は App\Mcp\Server で共通。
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
        $client = (string) ($request->header('X-Kbibase-Client') ?: 'AI');
        $out = [];
        foreach ($batch ? $payload : [$payload] as $msg) {
            $r = Server::handle((array) $msg, $client, $request->ip());
            if ($r !== null) {
                $out[] = $r;
            }
        }
        if (! $out) {
            return response()->json(null, 202);
        }
        return response()->json($batch ? $out : $out[0], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
