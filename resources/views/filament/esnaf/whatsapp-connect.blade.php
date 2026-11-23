{{--
    Embedded Signup v4 (spec §9). Meta's SDK is loaded only on this page. featureType
    whatsapp_business_app_onboarding lets a WhatsApp Business app number keep its app (coexistence).
    The popup posts a WA_EMBEDDED_SIGNUP message with the WABA and number ids; FB.login returns
    the code. Both go to complete(), which checks on the server that the token owns those ids.
--}}
<div class="flex flex-col gap-4">
    @unless ($connected)
        @if ($fake)
            <div>
                <x-filament::button wire:click="complete('fake-code', '100100', '', true)">{{ __('whatsapp.actions.connect_fake') }}</x-filament::button>
            </div>
        @else
            <div x-data="{
                    waba: null, phone: '', coexistence: false,
                    init() {
                        window.addEventListener('message', (event) => {
                            if (! ['https://www.facebook.com', 'https://web.facebook.com'].includes(event.origin)) return;
                            try {
                                const data = JSON.parse(event.data);
                                if (data.type !== 'WA_EMBEDDED_SIGNUP') return;
                                if (data.event === 'FINISH' || data.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING') {
                                    this.waba = data.data.waba_id;
                                    this.phone = data.data.phone_number_id ?? '';
                                    this.coexistence = data.event !== 'FINISH';
                                }
                            } catch (e) {}
                        });
                        if (window.FB) return;
                        window.fbAsyncInit = () => FB.init({ appId: @js($appId), autoLogAppEvents: true, xfbml: false, version: @js($graphVersion) });
                        const script = document.createElement('script');
                        script.src = 'https://connect.facebook.net/en_US/sdk.js';
                        script.async = true;
                        script.crossOrigin = 'anonymous';
                        document.body.appendChild(script);
                    },
                    launch() {
                        FB.login((response) => {
                            const code = response.authResponse?.code;
                            if (! code) return;
                            let tries = 0;
                            const send = () => this.waba ? $wire.complete(code, this.waba, this.phone, this.coexistence)
                                : (++tries < 50 ? setTimeout(send, 200) : null);
                            send();
                        }, {
                            config_id: @js($configId), response_type: 'code', override_default_response_type: true,
                            extras: { setup: {}, featureType: 'whatsapp_business_app_onboarding', sessionInfoVersion: '3' },
                        });
                    },
                }">
                <x-filament::button x-on:click="launch()">{{ __('whatsapp.actions.connect') }}</x-filament::button>
                <p class="mt-2 text-sm text-gray-500">{{ __('whatsapp.help.connect') }}</p>
            </div>
        @endif
    @endunless

    <x-filament::section :heading="__('whatsapp.sections.templates')">
        <ul class="flex flex-col gap-3">
            @foreach ($templates as $template)
                <li class="flex flex-col gap-1">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-medium">{{ $template['name'] }}</span>
                        <span class="text-sm text-gray-500">{{ $template['status'] }}</span>
                    </div>
                    <p class="whitespace-pre-line text-sm text-gray-600">{{ $template['text'] }}</p>
                </li>
            @endforeach
        </ul>
    </x-filament::section>
</div>
