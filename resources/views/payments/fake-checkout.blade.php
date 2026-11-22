{{-- Stand-in for the provider's payment form (PAYMENT_DRIVER=fake). Posts like iyzico's form: token to the callback. --}}
<div class="flex flex-col gap-3 rounded-md border border-line-strong bg-surface-raised p-4" data-fake-checkout>
    <p class="small m-0 text-ink-muted">{{ __('payments.fake.notice') }}</p>
    @if ($amount)
        <p class="heading m-0">{{ $amount->format(app()->getLocale()) }}</p>
    @endif
    <form method="POST" action="{{ $callbackUrl }}" class="flex flex-col gap-2">
        <input type="hidden" name="token" value="{{ $token }}">
        <button type="submit" name="outcome" value="paid" class="bk-btn bk-btn-primary bk-btn-md bk-btn-block">{{ __('payments.fake.pay') }}</button>
        <button type="submit" name="outcome" value="declined" class="bk-btn bk-btn-ghost bk-btn-md bk-btn-block">{{ __('payments.fake.decline') }}</button>
    </form>
</div>
