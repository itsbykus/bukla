{{-- Payment link page (Faz 7): the tenant's name, what is being paid for, then the payment step. --}}
<x-public.layout :title="__('payment_link.title').' · '.$tenant->name" :description="$profile?->headline">
    <div class="mx-auto flex min-h-screen max-w-[480px] flex-col">
        <header class="flex flex-col items-center gap-1 bg-bukla-soft px-4 pb-4 pt-6 text-center">
            <p class="title m-0 text-ink">{{ $tenant->name }}</p>
            <h1 class="heading m-0">{{ __('payment_link.title') }}</h1>
        </header>
        <main class="flex flex-1 flex-col gap-5 px-4 pb-6 pt-4">
            <livewire:payment-link-sheet :tenant-id="$tenant->id" :offer-id="$offer->id" :customer-id="$customer->id" />
        </main>
    </div>
</x-public.layout>
