<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Questions\Schemas\QuestionInfolist;
use App\Models\Question;
use Filament\Widgets\Widget;

/** 表の集計。保存した集計の詳細と同じ表を出す（最初の200行）。 */
class QuestionTable extends Widget
{
    public ?int $questionId = null;

    protected static bool $isDiscovered = false;

    protected string $view = 'filament.widgets.question-table';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $q = Question::find($this->questionId);
        if ($q) {
            $q->freshResult();
        }
        return ['q' => $q, 'html' => $q ? QuestionInfolist::resultHtml($q) : ''];
    }
}
