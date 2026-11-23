{{-- The four money figures of "Kazançlar" (App\Panel\Earnings). --}}
<div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    @foreach ($figures as $key => $value)
        <x-filament::section compact>
            <div class="flex flex-col gap-1">
                <span class="text-sm text-gray-500">{{ __("earnings.figures.{$key}") }}</span>
                <span class="text-2xl font-semibold">{{ $value }}</span>
            </div>
        </x-filament::section>
    @endforeach
</div>
