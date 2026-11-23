{{-- Custom domain: the two DNS records and the state. Values are selectable for copying. --}}
<x-filament::section :heading="$domain->verified_at ? __('domains.state.verified', ['domain' => $domain->domain]) : __('domains.state.pending')">
    <div class="flex flex-col gap-4">
        <div class="flex flex-col gap-1">
            <span class="text-sm font-semibold">{{ __('domains.steps.txt') }}</span>
            <span class="text-sm text-gray-500">{{ __('domains.steps.name') }}</span>
            <code class="select-all break-all">{{ $domain->txtName() }}</code>
            <span class="text-sm text-gray-500">{{ __('domains.steps.value') }}</span>
            <code class="select-all break-all">{{ $domain->txtValue() }}</code>
        </div>
        <div class="flex flex-col gap-1">
            <span class="text-sm font-semibold">{{ __('domains.steps.cname', ['domain' => $domain->domain]) }}</span>
            <code class="select-all break-all">{{ config('bukla.custom_domain_target') }}</code>
        </div>
        <p class="text-sm text-gray-500">{{ __('domains.steps.wait') }}</p>
    </div>
</x-filament::section>
