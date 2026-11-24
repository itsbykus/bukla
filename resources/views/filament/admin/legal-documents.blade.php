{{-- Legal text previews (Faz 8). Texts are plain and escaped. Brand tokens inline: custom Tailwind classes are not in the panel's CSS. --}}
<div style="display: flex; flex-direction: column; gap: 1rem">
    @foreach ($documents as $doc)
        <details style="padding: 0.75rem 1rem; border-radius: var(--radius-md); border: 1px solid var(--line); background: var(--surface-raised)">
            <summary style="cursor: pointer; font-weight: 600">{{ $doc['title'] }} · {{ __('legal.version', ['version' => $doc['version']]) }} · {{ $doc['scope'] }}</summary>
            <div style="margin-top: 0.75rem; white-space: pre-wrap; font-size: 0.875rem">{{ $doc['text'] }}</div>
        </details>
    @endforeach
</div>
