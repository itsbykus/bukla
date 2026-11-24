{{-- A superadmin is viewing this panel as the owner (Faz 8): always visible, with the way out.
     Brand tokens inline: custom Tailwind classes are not in the panel's CSS. --}}
<div role="status" style="position: sticky; top: 0; z-index: 50; display: flex; align-items: center; justify-content: center; gap: 0.75rem; padding: 0.5rem 1rem; background: var(--ink); color: var(--surface); font-size: 0.875rem">
    <span>{{ __('admin.impersonation.banner', ['name' => auth('web')->user()?->name]) }}</span>
    <form method="POST" action="{{ route('impersonation.stop') }}" style="margin: 0">
        @csrf
        <button type="submit" style="padding: 0.25rem 0.75rem; border-radius: var(--radius-sm); background: var(--surface); color: var(--ink); font-weight: 600">{{ __('admin.impersonation.stop') }}</button>
    </form>
</div>
