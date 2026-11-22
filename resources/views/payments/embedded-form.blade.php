{{--
    The provider's payment form inside our sheet (spec §6: never leave the page). iyzico's
    checkoutFormContent is a <script> that renders into #iyzipay-checkout-form. Markup that
    Livewire morphs in does not run its scripts, so Alpine re-creates them once. The markup is
    base64 of UTF-8: atob() gives bytes, TextDecoder turns them back into text ("Ödeme", "₺").
    $html comes from the provider via a #[Locked] property only.
--}}
<div wire:ignore data-checkout-form
     x-data
     x-init="
         const holder = $refs.holder;
         holder.innerHTML = new TextDecoder().decode(Uint8Array.from(atob($el.dataset.html), c => c.charCodeAt(0)));
         holder.querySelectorAll('script').forEach(old => {
             const s = document.createElement('script');
             [...old.attributes].forEach(a => s.setAttribute(a.name, a.value));
             s.text = old.text;
             old.replaceWith(s);
         });
     "
     data-html="{{ base64_encode($html) }}">
    <div id="iyzipay-checkout-form" class="responsive"></div>
    <div x-ref="holder"></div>
</div>
