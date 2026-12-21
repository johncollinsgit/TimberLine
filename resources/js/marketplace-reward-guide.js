const guide = document.getElementById('maker-rewards');
if (guide) {
    const find = name => guide.querySelector('[data-' + name + ']');
    const money = new Intl.NumberFormat('en-US', {style: 'currency', currency: 'USD'});
    const dollars = cents => money.format(cents / 100);
    const cents = name => Math.round(find(name).valueAsNumber * 100);
    const percentage = (gross, bps) => Math.floor((gross * bps + 5000) / 10000);

    function calculate() {
        const credit = find('credit').checked;
        const limited = credit && find('limit').checked;
        find('coupon-intro').hidden = credit;
        find('credit-intro').hidden = !credit;
        find('next-field').hidden = credit;
        find('next-price').hidden = credit;
        find('sale-field').hidden = !credit;
        find('month-field').hidden = !credit;
        find('limit-fields').hidden = !limited;
        find('rate-label').textContent = credit ? 'Credit earned' : 'Discount';
        find('reward-label').textContent = credit ? 'Credit earned' : 'Shopper saves';
        const field = credit ? 'sale' : 'next';
        const sale = cents(field);
        const cap = limited ? cents('cap') : Infinity;
        const given = limited && find('near').checked ? Math.max(0, cap - 25) : 0;
        const rate = Number(guide.querySelector('[data-rate]:checked').value);
        const proposed = percentage(sale, rate * 100);
        const earned = Math.min(cap - given, proposed);
        const paid = credit ? sale : sale - earned;
        const fee = percentage(paid, guide.dataset.commission);
        const processing = percentage(paid, guide.dataset.processing) + Number(guide.dataset.fixed);
        const payout = paid - fee - processing - (credit ? earned : 0);
        const invalid = !find(field).validity.valid || (limited && !find('cap').validity.valid);
        const issue = invalid ? 'Enter $0.01 to $99,999.99 with up to two decimal places.'
            : payout < 0 ? 'This price won’t cover the fees and reward. Try a higher price or lower rate.' : '';
        find('issue').textContent = issue;
        find('issue').hidden = !issue;
        find('estimate').hidden = !!issue;
        if (issue) return;
        for (const [name, value] of Object.entries({'commission-fee':fee, 'processing-fee':processing, earned, paid, payout})) {
            find(name).textContent = dollars(value);
        }
        find('explainer').textContent = !rate ? 'Rewards are off in this example.'
            : !credit ? 'You pay fees on the discounted price.'
            : !limited ? 'Shoppers can use this credit only at your shop.'
            : 'Shoppers earned ' + dollars(given) + ' earlier this month. ' +
                (cap === given + earned ? 'This sale reaches your ' + dollars(cap) + ' maximum.' :
                    'You can give ' + dollars(cap - given - earned) + ' more this month.');
    }

    guide.addEventListener('input', calculate);
    guide.addEventListener('change', ({target}) => {
        if (target.type === 'number' && target.validity.valid) target.value = target.valueAsNumber.toFixed(2);
    });
    guide.addEventListener('close', () => {
        if (location.hash === '#maker-rewards') history.replaceState(history.state, '', location.pathname + location.search);
    });
    function showGuide() {
        if (location.hash === '#maker-rewards') {
            calculate();
            if (!guide.open) guide.showModal();
        } else if (guide.open) guide.close();
    }
    window.addEventListener('hashchange', showGuide);
    showGuide();
}
