(() => {
    const root = document.querySelector('[data-evergrove-calculator]');
    if (!root) return;

    const tool = root.dataset.toolKey;
    const payload = document.querySelector('[data-calc-payload]');
    const submit = root.querySelector('[data-estimate]');
    const result = root.querySelector('[data-calc-result]');
    const note = root.querySelector('[data-calc-note]');
    const fields = root.querySelector('[data-service-fields]');
    const input = name => root.querySelector('[data-calc-input="' + name + '"]');
    const value = name => Number(input(name)?.value || 0);
    const money = amount => amount.toLocaleString('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 0 });
    const rates = JSON.parse(root.dataset.rates);
    const packages = Object.fromEntries(Object.entries(rates).map(([key, group]) => [
        key, group.options.map(item => ({ ...item, note: group.note })),
    ]));
    const saved = history.state?.evergrove?.[tool] || {};
    const service = input('service');

    function addField(key, label, options) {
        const wrapper = document.createElement('label');
        wrapper.className = 'block text-sm font-semibold';
        wrapper.textContent = label;
        const control = document.createElement(Array.isArray(options) ? 'select' : 'input');
        control.className = 'fb-input mt-2';
        control.required = true;
        control.dataset.calcInput = key;
        if (Array.isArray(options)) {
            options.forEach((name, index) => control.add(new Option(name, String(index))));
        } else {
            Object.assign(control, { type: 'number', step: 1, ...options });
        }
        wrapper.append(control);
        fields.append(wrapper);
    }

    function rebuild() {
        const job = service.value;
        fields.replaceChildren();
        if (packages[job]) {
            addField('plan', 'Choose a package', packages[job].map(item => item.name));
            if (job !== 'repair') addField('quantity', job === 'model' ? 'Products' : 'Packages', { min: 1, max: 50, value: 1 });
        } else if (job === 'website') {
            addField('scope', 'Where are you starting?', ['New website', 'Redesign an existing website', 'Manage an existing website']);
            addField('pages', 'Pages to build', { min: 1, max: 200, value: 5 });
            addField('care', 'How often do you need updates?', ['Monthly', 'Weekly', 'Seasonally', 'Help me decide']);
        } else if (job === 'software') {
            addField('template', 'Project type', ['Custom app', 'Portal or internal app', 'Automation']);
            addField('screens', 'Pages or primary screens', { min: 1, max: 200, value: 5 });
            addField('workflows', 'Custom workflows', { min: 0, max: 50, value: 0 });
            addField('integrations', 'Integrations', { min: 0, max: 50, value: 0 });
            addField('complexity', 'Data to move', ['None or a simple list', 'Several organized lists', 'Complex records']);
        } else if (job === 'enterprise') {
            addField('departments', 'Departments', { min: 1, max: 500, value: 1 });
        }
    }

    function calculate() {
        const job = service?.value;
        const inputs = {};
        const labels = {};
        if (input('scope')) {
            const pages = input('pages');
            pages.disabled = value('scope') === 2;
            pages.closest('label').hidden = pages.disabled;
        }
        let valid = true;
        root.querySelectorAll('[data-calc-input]:enabled').forEach(control => {
            const key = control.dataset.calcInput;
            inputs[key] = control.value;
            if (control.selectedOptions) labels[key] = control.selectedOptions[0]?.text;
            const error = control.parentElement.querySelector('[data-field-error]');
            error?.remove();
            control.removeAttribute('aria-describedby');
            control.removeAttribute('aria-invalid');
            if (control.validity.valid) return;
            valid = false;
            if (control === service) return;
            const hint = document.createElement('span');
            hint.id = 'error-' + key;
            hint.dataset.fieldError = '';
            hint.className = 'block mt-2 text-sm text-red-700';
            hint.textContent = control.validationMessage;
            control.setAttribute('aria-describedby', hint.id);
            control.setAttribute('aria-invalid', 'true');
            control.after(hint);
        });
        history.replaceState({ ...history.state, evergrove: { [tool]: inputs } }, '');
        payload.value = '';
        submit.disabled = !valid;
        if (!valid) {
            result.textContent = job === '' ? 'Choose a service' : 'Check your entries';
            note.textContent = job === '' ? 'See your estimate before sharing contact details.' : 'Correct the fields above to continue.';
            return;
        }
        let low = null, high = null, price = '', detail = '', setup = null;
        if (!service) {
            const weekly = tool === 'ai_roi' ? value('hours') : value('handoffs') * value('minutes') / 60;
            const hours = weekly * value('percent') / 100;
            if (hours > 10000) {
                result.textContent = 'Check the weekly workload';
                note.textContent = 'This exceeds 10,000 hours saved per week. Check the units or estimate a smaller team.';
                submit.disabled = true;
                return;
            }
            const monthly = hours * value('hourly') * 52 / 12 - value('cost');
            setup = value('setup');
            const annual = monthly * 12 - setup;
            low = high = tool === 'ai_roi' ? monthly : annual;
            detail = (hours > 168 ? 'Check that these are team totals. ' : '') + hours.toFixed(1) + ' hours saved per week. ' +
                (tool === 'ai_roi' ? money(annual) + ' for year one after setup.' : money(monthly) + ' per month before setup.');
        } else if (packages[job]) {
            const item = packages[job][value('plan')];
            low = high = item.amount * (value('quantity') || 1);
            price = (item.from ? 'From ' : '') + money(low);
            detail = item.name + '. ' + item.description + ' ' + item.note;
        } else if (job === 'website') {
            if (value('scope') === 2) price = 'Custom quote';
            else low = 1800 + value('pages') * 350;
            detail = (low ? 'One-time build estimate. ' : '') + 'John will quote ongoing management separately based on your site and updates.';
        } else if (job === 'software') {
            const base = 1800 + value('screens') * 350 + value('workflows') * 950 + value('integrations') * 1250;
            low = base * [1, 1.25, 1.6][value('complexity')];
            detail = 'One-time build estimate. Hosting, support and third-party costs are separate.';
        } else {
            const count = value('departments');
            const rate = job === 'everbranch' ? [499, 299] : count === 1 ? [3000, 1000] : count === 3 ? [7000, 2500] : null;
            if (rate) {
                [setup, low] = rate;
                high = low;
                price = money(low) + ' / month';
                detail = money(setup) + ' one-time setup. ' + (job === 'enterprise' ?
                    'Illustrative total for all selected departments at full activation. Migration and integration are scoped separately.' :
                    'First month including setup is $798. Additional text, email, and AI usage fees may apply.');
            } else {
                price = 'Custom quote';
                detail = 'Ask John to scope your departments, devices and migration together.';
            }
        }
        if (low !== null && high === null) high = low * 1.65;
        result.textContent = price || (low === high ? money(low) : money(low) + ' – ' + money(high));
        note.textContent = detail;
        submit.dataset.contact = job || 'software';
        payload.value = JSON.stringify({ tool, inputs, labels, price: result.textContent, setup,
            low: low === null ? null : Math.round(low), high: high === null ? null : Math.round(high), note: detail });
    }

    if (service) {
        const selected = new URLSearchParams(location.search).get('service');
        service.value = saved.service || (['website', 'software'].includes(selected) ? selected : '');
        rebuild();
    }
    for (const [key, raw] of Object.entries(saved)) {
        const control = input(key);
        if (control) control.value = raw;
    }
    root.addEventListener('input', event => {
        if (event.target === service) rebuild();
        if (event.target === input('template')) {
            const preset = [[5, 0, 0], [6, 2, 1], [1, 1, 1]][value('template')];
            ['screens', 'workflows', 'integrations'].forEach((key, index) => input(key).value = preset[index]);
        }
        calculate();
    });
    calculate();
})();
