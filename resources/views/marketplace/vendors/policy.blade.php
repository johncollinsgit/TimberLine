<div class="vd-fields">
    <label>Confirm a place
        <select name="confirmation">
            <option value="payment" @selected($policy['confirmation'] === 'payment')>After full payment</option>
            <option value="acceptance" @selected($policy['confirmation'] === 'acceptance')>On acceptance</option>
        </select>
    </label>
    <label>Payment hold in hours
        <input type="number" min="1" max="720" step="1" name="hold_hours" required value="{{ $policy['hold_hours'] }}">
    </label>
    <label>When a hold ends
        <select name="overdue">
            <option value="manual" @selected($policy['overdue'] === 'manual')>Keep for review</option>
            <option value="release" @selected($policy['overdue'] === 'release')>Release the space</option>
            <option value="waitlist" @selected($policy['overdue'] === 'waitlist')>Move to waitlist</option>
        </select>
    </label>
</div>
<p class="vd-help">Paid offers can hold a place from acceptance until payment or market start. Free offers confirm on acceptance. Partial payments and open invoices always require review.</p>
