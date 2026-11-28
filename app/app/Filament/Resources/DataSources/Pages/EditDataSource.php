<?php

namespace App\Filament\Resources\DataSources\Pages;

use App\Filament\Resources\DataSources\DataSourceResource;
use App\Services\ReadOnlyQuery;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\HtmlString;

class EditDataSource extends EditRecord
{
    protected static string $resource = DataSourceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // 見てよい表と、見える列（見せない列を外したあと）を確かめる
            Action::make('schema')->label('見える表と列を確かめる')->icon('heroicon-o-table-cells')
                ->modalHeading('集計に使える表と列')->modalSubmitAction(false)->modalCancelActionLabel('閉じる')
                ->modalContent(function () {
                    try {
                        $rows = (new ReadOnlyQuery($this->record))->schema();
                    } catch (\Throwable $e) {
                        return new HtmlString('<p style="color:#b91c1c">'.e($e->getMessage()).'</p>');
                    }
                    $h = '';
                    foreach ($rows as $t) {
                        $h .= '<p style="margin:10px 0 4px;font-weight:700">'.e($t['table']).'</p><p style="font-size:13px;line-height:1.8">'
                            .e(implode('、', array_column($t['columns'], 'name'))).'</p>';
                    }
                    return new HtmlString($h ?: '<p>見てよい表がありません。</p>');
                }),
            DeleteAction::make(),
        ];
    }
}
