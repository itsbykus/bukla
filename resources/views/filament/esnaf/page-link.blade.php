{{-- Page link with copy + QR, used by "Bugün" and the setup wizard's last step. Needs $tenant, $link, $qr. --}}
    <x-filament::section>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
            <div class="w-32 shrink-0 self-center rounded-lg bg-white p-2">{!! $qr !!}</div>
            <div class="flex min-w-0 flex-col gap-2" x-data="{ copied: false }">
                <span class="text-sm text-gray-500">{{ __('panel.today.your_page') }}</span>
                <a href="{{ $link }}" target="_blank" rel="noopener" class="break-all font-semibold">{{ $link }}</a>
                <div class="flex flex-wrap gap-2">
                    <x-filament::button size="sm" x-on:click="navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($link) }}); copied = true; setTimeout(() => copied = false, 2000)">
                        <span x-show="! copied">{{ __('panel.today.copy') }}</span>
                        <span x-show="copied" x-cloak>{{ __('panel.today.copied') }}</span>
                    </x-filament::button>
                    <x-filament::button size="sm" color="gray" tag="a" :href="'data:image/svg+xml;base64,'.base64_encode($qr)" download="{{ $tenant->slug }}-qr.svg">
                        {{ __('panel.today.download_qr') }}
                    </x-filament::button>
                </div>
            </div>
        </div>
    </x-filament::section>
