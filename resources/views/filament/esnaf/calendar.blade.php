{{--
    "Takvim" (spec §12): one day, a column per staff member, 15-minute rows. Grid positions are
    inline (they are data); everything else uses the panel's compiled utilities and brand tokens.
--}}
@php
    $hhmm = fn (int $minutes) => sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    $rowHeight = '1.75rem';
    $colors = [
        'confirmed' => 'var(--bukla-soft)',
        'pending_payment' => 'var(--safran-soft, var(--surface-sunken))',
        'completed' => 'var(--surface-sunken)',
        'no_show' => 'var(--lokum)',
    ];
@endphp
<div class="flex flex-col gap-4" data-from="{{ $hhmm($from) }}" data-to="{{ $hhmm($to) }}">
    <div class="flex flex-wrap items-center gap-2">
        <x-filament::button size="sm" color="gray" wire:click="previousDay">‹ {{ __('panel.calendar.previous') }}</x-filament::button>
        <x-filament::button size="sm" color="gray" wire:click="today">{{ __('panel.calendar.today') }}</x-filament::button>
        <x-filament::button size="sm" color="gray" wire:click="nextDay">{{ __('panel.calendar.next') }} ›</x-filament::button>
        <input type="date" wire:model.live="date" aria-label="{{ __('panel.calendar.pick_day') }}"
               class="rounded-lg border border-gray-300 px-2 py-1 text-sm dark:border-white/20 dark:bg-white/5">
        <span class="font-semibold">{{ $day->locale(app()->getLocale())->localFormat('day') }}</span>
    </div>

    @if ($staff->isEmpty())
        <p class="text-sm text-gray-500">{{ __('panel.calendar.no_staff') }}</p>
    @else
        <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10">
            <div class="grid" style="grid-template-columns: 3.5rem repeat({{ $staff->count() }}, minmax(9rem, 1fr))">
                {{-- Header row --}}
                <div class="sticky left-0 z-10 border-b border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900"></div>
                @foreach ($staff as $member)
                    <div class="border-b border-l border-gray-200 px-2 py-2 text-sm font-semibold dark:border-white/10">{{ $member->name }}</div>
                @endforeach

                {{-- Hour labels --}}
                <div class="sticky left-0 z-10 grid bg-white dark:bg-gray-900" style="grid-template-rows: repeat({{ $rowCount }}, {{ $rowHeight }})">
                    @for ($row = 0; $row < $rowCount; $row++)
                        @php($minutes = $from + $row * \App\Filament\Esnaf\Pages\Calendar::SLOT_MINUTES)
                        <div class="pr-1 text-right text-xs text-gray-500">{{ $minutes % 60 === 0 ? str_replace(':', __('formats.time_separator'), $hhmm($minutes)) : '' }}</div>
                    @endfor
                </div>

                {{-- One column per staff member --}}
                @foreach ($staff as $member)
                    <div class="relative grid border-l border-gray-200 dark:border-white/10" style="grid-template-rows: repeat({{ $rowCount }}, {{ $rowHeight }})">
                        @foreach ($offs[$member->id] ?? [] as $off)
                            <div class="m-0.5 rounded-md p-1 text-xs text-gray-600"
                                 style="grid-row: {{ $off['row'] }} / span {{ $off['rows'] }}; grid-column: 1; background: var(--surface-sunken)">
                                {{ $off['reason'] ?: __('panel.calendar.time_off') }}
                            </div>
                        @endforeach
                        @foreach ($blocks[$member->id] ?? [] as $block)
                            @php($appointment = $block['appointment'])
                            <a href="{{ App\Filament\Esnaf\Resources\Appointments\AppointmentResource::getUrl('index') }}"
                               data-start="{{ $block['start'] }}" data-rows="{{ $block['rows'] }}"
                               class="m-0.5 flex flex-col overflow-hidden rounded-md p-1 text-xs"
                               style="grid-row: {{ $block['row'] }} / span {{ $block['rows'] }}; grid-column: 1; background: {{ $colors[$appointment->status->value] ?? 'var(--bukla-soft)' }}">
                                <span class="font-semibold">{{ str_replace(':', __('formats.time_separator'), $block['start']) }} {{ $appointment->booked_name ?: $appointment->customer->name }}</span>
                                <span class="truncate">{{ $appointment->offer->name }}</span>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
