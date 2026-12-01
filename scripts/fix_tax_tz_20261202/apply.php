<?php
// kbibase（本番）の税込・税抜と日付の区切りをそろえる（2026-12-02）。標準入力 after.json（build.py が作る）。
// 集計は題名・説明・SQL だけを直す（確認の状態・ダッシュボードに出すかは変えない）。直す前の写しは before.json。
require getenv('HOME').'/kbibase_app/vendor/autoload.php';
$app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\DataSource; use App\Models\Metric; use App\Models\Question;
$in = json_decode(stream_get_contents(STDIN), true);
$n = ['q' => 0, 's' => 0, 'm' => 0, 'r' => 0];
Illuminate\Support\Facades\DB::transaction(function () use ($in, &$n) {
    foreach ($in['q'] as $q) {
        $m = Question::findOrFail($q['id']);
        $m->fill(['title' => $q['title'], 'description' => $q['description'], 'sql' => $q['sql']] + (isset($q['default_period']) ? ['default_period' => $q['default_period']] : []))->save(); $n['q']++;
    }
    foreach ($in['s'] as $id => $note) { DataSource::findOrFail((int)$id)->fill(['note' => $note])->save(); $n['s']++; }
    foreach ($in['m'] as [$src, $name, $unit, $def, $col, $sql]) {
        Metric::updateOrCreate(['data_source_id' => $src, 'name' => $name],
            ['unit' => $unit, 'definition' => $def, 'date_column' => $col, 'sql' => $sql, 'updated_by' => '小嶋（AIが下書き・12/2 税込にそろえる）']); $n['m']++;
    }
    foreach ($in['rename'] as $id => $name) { Metric::findOrFail((int)$id)->fill(['name' => $name])->save(); $n['r']++; }
});
echo json_encode($n, JSON_UNESCAPED_UNICODE), PHP_EOL;
// 「全部確認済に」の指示（12/2）のあとに直した集計は、SQL を入れたあと確認済みに戻す（verify: true のときだけ）
if (!empty($in['verify'])) {
    foreach ($in['q'] as $q) { Question::findOrFail($q['id'])->fill(['status' => 'verified', 'verified_by' => $in['verify'], 'verified_at' => now()])->save(); }
    echo "確認済みに戻した ", count($in['q']), PHP_EOL;
}
