{{-- "Bugün" (spec §12). Tailwind utilities here are compiled into the panel CSS (Faz 6 Task 1). --}}
<div class="flex flex-col gap-6">
    @include('filament.esnaf.page-link')

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ($figures as $key => $value)
            <x-filament::section compact>
                <div class="flex flex-col gap-1">
                    <span class="text-sm text-gray-500">{{ __("panel.today.figures.{$key}") }}</span>
                    <span class="text-2xl font-semibold">{{ $value }}</span>
                </div>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section :heading="__('panel.today.flow')">
        @forelse ($appointments as $appointment)
            @php($local = $appointment->starts_at->setTimezone($tenant->timezone))
            <a href="{{ App\Filament\Esnaf\Resources\Appointments\AppointmentResource::getUrl('index') }}"
               class="flex items-center gap-3 border-b border-gray-100 py-2 last:border-0 dark:border-white/10">
                <span class="w-12 shrink-0 font-semibold">{{ $local->localFormat('time') }}</span>
                <span class="flex min-w-0 flex-1 flex-col">
                    <span class="truncate">{{ $appointment->booked_name ?: $appointment->customer->name }} · {{ $appointment->offer->name }}</span>
                    <span class="truncate text-sm text-gray-500">{{ $appointment->staffMember->name }} · {{ __('appointments.statuses.'.$appointment->status->value) }}</span>
                </span>
            </a>
        @empty
            <p class="text-sm text-gray-500">{{ __('panel.today.no_appointments') }}</p>
        @endforelse
    </x-filament::section>

    @if ($owner)
        <x-filament::section :heading="__('panel.today.recent_sales')">
            @forelse ($sales as $order)
                <div class="flex items-center justify-between gap-3 border-b border-gray-100 py-2 last:border-0 dark:border-white/10">
                    <span class="min-w-0 truncate">{{ $order->offer->name }} · {{ $order->customer->name }}</span>
                    <span class="shrink-0 font-semibold">{{ $money($order->amount_minor) }}</span>
                </div>
            @empty
                <p class="text-sm text-gray-500">{{ __('panel.today.no_sales') }}</p>
            @endforelse
        </x-filament::section>

        <x-filament::section :heading="__('whatsapp.title')">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span>{{ match ($whatsapp?->status) {
                    'connected' => __('whatsapp.admin.connected').' · '.$whatsapp->display_phone,
                    'disconnected' => __('whatsapp.admin.disconnected'),
                    default => __('whatsapp.status.not_connected'),
                } }}</span>
                <x-filament::link :href="App\Filament\Esnaf\Pages\WhatsAppSettings::getUrl()">{{ __('panel.today.manage') }}</x-filament::link>
            </div>
        </x-filament::section>
    @endif
</div>
