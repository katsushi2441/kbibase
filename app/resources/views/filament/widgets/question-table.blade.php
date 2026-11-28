<x-filament-widgets::widget>
    <x-filament::section :heading="$q?->title" :description="$q ? '確認済み・'.optional($q->last_run_at)->format('m-d H:i').' 時点' : null">
        {!! $html !!}
    </x-filament::section>
</x-filament-widgets::widget>
