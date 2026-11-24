{{-- A legal text as a page. The text is plain and always escaped here. --}}
<x-public.layout :title="$title">
    <div class="mx-auto flex min-h-screen max-w-[680px] flex-col gap-4 px-4 py-6">
        @if ($back)
            <a href="{{ $back['url'] }}" class="small text-bukla">{{ __('legal.back', ['name' => $back['name']]) }}</a>
        @endif
        <h1 class="heading m-0">{{ $title }}</h1>
        <p class="small m-0 text-ink-muted">{{ __('legal.version', ['version' => $version]) }}</p>
        <div class="body whitespace-pre-wrap">{{ $text }}</div>
    </div>
</x-public.layout>
