{{-- Phone code step (Faz 4). Expects the VerifiesPhone trait on the component and $verifyAction. --}}
<div class="flex flex-col gap-3">
    <p class="heading m-0">{{ __('otp.title') }}</p>
    <p class="body m-0">{{ __('otp.sent', ['phone' => $this->maskedPhone()]) }}</p>
    <label class="flex flex-col gap-1">
        <span class="label">{{ __('otp.code_label') }}</span>
        <input type="text" wire:model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="{{ config('bukla.otp.length') }}"
               pattern="[0-9]*" wire:keydown.enter="{{ $verifyAction }}"
               class="body h-11 rounded-sm border border-line-strong bg-surface-raised px-3 tracking-[0.3em]">
    </label>
    <x-bukla.button block wire:click="{{ $verifyAction }}" wire:loading.attr="disabled">{{ __('otp.verify') }}</x-bukla.button>
    <div class="flex flex-wrap justify-between gap-2"
         x-data="{ left: Math.max(0, 60 - (Math.floor(Date.now() / 1000) - {{ (int) $codeSentAt }})) }"
         x-init="setInterval(() => left = Math.max(0, left - 1), 1000)">
        <button type="button" class="bk-btn bk-btn-ghost bk-btn-sm" wire:click="sendCode" x-bind:disabled="left > 0">
            <span x-show="left === 0">{{ __('otp.resend') }}</span>
            <span x-show="left > 0" x-text="@js(__('otp.resend_in', ['seconds' => '§'])).replace('§', left)"></span>
        </button>
        <button type="button" class="bk-btn bk-btn-ghost bk-btn-sm" wire:click="changePhone">{{ __('otp.change_phone') }}</button>
    </div>
</div>
