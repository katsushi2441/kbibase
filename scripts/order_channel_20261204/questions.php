<?php
// questions.py が置く ~/questions.json で、kbibase（本番）の集計を直す・足す。直す前の写しを ~/kbibase_q_before_20261204.json に残す
require getenv('HOME').'/kbibase_app/vendor/autoload.php';
$app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\DataSource; use App\Models\Question;
$f = getenv('HOME').'/questions.json'; $in = json_decode(file_get_contents($f), true); @unlink($f);
$bk = getenv('HOME').'/kbibase_q_before_20261204.json';
if (!is_file($bk)) { file_put_contents($bk, json_encode(['q' => Question::whereIn('id', array_column($in['update'], 'id'))->get(['id','description','sql'])->toArray(), 'note' => DataSource::find($in['note_source'])->note], JSON_UNESCAPED_UNICODE)); }
Illuminate\Support\Facades\DB::transaction(function () use ($in) {
    foreach ($in['update'] as $q) { Question::findOrFail($q['id'])->fill(['description' => $q['description'], 'sql' => $q['sql']])->save(); echo "直した Q{$q['id']}\n"; }
    $sort = (int)Question::max('dashboard_sort');
    foreach ($in['create'] as $q) {
        $m = Question::firstOrNew(['data_source_id' => $in['note_source'], 'title' => $q['title']]);
        $new = !$m->exists;
        $m->fill(['description' => $q['description'], 'sql' => $q['sql'], 'chart' => $q['chart'], 'metric_ids' => $q['metric_ids'],
            'default_period' => 'this_month', 'created_by' => 'AI（Claude Code（SSH））', 'status' => 'verified',
            'verified_by' => $in['verify'], 'verified_at' => now(), 'on_dashboard' => true] + ($new ? ['dashboard_sort' => ++$sort] : []))->save();
        echo ($new ? '足した' : '直した'), " Q{$m->id} {$q['title']}\n";
    }
    $s = DataSource::findOrFail($in['note_source']);
    if (strpos((string)$s->note, 'orders.channel') === false) { $s->fill(['note' => rtrim((string)$s->note) . "\n" . $in['note']])->save(); echo "データの説明に経路を書いた\n"; }
});
