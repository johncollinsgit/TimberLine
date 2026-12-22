@php
    $occupied = $roster->filter(fn ($shop) => filled($shop->pivot->booth))->keyBy(fn ($shop) => strtoupper(trim($shop->pivot->booth)));
    $occupied = $occupied->union($held->keyBy(fn ($vendor) => strtoupper(trim($vendor->booth))));
    $confirmed = $roster->filter(fn ($shop) => $shop->pivot->status === 'approved' && $shop->status === 'approved');
    $spaces = $call->booths();
    $available = array_filter($spaces, fn ($space) => ! $occupied->has(strtoupper($space)));
@endphp
<section id="booths" class="paper">
    <h2>Booth map</h2>
    <a class="button compact secondary" href="{{ route('marketplace.public.organizer.layout', $market->id) }}">Open map &amp; check-in</a>
    <p>{{ $confirmed->count() }} confirmed shops · {{ count($available) }} unassigned spaces. Invitations can hold a space. Set capacity above or <a class="text-link" href="{{ route('marketplace.public.organizer.vendors', $market->id) }}">manage private reservations</a>.</p>
    @unless(isset($call->details['layout_labels']))
    <div class="floor" role="region" aria-label="Booth layout" tabindex="0">
        <div class="floor-grid" style="--cols:{{ (int) ($call->details['columns'] ?? 6) }}">
            @foreach($spaces as $space)
                @php($occupant = $occupied->get($space))
                <button type="button" data-booth="{{ $space }}" @disabled($occupant || ! $editable || $confirmed->isEmpty()) aria-pressed="false">
                    {{ $space }}<small>{{ $occupant?->name ?? 'Open' }}</small>
                </button>
            @endforeach
        </div>
    </div>
    @endunless
    @if($confirmed->isEmpty())
        <p>Once a maker confirms a space you can assign a booth here.</p>
    @elseif($editable && ! isset($call->details['layout_labels']))
        <label id="space-maker" hidden>Place this shop
            <select>@foreach($confirmed as $shop)<option value="{{ $shop->id }}">{{ $shop->name }}</option>@endforeach</select>
        </label>
        <p id="space-instructions" aria-live="polite">Pick an open space on the map or use a maker’s menu below. Save to publish the change.</p>
    @endif
    @foreach($confirmed as $shop)
        @if($editable)
            <form id="booth-maker-{{ $shop->id }}" tabindex="-1" class="inline-actions call-line" method="post" action="{{ route('marketplace.public.applications.assign', $market->id) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $call->revision }}">
                <input type="hidden" name="maker_id" value="{{ $shop->id }}">
                <input type="hidden" name="previous" value="{{ $shop->pivot->booth }}">
                <label>{{ $shop->name }}
                    <select name="booth">
                        <option value="">Unassigned</option>
                        @if(filled($shop->pivot->booth))
                            <option selected value="{{ $shop->pivot->booth }}">{{ $shop->pivot->booth }} · current</option>
                        @endif
                        @foreach($available as $space)<option value="{{ $space }}">{{ $space }}</option>@endforeach
                    </select>
                </label>
                <button type="submit" class="button compact secondary">Save booth</button>
            </form>
        @else
            <p>{{ $shop->name }} · {{ $shop->pivot->booth ?: 'Unassigned' }}</p>
        @endif
    @endforeach
</section>
@push('scripts')
<script>
(() => {
    const floor = document.querySelector('#booths');
    if (!floor) return;
    const buttons = floor.querySelectorAll('[data-booth]:enabled');
    const menus = floor.querySelectorAll('select[name=booth]');
    const help = document.querySelector('#space-instructions');
    const picker = document.querySelector('#space-maker');
    if (!picker) return;
    picker.hidden = false;
    const shop = picker.querySelector('select');
    shop.addEventListener('change', () => {
        buttons.forEach(item => item.setAttribute('aria-pressed', 'false'));
        menus.forEach(menu => menu.form.reset());
        help.textContent = 'Choose an open space for ' + shop.selectedOptions[0].textContent + '.';
    });
    buttons.forEach(button => button.addEventListener('click', () => {
        const selected = button.getAttribute('aria-pressed') === 'true' ? '' : button.dataset.booth;
        buttons.forEach(item => item.setAttribute('aria-pressed', String(item.dataset.booth === selected)));
        menus.forEach(menu => {
            menu.form.reset();
            if (selected && menu.form.elements.maker_id.value === shop.value) {
                menu.value = selected;
                menu.focus({preventScroll:true});
            }
        });
        if (help) help.textContent = selected ? 'Space ' + selected + ' selected. Save beside ' + shop.selectedOptions[0].textContent + '.' : 'Choose a booth below.';
    }));
})();
</script>
@endpush
