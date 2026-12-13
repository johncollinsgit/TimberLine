@push('head')
    @vite('resources/js/marketplace-plus-earnings.js')
@endpush
<section class="plus-plan" data-plus-plan aria-labelledby="plan-title" hidden>
    <div class="plan-board">
        <header>
            <span class="plan-ticket">✦ Maker Plus</span>
            <h2 id="plan-title">Run your booth</h2>
            <p>Tap in a few sales. Can you light up the tent?</p>
        </header>
        <div class="plan-score">
            <div class="plan-scene">
                @include('marketplace.plus.tent')
                <span class="plan-stars" aria-hidden="true">✦</span>
            </div>
            <div aria-live="polite" aria-atomic="true">
                <span class="plan-kicker">After costs</span>
                <strong data-total="net"></strong>
                <span data-note></span>
            </div>
        </div>
        <div class="plan-progress" aria-hidden="true"><span></span></div>
        <div class="plan-counter">
            <span>Ring up a sale</span>
            <div>
                <button type="button" data-undo aria-label="Undo last sale tap">↶ Undo</button>
                <label><input type="number" aria-label="Number of sales" min="0" max="99999" step="1" inputmode="numeric" required data-field="sales"> <span data-unit>sales</span></label>
            </div>
        </div>
        <div class="plan-pads">
            <button type="button" data-add="1" aria-label="Add one sale">+1</button>
            <button type="button" data-add="5" aria-label="Add five sales">+5</button>
            <button type="button" data-add="10" aria-label="Add ten sales">+10</button>
        </div>
        <div class="plan-receipt" data-results>
            <dl>
                <div><dt>Break even</dt><dd data-total="even"></dd></div>
                <div><dt>Per hour</dt><dd data-total="hourly"></dd></div>
            </dl>
            <p data-math></p>
        </div>
        <div class="plan-actions">
            <button type="button" data-pin>Compare markets</button>
            <button type="button" data-reset>Reset sales</button>
        </div>
        <p data-saved hidden></p>
    </div>
    <div class="plan-settings">
        <div class="plan-setup"><h3>Set up your table</h3><button type="button" data-example>Reset example</button></div>
        <p>Choose a price or tap the amount to make it yours.</p>
        <div data-choices></div>
        <details>
            <summary>What counts as a cost?</summary>
            <p>Include materials, packaging and payment fees in the cost of each sale. Travel and help are fixed costs for the day. Count time spent on travel, setup and packing up.</p>
            <p>Use your average sale before sales tax. The estimate covers only the costs you enter, before income tax. Your numbers stay on this page.</p>
        </details>
    </div>
</section>
<noscript><p>Enable JavaScript to compare market costs and sales.</p></noscript>
