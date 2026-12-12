<section class="eb-benefit" aria-label="Everbranch Retail savings">
    <div><small>EVERBRANCH RETAIL • MEMBER RATE</small>
        <h2>Keep more of every sale.</h2>
        <p>Verified Everbranch Retail businesses pay 5% instead of 6.5% on eligible sales. Same per-item and applicable processing fees. Your existing store is welcome here, too.</p>
        <a href="https://theeverbranch.com/platform/plans?utm_source=marketsandmakers&amp;utm_medium=maker&amp;utm_campaign=retail-rate" class="button">Compare Everbranch plans</a>
    </div>
    <div><label>Monthly eligible sales in USD
        <input type="number" step="1" min="0" max="10000000" value="2000" inputmode="decimal" data-eb-volume></label>
        <p>Estimated annual fee savings</p><strong data-eb-savings>$360</strong>
        <small>Before subscription cost. Actual fees depend on eligible sales and rounding.</small>
    </div>
</section>
@once
@push('head')
<style>
.eb-benefit{background:#edf2e8;color:#163b32;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:26px;padding:clamp(18px,4vw,40px);margin:24px 0;border-top:4px solid #ad7139;text-align:left}
.eb-benefit strong{display:block;font:2.6rem Georgia,serif;margin:.3em 0}.eb-benefit small{display:block;line-height:1.45}.eb-benefit input{display:block;width:100%;padding:.7em;background:white;border:1px solid #819682;border-radius:.35em;font-size:1rem;color:#173f30;margin-top:.4em}
.eb-benefit h2{margin-top:10px;line-height:1.1;font:normal clamp(26px,3vw,42px)/1.1 Georgia,serif}
</style>
@endpush
@push('scripts')
<script>
document.querySelectorAll('[data-eb-volume]').forEach(field => {
    field.oninput = () => {
        const amount = field.valueAsNumber;
        field.closest('.eb-benefit').querySelector('[data-eb-savings]').textContent = amount >= 0 && amount <= 1e7
            ? (amount * .015 * 12).toLocaleString('en-US', { style:'currency', currency:'USD' }) : 'Enter a sales amount';
    };
});
</script>
@endpush
@endonce
