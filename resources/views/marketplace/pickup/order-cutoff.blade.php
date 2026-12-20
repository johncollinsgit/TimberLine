@push('head')
<style>
fieldset.event-order-cutoff{min-width:0;border:0;padding:0;margin:0;display:grid;gap:.35rem}
.event-order-cutoff legend{padding:0 0 .3rem;font-weight:600;font-size:1rem}
.event-order-cutoff .cutoff-fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(8.5rem,100%),1fr));gap:.5rem;min-width:0}
.event-order-cutoff .cutoff-fields label{display:grid;align-content:end;gap:.25rem;min-width:0;font-size:.9rem}
.event-order-cutoff .cutoff-fields input{box-sizing:border-box;min-height:44px;width:100%;min-width:0;max-width:100%;padding:.35rem .45rem;font-size:16px}
.event-order-cutoff small{line-height:1.35;color:#536158}
</style>
@endpush
@php
    $cutoffDays = old('order_days_before', $policy['order_days_before'] ?? '');
    $cutoffTime = old('order_time', $policy['order_time'] ?? '');
@endphp
<fieldset class="event-order-cutoff" aria-describedby="event-order-help">
    <legend>When do you need final quantities?</legend>
    <div class="cutoff-fields">
        <label>Days before event
            <input type="number" name="order_days_before" min="1" max="90" inputmode="numeric" placeholder="1–90" value="{{ is_scalar($cutoffDays) ? $cutoffDays : '' }}">
        </label>
        <label>Market local time
            <input type="time" name="order_time" value="{{ is_scalar($cutoffTime) ? $cutoffTime : '' }}">
        </label>
    </div>
    <small id="event-order-help"><span data-lead="{{ \App\Services\Marketplace\EventPickupOffers::LEAD_MINUTES }}">Checkout closes {{ \App\Services\Marketplace\EventPickupOffers::LEAD_MINUTES }} minutes earlier.</span> Earlier prep or market deadlines apply.</small>
</fieldset>
@push('scripts')
<script>
(() => {
    const hint = document.querySelector('#event-order-help [data-lead]');
    const time = hint.closest('fieldset').querySelector('[name="order_time"]');
    const fallback = hint.textContent;
    const preview = () => {
        if (!time.value) {
            hint.textContent = fallback;
            return;
        }
        const [h, m] = time.value.split(':').map(Number);
        const minutes = h*60 + m - Number(hint.dataset.lead);
        const hour = Math.floor((minutes + 1440)%1440/60);
        hint.textContent = 'Shoppers start checkout by ' + (hour%12 || 12) + ':' +
            String((minutes + 1440)%60).padStart(2,'0') + (hour < 12 ? ' am' : ' pm') +
            (minutes < 0 ? ' the previous day.' : '.');
    };
    time.addEventListener('input', preview);
    preview();
})();
</script>
@endpush
