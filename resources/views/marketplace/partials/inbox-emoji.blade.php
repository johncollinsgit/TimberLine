<button class="chat-icon inbox-emoji" type="button" aria-label="Choose an emoji" title="Emoji" popovertarget="inbox-reactions" hidden>
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 14a4.5 4.5 0 0 0 8 0M9 9v.5M15 9v.5"/></svg>
</button>
<div id="inbox-reactions" popover role="group" aria-label="Emoji">
    @foreach(['❤️'=>'Heart','😊'=>'Smile','🙌'=>'Celebrate','👍'=>'Thumbs up','🙏'=>'Thank you','🎉'=>'Party','👋'=>'Wave','✨'=>'Sparkles','🌿'=>'Leaf','🛍️'=>'Shopping','📦'=>'Package','📍'=>'Location'] as $emoji=>$label)
        <button type="button" aria-label="{{ $label }}">{{ $emoji }}</button>
    @endforeach
</div>
