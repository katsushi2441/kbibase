<?php

namespace App\Filament\Resources\Questions\Pages;

use App\Filament\Resources\Questions\QuestionResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewQuestion extends ViewRecord
{
    protected static string $resource = QuestionResource::class;

    public function getTitle(): string
    {
        return $this->record->title;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('run')->label('実行する')->icon('heroicon-o-play')->action(function () {
                try {
                    $r = $this->record->runAndStore();
                    Notification::make()->title($r['row_count'].'行・'.$r['elapsed_ms'].'ミリ秒')->success()->send();
                } catch (\Throwable $e) {
                    Notification::make()->title('実行できませんでした')->body($e->getMessage())->danger()->send();
                }
                $this->refreshFormData(['last_result', 'last_run_at']);
            }),
            Action::make('verify')->label('確認済みにする')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn () => $this->record->status !== 'verified')
                ->requiresConfirmation()->modalDescription('使った定義・SQL・結果を確かめましたか？ 確認済みにすると、ダッシュボードに出せるようになります。')
                ->action(function () {
                    $this->record->forceFill(['status' => 'verified', 'verified_by' => auth()->user()?->name, 'verified_at' => now()])->saveQuietly();
                    Notification::make()->title('確認済みにしました')->success()->send();
                }),
            EditAction::make(),
        ];
    }
}
