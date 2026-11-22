{{-- Brand tokens, self-hosted fonts and component styles for the Filament panels. --}}
@vite('resources/css/bukla-panel.css')
@include('partials.app-icons')
{{-- Filament marks dark mode with the "dark" class; the brand tokens use data-theme. Keep them in sync. --}}
<script id="bukla-theme-sync">
    (() => {
        const root = document.documentElement;
        const sync = () => root.setAttribute('data-theme', root.classList.contains('dark') ? 'dark' : 'light');
        sync();
        new MutationObserver(sync).observe(root, { attributes: true, attributeFilter: ['class'] });
    })();
</script>
