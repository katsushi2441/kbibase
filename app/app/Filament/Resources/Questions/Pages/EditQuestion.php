<?php

namespace App\Filament\Resources\Questions\Pages;

use App\Filament\Resources\Questions\QuestionResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditQuestion extends EditRecord
{
    protected static string $resource = QuestionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    /**
     * 編集画面のフォームの中身から SQL を外す。フォームの中身は操作のたびにサーバーへ送られ、
     * レンタルサーバーの WAF は SQL を含む送信を 403 で止めるため（2026-11-28）。保存しても SQL は変わらない。
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return array_diff_key($data, array_flip(['sql', 'last_result']));
    }
}
