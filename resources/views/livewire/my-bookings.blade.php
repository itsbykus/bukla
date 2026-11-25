<div class="flex flex-col gap-4">
    @if ($error)
        <p class="body m-0 rounded-sm bg-lokum p-3" role="alert">{{ $error }}</p>
    @endif
    @if ($notice)
        <p class="body m-0 rounded-sm bg-bukla-soft p-3" role="status">{{ $notice }}</p>
    @endif

    @if ($step === 'phone')
        <p class="body m-0">{{ __('my_bookings.intro') }}</p>
        <label class="flex flex-col gap-1">
            <span class="label">{{ __('booking.phone') }}</span>
            @if ($linkedPhone)
                {{-- From a signed link: shown masked, never read out in full. --}}
                <span class="body">{{ $this->maskedPhone() }}</span>
            @else
                <input type="tel" wire:model="phone" autocomplete="tel" inputmode="tel" placeholder="0532 123 45 67"
                       wire:keydown.enter="requestCode" class="body h-11 rounded-sm border border-line-strong bg-surface-raised px-3">
            @endif
            @error('phone') <span class="small text-danger">{{ $message }}</span> @enderror
        </label>
        <x-bukla.button block wire:click="requestCode" wire:loading.attr="disabled">{{ __('my_bookings.send_code') }}</x-bukla.button>
        @if ($linkedPhone)
            <x-bukla.button variant="ghost" block wire:click="changePhone">{{ __('otp.change_phone') }}</x-bukla.button>
        @endif
    @endif

    @if ($step === 'verify')
        @include('livewire.partials.verify-phone', ['verifyAction' => 'verify'])
    @endif

    @if ($step === 'list')
        <div class="flex items-center justify-between gap-2">
            <p class="small m-0 text-ink-muted">{{ $this->maskedPhone() }}</p>
            <button type="button" class="bk-btn bk-btn-ghost bk-btn-sm" wire:click="changePhone">{{ __('otp.change_phone') }}</button>
        </div>

        @if ($upcoming->isEmpty() && $packages->isEmpty() && $memberships->isEmpty() && $files->isEmpty() && $past->isEmpty())
            <p class="body m-0 text-ink-muted">{{ __('my_bookings.empty') }}</p>
        @endif

        @if ($upcoming->isNotEmpty())
            <section class="flex flex-col gap-3">
                <h2 class="heading m-0">{{ __('my_bookings.upcoming') }}</h2>
                @foreach ($upcoming as $appointment)
                    @php($local = $appointment->starts_at->setTimezone($tz)->locale(app()->getLocale()))
                    @php($deadline = $appointment->cancellationDeadline()->setTimezone($tz)->locale(app()->getLocale()))
                    <article class="flex flex-col gap-2 rounded-lg border border-line bg-surface-raised p-4" wire:key="a-{{ $appointment->id }}">
                        <p class="body m-0 font-semibold">{{ $appointment->offer->name }}</p>
                        <p class="body m-0">{{ $local->localFormat('day') }}, {{ $local->localFormat('time') }} · {{ $appointment->staffMember->name }}</p>
                        @if ($appointment->meetingUrl())
                            <a href="{{ $appointment->meetingUrl() }}" target="_blank" rel="noopener" class="body break-all">{{ __('my_bookings.join_meeting') }}</a>
                        @endif
                        <p class="small m-0 text-ink-muted">
                            @if (now()->lte($appointment->cancellationDeadline()))
                                {{ __('my_bookings.free_until', ['when' => $deadline->translatedFormat('j F').' '.$deadline->localFormat('time')]) }}
                            @else
                                {{ __('my_bookings.past_deadline') }}
                            @endif
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <x-bukla.button size="sm" variant="secondary" wire:click="cancel({{ $appointment->id }})"
                                            wire:confirm="{{ $this->cancelPreview($appointment) }}">{{ __('my_bookings.cancel') }}</x-bukla.button>
                            @if ($this->canReschedule($appointment))
                                <x-bukla.button size="sm" variant="ghost" wire:click="startReschedule({{ $appointment->id }})">{{ __('my_bookings.reschedule') }}</x-bukla.button>
                            @endif
                        </div>

                        @if ($rescheduling?->id === $appointment->id)
                            <div class="flex flex-col gap-2">
                                <div class="flex gap-2 overflow-x-auto pb-1" role="radiogroup" aria-label="{{ __('booking.day') }}">
                                    @foreach ($dates as $day)
                                        <button type="button" role="radio" aria-checked="{{ $rescheduleDate === $day['date'] ? 'true' : 'false' }}"
                                                @disabled(! $day['available']) wire:click="$set('rescheduleDate', '{{ $day['date'] }}')"
                                                @class(['bk-slot shrink-0 px-3', 'is-on' => $rescheduleDate === $day['date'], 'is-full' => ! $day['available']])>{{ $day['label'] }}</button>
                                    @endforeach
                                </div>
                                @if ($times === [])
                                    <p class="small m-0 text-ink-muted">{{ __('booking.no_times') }}</p>
                                @else
                                    <div class="grid grid-cols-4 gap-2">
                                        @foreach ($times as $slot)
                                            <button type="button" class="bk-slot" wire:click="reschedule({{ $appointment->id }}, '{{ $rescheduleDate }}', '{{ $slot['time'] }}')">{{ str_replace(':', __('formats.time_separator'), $slot['time']) }}</button>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif
                    </article>
                @endforeach
            </section>
        @endif

        @if ($memberships->isNotEmpty())
            <section class="flex flex-col gap-2">
                <h2 class="heading m-0">{{ __('my_bookings.memberships') }}</h2>
                @foreach ($memberships as $period)
                    <div class="flex flex-col rounded-lg border border-line bg-surface-raised p-4" wire:key="m-{{ $period->id }}">
                        <p class="body m-0 font-semibold">{{ $period->offer->name }}</p>
                        <p class="body m-0">{{ $period->remaining() === null ? __('my_bookings.unlimited') : __('my_bookings.sessions_left', ['left' => $period->remaining(), 'total' => $period->sessions_total]) }}</p>
                        <p class="small m-0 text-ink-muted">{{ __('my_bookings.membership_until', ['date' => $period->expires_at->setTimezone($tz)->locale(app()->getLocale())->translatedFormat('j F Y')]) }}</p>
                        @if ($period->renewal_stopped_at)
                            <p class="small m-0 text-ink-muted">{{ __('my_bookings.renewal_stopped') }}</p>
                        @else
                            <div class="mt-2"><x-bukla.button size="sm" variant="secondary" wire:click="stopRenewal({{ $period->id }})">{{ __('my_bookings.stop_renewal') }}</x-bukla.button></div>
                        @endif
                    </div>
                @endforeach
            </section>
        @endif

        @if ($packages->isNotEmpty())
            <section class="flex flex-col gap-2">
                <h2 class="heading m-0">{{ __('my_bookings.packages') }}</h2>
                @foreach ($packages as $balance)
                    <div class="flex flex-col rounded-lg border border-line bg-surface-raised p-4" wire:key="p-{{ $balance->id }}">
                        <p class="body m-0 font-semibold">{{ $balance->offer->name }}</p>
                        <p class="body m-0">{{ __('my_bookings.sessions_left', ['left' => $balance->remaining(), 'total' => $balance->sessions_total]) }}</p>
                        <p class="small m-0 text-ink-muted">{{ __('my_bookings.valid_until', ['date' => $balance->expires_at->setTimezone($tz)->locale(app()->getLocale())->translatedFormat('j F Y')]) }}</p>
                    </div>
                @endforeach
            </section>
        @endif

        @if ($files->isNotEmpty())
            <section class="flex flex-col gap-2">
                <h2 class="heading m-0">{{ __('my_bookings.files') }}</h2>
                @foreach ($files as $order)
                    <x-bukla.button variant="secondary" block :href="$order->downloadUrl()" wire:key="f-{{ $order->id }}">{{ __('my_bookings.download', ['name' => $order->offer->name]) }}</x-bukla.button>
                @endforeach
            </section>
        @endif

        @if ($past->isNotEmpty())
            <section class="flex flex-col gap-2">
                <h2 class="heading m-0">{{ __('my_bookings.past') }}</h2>
                @foreach ($past as $appointment)
                    @php($local = $appointment->starts_at->setTimezone($tz)->locale(app()->getLocale()))
                    <p class="small m-0 text-ink-muted" wire:key="h-{{ $appointment->id }}">
                        {{ $appointment->offer->name }} · {{ $local->translatedFormat('j F') }} {{ $local->localFormat('time') }} · {{ __('appointments.statuses.'.$appointment->status->value) }}
                    </p>
                @endforeach
            </section>
        @endif

        @if ($customer)
            {{-- KVKK m.11 (spec §14): the data this business holds, and an erasure request it answers. --}}
            <section class="flex flex-col gap-2">
                <h2 class="heading m-0">{{ __('kvkk.section') }}</h2>
                <x-bukla.button variant="secondary" block wire:click="downloadData">{{ __('kvkk.download') }}</x-bukla.button>
                @if ($erasureRequested)
                    <p class="small m-0 text-ink-muted">{{ __('kvkk.erase_requested', ['days' => config('legal.request_days')]) }}</p>
                @else
                    <x-bukla.button variant="ghost" block wire:click="requestErasure"
                        wire:confirm="{{ __('kvkk.erase_confirm', ['name' => $businessName, 'days' => config('legal.request_days')]) }}">{{ __('kvkk.erase') }}</x-bukla.button>
                @endif
            </section>
        @endif
    @endif
</div>
