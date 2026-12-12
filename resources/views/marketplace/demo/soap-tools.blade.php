const bars = @js($bars);
const markets = @js(collect($markets)->map(fn ($event) => [...$event, 'date' => $event['date']->format('D, M j')]));
const cart = new Map();
const saved = new Set();
const product = one('[data-product]');
const bag = one('[data-cart]');
const quantity = one('[data-amount]');
const place = one('[data-market]');
const agree = one('[data-agree]');
let selected;
let savedOnly = false;
const stock = key => one('[data-stock="'+key+'"]');
const orders = [
    {ref:102, label:'2 × Creekside Fir', market:0, step:0},
    {ref:103, label:'1 × Wild Rose', market:0, step:1},
];
function refreshShop() {
    one('[data-count]').textContent = [...cart.values()].reduce((sum,n)=>sum+n,0);
    one('[data-saved]').textContent = savedOnly ? 'Show all bars' : 'Saved ('+saved.size+')';
    one('[data-saved]').setAttribute('aria-pressed',String(savedOnly));
    one('[data-none]').hidden = !savedOnly || saved.size > 0;
    for (const el of all('[data-card]')) {
        const key = el.dataset.card;
        el.hidden = savedOnly && !saved.has(key);
        el.querySelector('[data-heart]').setAttribute('aria-pressed',String(saved.has(key)));
        el.querySelector('.try-product > span').textContent = Number(stock(key).value) ? '$'+bars[key].price+' · 4 oz' : 'Sold out';
    }
}
on('[data-follow]', button => {
    const following = button.getAttribute('aria-pressed') !== 'true';
    button.setAttribute('aria-pressed',String(following));
    button.textContent = following ? 'Following ✓' : 'Follow maker';
    notice(following ? 'Following June in this demo.' : 'No longer following in the demo.');
});
on('[data-heart]', button => {
    const key = button.dataset.heart;
    if (saved.has(key)) saved.delete(key);
    else saved.add(key);
    refreshShop();
    if (savedOnly) one('[data-saved]').focus();
});
on('[data-saved]', () => { savedOnly = !savedOnly; refreshShop(); });
on('[data-bar]', button => {
    selected = button.dataset.bar;
    const bar = bars[selected];
    one('[data-picture]').replaceChildren(one('[data-card="'+selected+'"] svg').cloneNode(true));
    one('#soap-title').textContent = bar.name;
    one('[data-price]').textContent = money(bar.price)+' · 4 oz';
    one('[data-story]').textContent = bar.story;
    one('[data-finish]').textContent = bar.finish;
    one('[data-ingredients]').textContent = bar.extras;
    one('[data-product] details').open = false;
    quantity.max = Math.max(0, Number(stock(selected).value) - (cart.get(selected) || 0));
    quantity.value = '1';
    one('[data-add]').disabled = quantity.disabled = Number(quantity.max) === 0;
    one('[data-left]').textContent = Number(quantity.max) ? quantity.max+' available in this demo.' : 'No more available in this demo.';
    openDialog('[data-product]');
});
function renderBag() {
    const lines = one('[data-lines]');
    lines.replaceChildren();
    let total = 0;
    for (const [key, count] of cart) {
        total += bars[key].price * count;
        const row = document.createElement('div');
        row.className = 'try-row try-divider';
        const title = document.createElement('strong');
        title.textContent = count+' × '+bars[key].name+' · '+money(bars[key].price * count);
        const remove = document.createElement('button');
        remove.textContent = 'Remove';
        remove.className = 'try-link';
        remove.setAttribute('aria-label','Remove '+bars[key].name);
        remove.onclick = () => { cart.delete(key); refreshShop(); renderBag(); };
        row.append(title, remove);
        lines.append(row);
    }
    one('[data-total]').textContent = cart.size ? 'Sample subtotal '+money(total) : 'Choose a bar to try market pickup.';
    const event = markets[place.value];
    one('[data-spot]').textContent = event.date+' · '+event.hours+' ET · Booth '+event.booth+'. '+event.spot+'.';
    agree.checked = false;
    agree.closest('label').hidden = one('[data-reserve]').hidden = !cart.size;
    one('[data-reserve]').disabled = true;
    one('[data-continue]').textContent = cart.size ? 'Continue shopping' : 'Choose a bar';
    one('[data-finished]').hidden = true;
    one('[data-checkout]').hidden = false;
}
function showBag() { renderBag(); openDialog('[data-cart]'); }
on('[data-pick]', button => { place.value = button.dataset.pick; showBag(); });
on('[data-bag]', showBag);
on('[data-continue]', () => { bag.close(); one('#soap-shop').scrollIntoView({block:'start'}); });
on('[data-add]', () => {
    if (!quantity.reportValidity() || !quantity.valueAsNumber || quantity.disabled) return;
    cart.set(selected, (cart.get(selected)||0) + quantity.valueAsNumber);
    product.close();
    refreshShop();
    showBag();
});
place.onchange = renderBag;
agree.onchange = () => one('[data-reserve]').disabled = !agree.checked;
on('[data-reserve]', () => {
    if (!cart.size || !agree.checked) return;
    const label = [...cart].map(([key, count]) => count+' × '+bars[key].name).join(', ');
    const ref = 102 + orders.length;
    orders.unshift({ref, label, market: Number(place.value), step:0});
    for (const [key,count] of cart) stock(key).value = Number(stock(key).value) - count;
    cart.clear();
    refreshShop();
    refreshOrders();
    one('[data-receipt]').textContent = 'RF-'+ref+' · '+markets[place.value].name+' · Booth '+markets[place.value].booth;
    one('[data-finished]').hidden = false;
    one('[data-checkout]').hidden = true;
    one('[data-handoff]').focus();
});
on('[data-handoff]', () => { bag.close(); view('workspace', true); });
function refreshOrders() {
    const rows = one('[data-orders]');
    rows.replaceChildren();
    ['pack','ready','collected'].forEach((key,step) => {
        one('[data-'+key+']').textContent = orders.filter(order => order.step === step).length;
    });
    for (const order of orders) {
        const row = document.createElement('div');
        row.className = 'try-row try-divider';
        const info = document.createElement('div');
        const title = document.createElement('strong');
        title.textContent = 'RF-'+order.ref+' · '+order.label;
        const note = document.createElement('small');
        const market = markets[order.market];
        note.textContent = market.name+' · '+market.date+' · '+market.booth+' · '+['To pack','Ready','Collected'][order.step];
        info.append(title, note);
        const advance = document.createElement('button');
        advance.className = 'try-alt';
        advance.textContent = ['Mark packed','Simulate handoff','Collected ✓'][order.step];
        advance.disabled = order.step >= 2;
        advance.onclick = () => {
            order.step++;
            notice(order.step === 1 ? 'Packed and ready for pickup.' : 'Demo handoff complete.');
            refreshOrders();
        };
        row.append(info, advance);
        rows.append(row);
    }
}
for (const field of all('[data-stock]')) {
    field.onchange = () => {
        const key = field.dataset.stock;
        field.value = Math.min(99, Math.max(0, Math.floor(Number(field.value))));
        if ((cart.get(key)||0) > Number(field.value)) {
            if (!Number(field.value)) cart.delete(key);
            else cart.set(key, Number(field.value));
            notice('Adjusted the demo bag to match current stock.');
        }
        refreshShop();
    };
}
on('[data-publish]', () => {
    const text = one('[data-post]').value.trim();
    if (!text) { one('[data-post]').focus(); return; }
    one('[data-local-post] p').textContent = text;
    one('[data-local-post]').hidden = false;
    view('visitor');
    one('#soap-news').scrollIntoView({block:'center'});
});
refreshShop();
refreshOrders();
