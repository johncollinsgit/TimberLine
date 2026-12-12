<script>
(() => {
    const form = document.getElementById('closeout');
    if (!form || !form.querySelector('[name="complete"]')) return;
    const find = (selector, root = form) => root.querySelector(selector);
    const nodes = (selector, root = form) => [...root.querySelectorAll(selector)];
    const desk = form.dataset.role === 'organizer';
    const dollars = new Intl.NumberFormat('en-US', {style: 'currency', currency: 'USD'});
    const money = n => dollars.format(n / 100);
    const input = (key, root = form) => find('[data-value="'+key+'"]', root)?.value.trim() || '';
    const cents = (key, root = form) => {
        const value = input(key, root);
        if (!/^[0-9]{1,7}([.][0-9]{1,2})?$/.test(value)) return 0;
        const [whole, fraction = ''] = value.split('.');
        return Number(whole)*100+Number(fraction.padEnd(2,'0'));
    };
    const write = (key, value) => {
        const el = find('[data-total="'+key+'"]');
        if (el) el.textContent = value === null ? '—' : money(value);
    };
    const update = () => {
        const checks = new Set();
        if (find('input[data-value]:invalid:not(:placeholder-shown)')) checks.add('Check the amounts. Use dollars and cents without a sign.');
        let direct = 0, cash = 0, paid = 0, due = 0;
        const tokens = {snap:0,match:0};
        for (const key of ['cash','card','ebt']) {
            const net = cents(key+'_sales') - cents(key+'_refunds');
            write(key+'_net',net);
            direct += net;
        }
        write('direct_net',direct);
        const chosen = new Set();
        for(const row of nodes('[data-vendor]')){
            const id = find('[name$="[maker_id]"]',row).value;
            const opening = Number(find('[data-carried]',row)?.dataset.carried || 0) + cents('opening',row);
            const disbursed = cents('cash',row)+cents('other',row);
            const redeemed = cents('snap',row)+cents('match',row);
            const balance = opening + redeemed - disbursed;
            if (balance<0) checks.add('A vendor payment is larger than the amount owed.');
            if (!id && (opening || disbursed || redeemed)) checks.add('Choose a maker for each vendor amount.');
            if (id && chosen.has(id)) checks.add('Use one row per maker.');
            chosen.add(id);
            for (const key of Object.keys(tokens)) tokens[key]+=cents(key,row);
            find('[data-paid]',row).textContent=money(disbursed);
            find('[data-due]',row).textContent=money(balance);
            find('[data-due]',row).classList.toggle('co-alert',balance<0);
            cash += cents('cash',row);
            paid += disbursed;due += balance;
        }
        write('paid',paid);write('due',due);
        if(desk){
            for (const [key,total] of Object.entries(tokens)) {
                const remaining = Number(find('[data-opening="'+key+'"]')?.dataset.cents || 0) + cents(key+'_opening') + cents(key+'_issued') - cents(key+'_returned') - total;
                write(key+'_redeemed',total);write(key+'_outstanding',remaining);
                find('[data-total="'+key+'_outstanding"]').classList.toggle('co-alert',remaining<0);
                if(remaining<0) checks.add('Check issued, returned and redeemed amounts for '+(key==='snap'?'SNAP tokens.':'matching funds.'));
            }
            const compared = input('terminal_sales') && input('terminal_refunds');
            const difference = cents('terminal_sales')-cents('terminal_refunds')-cents('snap_issued')+cents('snap_returned');
            find('[data-terminal]').textContent=compared ? money(difference) : 'Not compared';
            find('[data-terminal]').classList.toggle('co-alert',Boolean(compared && difference));
            if(compared && difference) checks.add('Central EBT and SNAP issuance differ. Check your terminal report.');
        }
        const drawer = key => find('[name="'+key+'"]').value.trim();
        const opening = find('[name="opening"]');
        const expected = drawer('opening') ? cents('opening',opening.closest('label')) + cents('cash_sales') - cents('cash_refunds') + cents('added') - cents('removed') + (desk ? -cash : cash) : null;
        const actual = drawer('counted') ? cents('counted') : null;
        write('expected',expected);write('counted',actual);
        if (expected!==null && expected<0) checks.add('Expected cash is negative. Check the opening count and cash removed.');
        const delta = actual - expected;
        find('[data-variance]').textContent = actual===null || expected===null ? 'Enter a starting and closing count.' : delta===0 ? 'Cash balances' : money(Math.abs(delta))+(delta<0?' short':' over');
        find('[data-check]').textContent = [...checks].join(' ');
    };
    const add = find('[data-add]');
    const bindClear = row => {
        const clear = find('[data-clear]',row);
        if (!clear) return;
        clear.hidden = false;
        clear.onclick = () => {
            nodes('input, select',row).forEach(el=>el.value='');
            update();
        };
    };
    if(add){
        const rows=find('[data-vendors]');
        const original=rows.lastElementChild.cloneNode(true);
        nodes('[data-vendor]').forEach(bindClear);
        add.hidden=false;
        add.onclick=()=>{
            const index=rows.children.length;
            if(index>=150) return;
            const copy=original.cloneNode(true);
            nodes('input, select',copy).forEach(el=>{
                el.name=el.name.replace(/^vendors\[\d+\]/,'vendors['+index+']');
                el.value='';
            });
            bindClear(copy);rows.appendChild(copy);update();find('select',copy).focus();
            if(index>=149) add.hidden=true;
        };
    }
    form.addEventListener('input',()=>{
        find('.co-summary h2').textContent='Day totals · '+find('[name="day"]').value;
        update();
    });
    update();
})();
</script>
