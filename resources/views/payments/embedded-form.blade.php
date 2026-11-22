{{--
    The provider's payment form inside our sheet (spec §6: never leave the page). iyzico's
    checkoutFormContent is a <script> that renders into #iyzipay-checkout-form. Markup that
    Livewire morphs in does not run its scripts, so Alpine re-creates them once.
    $html comes from the provider via a #[Locked] property only.
--}}
<div wire:ignore data-checkout-form
     x-data
     x-init="
         const holder = $refs.holder;
         holder.innerHTML = atob($el.dataset.html);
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
