<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Questions\Schemas\QuestionInfolist;
use App\Models\Question;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/** 表の集計。保存した集計の詳細と同じ表を出す（最初の200行）。 */
class QuestionTable extends Widget
{
    use InteractsWithPageFilters;

    public ?int $questionId = null;

    protected static bool $isDiscovered = false;

    protected string $view = 'filament.widgets.question-table';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected function getViewData(): array
    {
        $q = Question::find($this->questionId);
        $r = $q?->resultFor($this->pageFilters);
        return ['q' => $q, 'html' => $q ? QuestionInfolist::resultHtml($q, $r) : '',
            'sub' => $q ? implode('・', array_filter([$r['period']['label'] ?? '確認済み・'.optional($q->last_run_at)->format('m-d H:i').' 時点', $q->importedLabel()])) : null];
    }
}
