<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\QuestionChart;
use App\Filament\Widgets\QuestionStat;
use App\Filament\Widgets\QuestionTable;
use App\Models\Question;
use App\Support\Period;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * ダッシュボード（2026-11-28）。確認済み（verified）で「ダッシュボードに出す」印の付いた集計を、
 * 見せ方（数字1つ・棒・折れ線・表）に合わせた部品で並べる。確認待ちのものは出さない。
 */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    /**
     * 画面で選んでいる途中の期間（2026-12-03）。ユーザー「選択して、ボタンを押したら、表示データが変わる仕様がいいよ」。
     * 選んだだけでは集計（$filters）に渡さず、「表示」を押したときに $filters へ写す。
     */
    public ?array $draftFilters = [];

    /** 期間の入れ物を「選んでいる途中」の方にする（選んだ瞬間に集計が走らないように live を外す）。 */
    public function getFiltersForm(): Schema
    {
        if ((! $this->isCachingSchemas) && $this->hasCachedSchema('filtersForm')) {
            return $this->getSchema('filtersForm');
        }

        return $this->filtersForm($this->makeSchema()->statePath('draftFilters'));
    }

    /** 「表示」：選んだ期間を集計に渡す。 */
    public function applyFilters(): void
    {
        $state = $this->getFiltersForm()->getState();
        $this->filters = array_filter($state, fn ($v) => filled($v)) ?: null;
        $this->updatedFilters();
    }

    /**
     * 期間の絞り込み（2026-11-28）。SQL に {{from}}・{{to}} がある集計だけが切り替わる。
     * 選ばないときは、集計ごとの「いつもの期間」で出す。
     */
    public function filtersForm(Schema $schema): Schema
    {
        $uses = Question::where('status', 'verified')->where('on_dashboard', true)->get()->filter->usesPeriod()->count();
        return $schema->components([
            Section::make()->columnSpanFull()->columns(['md' => 4])->schema([
                Select::make('period')->label('期間')->live()->options(Period::PRESETS)->placeholder('集計ごとのいつもの期間')
                    ->helperText($uses ? "期間で切り替わる集計：{$uses}件" : '期間で切り替わる集計はまだありません'),
                DatePicker::make('from')->label('から')->native(false)->displayFormat('Y-m-d')
                    ->visible(fn (Get $get) => $get('period') === 'custom'),
                DatePicker::make('to')->label('まで')->native(false)->displayFormat('Y-m-d')
                    ->visible(fn (Get $get) => $get('period') === 'custom'),
            ])->footer([
                Action::make('applyFilters')->label('表示')->icon('heroicon-m-arrow-path')
                    ->action(fn () => $this->applyFilters()),
            ]),
        ]);
    }

    public function getWidgets(): array
    {
        return Question::where('status', 'verified')->where('on_dashboard', true)
            ->orderBy('dashboard_sort')->orderBy('id')->get()
            ->map(fn (Question $q) => match ($q->chart) {
                'number' => QuestionStat::make(['questionId' => $q->id]),
                'bar', 'line' => QuestionChart::make(['questionId' => $q->id]),
                default => QuestionTable::make(['questionId' => $q->id]),
            })->all();
    }

    /** 出せる集計が無いときの案内。 */
    public function getSubheading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        $n = Question::where('status', 'verified')->where('on_dashboard', true)->count();
        if ($n > 0) {
            return $this->freshness();
        }
        $wait = Question::where('status', 'pending')->count();
        return 'ダッシュボードに出せる集計がまだありません。「保存した集計」で中身を確かめて「確認済みにする」を押し、「ダッシュボードに出す」に印を付けてください。'
            .($wait ? "（確認待ち {$wait} 件）" : '');
    }

    /**
     * 取り込んだ日時（2026-12-03 ユーザー「取り込んだ日時が画面でわかるようにして」）。
     * つなぎ先ごとに、取り込みの記録（updates 表）の最後の時刻を出す。updates の無いつなぎ先は本番を直接読むので「その場の最新」。
     * Bing ショッピングは広告と同じファイルに記録するので、note が bing で始まる行で分ける。
     */
    private function freshness(): ?\Illuminate\Support\HtmlString
    {
        $fmt = fn (?string $t) => $t ? date('n/j H:i', strtotime($t)) : 'まだ';
        $parts = [];
        foreach (\App\Models\DataSource::where('enabled', true)->orderBy('id')->get() as $src) {
            $name = preg_replace('/（.*?）/u', '', (string) $src->name) ?: (string) $src->name;
            if (! in_array('updates', array_map('strtolower', (array) $src->allowed_tables), true)) {
                $parts[] = "{$src->name}：その場の最新";
                continue;
            }
            try {
                $r = (new \App\Services\ReadOnlyQuery($src))->run(
                    "SELECT MAX(CASE WHEN note LIKE 'bing%' THEN NULL ELSE updated_at END) AS main, MAX(CASE WHEN note LIKE 'bing%' THEN updated_at END) AS bing FROM updates", 1, 10);
                $row = $r['rows'][0] ?? [];
                $txt = "{$src->name}：".$fmt($row['main'] ?? null).' に取り込み';
                if (! empty($row['bing'])) {
                    $txt .= '（Bing ショッピングは '.$fmt($row['bing']).'）';
                }
                $parts[] = $txt;
            } catch (\Throwable $e) {
                $parts[] = "{$src->name}：取り込みの日時を読めません";
            }
        }
        if (! $parts) {
            return null;
        }
        // 1行に1つのつなぎ先。広告と来た人は kdeck が毎時取り込む（2026-12-03 から）
        return new \Illuminate\Support\HtmlString('<span style="font-size:13px;line-height:1.7">取り込んだ日時（広告・来た人は毎時に取り込み）<br>'
            .implode('<br>', array_map(fn ($p) => '・'.e($p), $parts)).'</span>');
    }

    public function getColumns(): int|array
    {
        return ['md' => 2, 'xl' => 4];   // 数字のカードは4つ並び、グラフは2つ並び、表は横いっぱい
    }
}
