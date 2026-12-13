<div class="mm-appearance-tools">
    <a class="text-link" download href="{{ route('marketplace.public.maker-appearance.calendar', [$maker->id, $market->id]) }}">Add to calendar</a>
    <button type="button" data-save-stop="{{ $maker->id }}-{{ $market->id }}" data-stop-end="{{ $market->ends_at->getTimestamp() }}"
            aria-pressed="false" title="Save this stop on this browser" hidden>Save</button>
</div>
@pushOnce('head', 'mm-appearance-styles')
    <style>
        [data-appearance-id].mm-stop-filtered[hidden],.mm-appearance-tools [hidden]{display:none!important}
        .mm-appearance-tools{display:flex;align-items:center;gap:.5rem 1rem;flex-wrap:wrap}
        .mm-appearance-tools a,.mm-appearance-tools button{display:inline-flex;align-items:center;justify-content:center;min-height:44px;font-size:.9rem;line-height:1.2}
        .mm-appearance-tools [data-save-stop]{border:1px solid var(--line);color:var(--leaf);border-radius:22px;min-width:78px;padding:.6rem 1rem;background:var(--white,white);cursor:pointer;font-weight:600}
        .mm-appearance-tools [aria-pressed=true]{background:var(--leaf);color:white}
        .mm-stops-note{display:block;flex-basis:100%;font-size:.88rem;color:var(--muted)}
        .mm-stops-note[hidden]{display:none}
    </style>
@endPushOnce
@pushOnce('scripts', 'mm-appearance-script')
    @php($stopScope = session('marketplace_identity') ? hash_hmac('sha256', 'stops:'.session('marketplace_identity'), config('app.key')) : 'guest')
    <script type="module">
        const key = 'mm.market-stops.v1.' + @js($stopScope);
        const filter = document.getElementById('mm-saved-stops');
        const buttons = Array.from(document.querySelectorAll('[data-save-stop]'));
        const note = document.createElement('small');
        note.className = 'mm-stops-note';
        note.setAttribute('role', 'status');
        (filter || buttons[0]?.parentElement)?.after(note);
        let stops = new Map();
        let savedOnly = false;
        let temporary = false;
        function load() {
            try {
                const entries = JSON.parse(localStorage.getItem(key) || '[]');
                if (!Array.isArray(entries)) return;
                stops = new Map(entries.filter(row => Array.isArray(row) && /^\d+-\d+$/.test(row[0]) &&
                    Number.isFinite(row[1]) && row[1] * 1000 > Date.now()));
            } catch { temporary = true; }
        }
        function persist() {
            try {
                if (stops.size) localStorage.setItem(key, JSON.stringify([...stops]));
                else localStorage.removeItem(key);
                temporary = false;
            } catch { temporary = true; }
        }
        function render() {
            let count = 0;
            for (const button of buttons) {
                const selected = stops.has(button.dataset.saveStop);
                if (selected) count++;
                button.hidden = false;
                button.textContent = selected ? 'Saved' : 'Save';
                button.setAttribute('aria-pressed', String(selected));
                button.title = selected ? 'Remove from this browser’s plan' : 'Save this stop on this browser';
                const article = button.closest('[data-appearance-id]');
                if (article) {
                    article.hidden = savedOnly && !selected;
                    article.classList.toggle('mm-stop-filtered', article.hidden);
                }
            }
            if (filter) {
                filter.hidden = false;
                filter.setAttribute('aria-pressed', String(savedOnly));
                const badge = filter.querySelector('[data-saved-count]');
                if (badge) badge.textContent = count;
            }
            note.hidden = !savedOnly && !count;
            note.textContent = savedOnly && !count
                ? 'No stops saved here yet. Turn off the filter to choose a market.'
                : count+' '+(count === 1 ? 'stop' : 'stops')+' saved '+(temporary ? 'for this page only.' : 'on this browser. No alerts.');
        }
        for (const button of buttons) button.addEventListener('click', () => {
            const id = button.dataset.saveStop;
            if (stops.has(id)) {
                stops.delete(id);
                if (savedOnly) filter?.focus({preventScroll:true});
            } else stops.set(id, Number(button.dataset.stopEnd));
            persist();
            render();
        });
        filter?.addEventListener('click', () => { savedOnly = !savedOnly; render(); });
        window.addEventListener('storage', event => {
            if (event.key === key || event.key === null) { load(); render(); }
        });
        load();
        render();
    </script>
@endPushOnce
