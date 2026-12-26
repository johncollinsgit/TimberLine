<a class="mn-link" @if($unlocked && $noteEvent) data-market-notes @endif
    href="{{ $unlocked ? route('marketplace.public.plus.notes', ['id'=>$maker->id, 'event'=>$noteEvent?->id]) : route('marketplace.public.plus.workspace', $maker->id) }}"
    @if($noteEvent) aria-label="What makers say about {{ $noteEvent->name }}{{ $unlocked ? '' : ' · Maker Plus' }}" @endif>
    <svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 4h14a3 3 0 0 1 3 3v8a3 3 0 0 1-3 3h-9l-6 4v-4a3 3 0 0 1-2-3V7a3 3 0 0 1 3-3ZM8 9h8m-8 4h4"/></svg>
    {{ $noteEvent ? 'What makers say' : 'All maker notes' }}
    @unless($unlocked)
        <span class="mn-lock"><svg aria-hidden="true" viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><rect x="3.5" y="8.5" width="13" height="10" rx="2"/><path d="M6 8V6a4 4 0 0 1 8 0v2"/></svg>Plus</span>
    @endunless
</a>
