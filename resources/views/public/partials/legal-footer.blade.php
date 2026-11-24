{{-- The tenant's customer notice and the cookie policy (spec §14), on every public tenant page. --}}
<nav class="small flex items-center justify-center gap-3 pb-4 text-ink-muted" aria-label="{{ __('legal.footer.privacy') }}">
    <a href="{{ $kvkkUrl }}" class="text-ink-muted">{{ __('legal.footer.privacy') }}</a>
    <a href="{{ route('legal.show', 'cerez') }}" class="text-ink-muted">{{ __('legal.footer.cookies') }}</a>
</nav>
