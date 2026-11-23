{{-- Bio: introduction, booking button, links, location, reviews, WhatsApp. --}}
<div class="flex flex-col gap-4">
    @if ($profile->bio)
        <p class="body-lg m-0 whitespace-pre-line text-center">{{ $profile->bio }}</p>
    @endif

    @if ($storeCount > 0)
        <x-bukla.button block x-on:click="view = 'shop'">{{ __('public.book') }}</x-bukla.button>
    @endif

    @php($socials = collect($profile->socials ?? [])->filter(fn ($url) => is_string($url) && preg_match('#^https?://#i', $url)))
    @foreach ($socials as $network => $url)
        <x-bukla.link-button :href="$url" :label="__('public.socials.'.$network)" rel="noopener" target="_blank" />
    @endforeach

    @foreach (collect($profile->links ?? [])->filter(fn ($l) => is_string($l['url'] ?? null) && preg_match('#^https?://#i', $l['url'])) as $link)
        <x-bukla.link-button :href="$link['url']" :label="$link['label'] ?? $link['url']" rel="noopener" target="_blank" />
    @endforeach

    @if ($profile->address)
        <x-bukla.link-button :href="$profile->map_url && preg_match('#^https?://#i', $profile->map_url) ? $profile->map_url : 'https://www.google.com/maps/search/?api=1&query='.urlencode($profile->address)"
                             :label="__('public.directions')" :sublabel="$profile->address" rel="noopener" target="_blank" />
    @endif

    @if (! empty($profile->testimonials))
        <div class="flex flex-col gap-2">
            <h2 class="heading m-0">{{ __('public.reviews') }}</h2>
            @foreach ($profile->testimonials as $review)
                <figure class="m-0 rounded-lg bg-lokum p-4">
                    <blockquote class="body m-0">{{ $review['text'] ?? '' }}</blockquote>
                    <figcaption class="small mt-2 text-ink-muted">{{ $review['author'] ?? '' }}</figcaption>
                </figure>
            @endforeach
        </div>
    @endif

    @if ($profile->whatsapp_phone)
        <x-bukla.button variant="whatsapp" block :href="'https://wa.me/'.ltrim($profile->whatsapp_phone, '+')" rel="noopener" target="_blank">
            {{ __('public.whatsapp') }}
        </x-bukla.button>
    @endif

    <a href="{{ $myUrl }}" class="small self-center text-ink-muted">{{ __('my_bookings.title') }}</a>
</div>
