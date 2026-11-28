<?php
/**
 * Kurage BI Base — MCP（stdio）。heteml に SSH で入って Kurage BI Base を呼ぶ（2026-11-28）
 *
 * なぜ SSH か:
 *   heteml の WAF は、HTTP の本文に SQL があると攻撃と見なして 403 で止める。BI は SQL を送るのが仕事なので、
 *   HTTP の入口（/kbibase/mcp）では集計できない。当社が heteml を管理するのと同じ SSH で、
 *   サーバーの上のコマンド（php artisan kbibase:mcp-call）を直接呼ぶ。
 *
 * 登録（Claude Code）:
 *   claude mcp add kbibase -s user -- php /home/kojima/work/kbibase/mcp/kbibase_mcp_ssh.php
 *
 * SSH の接続先とパスワードは aixec/.env（HETEML_SSH_HOST・PORT・USER・PASS）から読む。Claude Code の設定には書かない。
 * 1回目の呼び出しで SSH の接続を作り、10分間は使い回す（ControlMaster）。2回目からは速い。
 *
 * プロトコル: MCP stdio（JSON-RPC 2.0・1行1メッセージ）。
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$envFile = getenv('KBIBASE_ENV_FILE') ?: '/home/kojima/work/aixec/.env';
$env = [];
foreach (@file($envFile, FILE_IGNORE_NEW_LINES) ?: [] as $l) {
    if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $l, $m)) { $env[$m[1]] = trim($m[2], " \t\"'"); }
}
$host = $env['HETEML_SSH_HOST'] ?? ''; $port = $env['HETEML_SSH_PORT'] ?? '22';
$user = $env['HETEML_SSH_USER'] ?? ''; $pass = $env['HETEML_SSH_PASS'] ?? '';
$app = getenv('KBIBASE_APP_DIR') ?: '~/kbibase_app';
$php = getenv('KBIBASE_PHP') ?: '/home/users/1/exbridge/bin/php';
$client = getenv('KBIBASE_MCP_CLIENT') ?: 'Claude Code（SSH）';
$ctl = sys_get_temp_dir() . '/kbibase-ssh-%r@%h-%p';

function out(array $m): void { fwrite(STDOUT, json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"); fflush(STDOUT); }

/** heteml で kbibase:mcp-call を動かし、1行送って1行受け取る。 */
function call_remote(string $line): array
{
    global $host, $port, $user, $pass, $app, $php, $client, $ctl;
    $remote = 'cd ' . $app . ' && ' . $php . ' artisan kbibase:mcp-call --client=' . escapeshellarg($client);
    $cmd = ['sshpass', '-e', 'ssh', '-o', 'StrictHostKeyChecking=no', '-o', 'ControlMaster=auto', '-o', 'ControlPath=' . $ctl,
            '-o', 'ControlPersist=600', '-o', 'ConnectTimeout=20', '-p', $port, $user . '@' . $host, $remote];
    $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['SSHPASS' => $pass, 'PATH' => getenv('PATH') ?: '/usr/bin:/bin']);
    if (!is_resource($p)) { return [null, 'SSH を始められませんでした']; }
    fwrite($pipes[0], $line . "\n"); fclose($pipes[0]);
    $o = stream_get_contents($pipes[1]); $e = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $rc = proc_close($p);
    // 返事は読み直さずにそのまま渡す（読み直すと空の {} が [] に変わり、道具の形が壊れる）
    foreach (array_reverse(explode("\n", trim((string) $o))) as $l) {
        if (is_array(json_decode($l, true))) { return [trim($l), null]; }
    }
    return [null, 'Kurage BI Base から返事がありませんでした（終了コード ' . $rc . '）' . ($e ? ' ' . mb_substr(trim($e), 0, 200) : '')];
}

if ($host === '' || $user === '' || $pass === '') {
    fwrite(STDERR, "aixec/.env に HETEML_SSH_HOST・USER・PASS がありません\n");
}
while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') { continue; }
    $msg = json_decode($line, true);
    if (!is_array($msg)) { out(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'JSON として読めません']]); continue; }
    $id = $msg['id'] ?? null;
    $method = (string) ($msg['method'] ?? '');
    if ($id === null && str_starts_with($method, 'notifications/')) { continue; }   // 通知には返事をしない
    [$raw, $err] = call_remote($line);
    if ($raw !== null) { fwrite(STDOUT, $raw . "\n"); fflush(STDOUT); continue; }
    out(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32000, 'message' => $err]]);
}
