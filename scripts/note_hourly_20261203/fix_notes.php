<?php
// つなぎ先の説明文を「毎時の取り込み」に合わせる（2026-12-03 ユーザー「説明文も直して」）。heteml の ~/kbibase_app で php8.3 で動かす。
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = config('database.connections.sqlite.database');
copy($db, $db.'.bak-20261203-note-hourly') or die("backup failed\n");
$rep = [
    2 => [
        ['から毎朝取り込む数字。', 'から毎時取り込む数字（今日の分は途中までの数字で、取り込むたびに入れ直す）。'],
        ['直近14日は毎朝取り直す（注文の計上が後から変わるため）。', '直近14日は取り込むたびに取り直す（注文の計上が後から変わるため）。'],
    ],
    3 => [
        ['直近14日は毎回入れ直す。', '毎時取り込み、直近14日はそのたびに入れ直す。'],
    ],
];
foreach ($rep as $id => $pairs) {
    $s = App\Models\DataSource::find($id);
    $n = $s->note;
    foreach ($pairs as [$a, $b]) {
        if (substr_count($n, $a) !== 1) { echo "id $id: 見つからない: $a\n"; continue; }
        $n = str_replace($a, $b, $n);
    }
    $s->note = $n; $s->save();
    echo "id $id: ", (str_contains($n, '毎朝') ? '毎朝が残っている' : 'OK'), "\n";
}
