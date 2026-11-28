<?php

namespace App\Filament\Resources\Questions\Pages;

use App\Filament\Resources\Questions\QuestionResource;
use Filament\Actions\Action;
use App\Services\ReportMailer;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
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
            Action::make('testMail')->label('試しに送る')->icon('heroicon-o-envelope')->color('gray')
                ->visible(fn () => ! config('kbibase.demo'))
                ->modalDescription('いまの結果を、この送り先だけに送ります。定期のメールの「送った印」は付きません。')
                ->schema([TextInput::make('to')->label('送り先')->email()->required()->default(fn () => auth()->user()?->email)])
                ->action(function (array $data) {
                    $log = app(ReportMailer::class)->send($this->record, 'manual', [$data['to']]);
                    $log->ok
                        ? Notification::make()->title($data['to'].' に送りました')->success()->send()
                        : Notification::make()->title('送れませんでした')->body($log->message)->danger()->send();
                }),
            EditAction::make(),
        ];
    }
}
