@push('head')
    @vite('resources/js/marketplace-plus-earnings.js')
@endpush
<section class="plus-plan" data-plus-plan aria-labelledby="plan-title" hidden>
    <header>
        <span>Maker Plus</span>
        <h2 id="plan-title">Is this market worth the trip?</h2>
        <p>Estimate your break-even point before you book. After the show, put in your actual numbers to see what you kept.</p>
    </header>
    <div class="plan-body">
        <label>Market name (optional)
            <input type="text" autocomplete="off" maxlength="60" data-field="market">
        </label>
        <div class="plan-fields">
            <label>Booth fee ($)
                <input type="number" min="0" max="999999" step="0.01" inputmode="decimal" placeholder="0" data-field="booth">
            </label>
            <label>Travel, help and other costs ($)
                <input type="number" min="0" max="999999" step="0.01" inputmode="decimal" placeholder="0" data-field="extra">
            </label>
            <label>Average sale ($)
                <input type="number" min="0.01" max="999999" step="0.01" inputmode="decimal" required data-field="price">
            </label>
            <label>Cost per sale ($)
                <input type="number" min="0" max="999999" step="0.01" inputmode="decimal" placeholder="0" data-field="cost" aria-describedby="plan-hint">
            </label>
            <label>Number of sales
                <input type="number" min="0" max="999999" step="1" inputmode="numeric" placeholder="0" data-field="sales">
            </label>
            <label>Hours including setup and travel
                <input type="number" min="0" max="9999" step="0.01" inputmode="decimal" placeholder="Optional" data-field="hours">
            </label>
        </div>
        <p id="plan-hint">Include materials, packaging and payment fees in cost per sale. Leave sales tax out of your average sale.</p>
        <div class="plan-actions">
            <button class="button secondary" type="button" data-example>Try an example</button>
            <button class="button secondary" type="button" data-reset>Clear all</button>
        </div>
        <div aria-live="polite" aria-atomic="true">
            <p class="plan-note" data-note></p>
            <div data-results hidden>
                <dl class="plan-totals">
                    <div><dt>Break even</dt><dd data-total="even"></dd></div>
                    <div><dt>After costs</dt><dd data-total="net"></dd></div>
                    <div><dt>Per hour</dt><dd data-total="hourly"></dd></div>
                </dl>
                <p data-math></p>
            </div>
            <p data-saved hidden></p>
        </div>
        <button class="button" type="button" data-pin disabled>Keep this estimate to compare</button>
        <p class="plan-fine">Estimates are before income tax and cover only the costs you enter. Your numbers stay on this page and clear when you leave.</p>
    </div>
</section>
<noscript><p>Enable JavaScript to compare market costs and sales.</p></noscript>
