<?php

namespace App\Filament\Resources\Questions\Pages;

use App\Filament\Resources\Questions\QuestionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListQuestions extends ListRecords
{
    protected static string $resource = QuestionResource::class;

    protected function getHeaderActions(): array
    {
        // 集計は AI が作る（MCP の save_question）。画面から SQL を送ると レンタルサーバーの WAF に止められるため、ここでは作らない
        return [];
    }
}
