<?php
// ダッシュボードの期間：選んだだけでは $filters が変わらず、「表示」で変わることを本番の部品で確かめる（読むだけ・2026-12-03）
require getenv('HOME').'/kbibase_app/vendor/autoload.php'; $app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['session.driver' => 'array']);
auth()->login(App\Models\User::first());
Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getDefaultPanel());
$t = Livewire\Livewire::test(App\Filament\Pages\Dashboard::class);
echo 'start: ', json_encode($t->get('filters')), "\n";
$t->set('draftFilters.period', 'this_month');
echo 'after select: ', json_encode($t->get('filters')), ' draft=', json_encode($t->get('draftFilters')), "\n";
$t->call('applyFilters');
echo 'after button: ', json_encode($t->get('filters')), "\n";
$t->set('draftFilters.period', null); $t->call('applyFilters');
echo 'cleared: ', json_encode($t->get('filters')), "\n";
echo str_contains($t->html(), '表示') ? "button ok\n" : "button missing\n";
