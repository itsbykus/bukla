{{-- A support ticket's messages, oldest first (Faz 8). Bodies are escaped. Brand tokens inline: custom Tailwind classes are not in the panel's CSS. --}}
<div style="display: flex; flex-direction: column; gap: 0.75rem">
    @foreach ($messages as $message)
        <div style="padding: 0.75rem 1rem; border-radius: var(--radius-md); border: 1px solid var(--line); background: {{ $message->from_platform ? 'var(--bukla-soft)' : 'var(--surface-raised)' }}">
            <div style="font-size: 0.75rem; color: var(--ink-muted); margin-bottom: 0.25rem">
                {{ $message->from_platform ? __('support.from_platform', ['brand' => config('bukla.name')]) : ($message->user?->name ?? '-') }}
                · {{ $message->created_at->setTimezone($timezone)->format('d.m.Y H.i') }}
            </div>
            <div style="white-space: pre-wrap; font-size: 0.875rem">{{ $message->body }}</div>
        </div>
    @endforeach
</div>
