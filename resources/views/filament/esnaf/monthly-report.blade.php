{{--
    "Aylık rapor" (spec §12). Printing (or "Save as PDF") keeps only #bukla-report: the panel's
    menus, buttons and month picker are hidden by the print stylesheet below.
--}}
<style>
    @media print {
        body * { visibility: hidden; }
        #bukla-report, #bukla-report * { visibility: visible; }
        #bukla-report { position: absolute; inset: 0 auto auto 0; width: 100%; }
        .bukla-no-print { display: none !important; }
    }
</style>
<div class="flex flex-col gap-4">
    <div class="bukla-no-print flex flex-wrap items-center gap-2">
        <select wire:model.live="month" aria-label="{{ __('accounting.report.pick_month') }}"
                class="rounded-lg border border-gray-300 px-2 py-1 text-sm dark:border-white/20 dark:bg-white/5">
            @foreach ($months as $value => $name)
                <option value="{{ $value }}">{{ $name }}</option>
            @endforeach
        </select>
        <x-filament::button size="sm" wire:click="downloadXlsx">{{ __('accounting.report.excel') }}</x-filament::button>
        <x-filament::button size="sm" color="gray" x-on:click="window.print()">{{ __('accounting.report.print') }}</x-filament::button>
    </div>

    <div id="bukla-report" class="flex flex-col gap-4">
        <div>
            <p class="text-lg font-semibold">{{ $tenant->name }}</p>
            <p class="text-sm text-gray-500">{{ __('accounting.report.period', ['month' => $label]) }}</p>
        </div>

        <div class="grid grid-cols-3 gap-3">
            @foreach (['income', 'expense', 'net'] as $key)
                <x-filament::section compact>
                    <div class="flex flex-col gap-1">
                        <span class="text-sm text-gray-500">{{ __("accounting.report.{$key}") }}</span>
                        <span class="text-xl font-semibold">{{ $money($summary[$key]) }}</span>
                    </div>
                </x-filament::section>
            @endforeach
        </div>

        <x-filament::section :heading="__('accounting.report.by_category')">
            @forelse ($summary['byCategory'] as $category => $amount)
                <div class="flex justify-between gap-3 border-b border-gray-100 py-1 last:border-0 dark:border-white/10">
                    <span>{{ __("accounting.categories.{$category}") }}</span>
                    <span class="font-semibold">{{ $money($amount) }}</span>
                </div>
            @empty
                <p class="text-sm text-gray-500">{{ __('accounting.report.empty') }}</p>
            @endforelse
        </x-filament::section>

        <x-filament::section :heading="__('accounting.entries')">
            @foreach ($summary['entries'] as $entry)
                <div class="flex justify-between gap-3 border-b border-gray-100 py-1 text-sm last:border-0 dark:border-white/10">
                    <span>{{ $entry->occurred_on->format('d.m.Y') }} · {{ __("accounting.categories.{$entry->category}") }}@if ($entry->description) · {{ $entry->description }}@endif</span>
                    <span>{{ $entry->type === 'expense' ? '−' : '' }}{{ $money($entry->amount_minor) }}</span>
                </div>
            @endforeach
        </x-filament::section>
    </div>
</div>
