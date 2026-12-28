@push('scripts')
<script>
(() => {
    // Keep only unfinished choices and measurements on this tab. Postal details, inventory,
    // approvals, banking details and customer data must never be replayed from storage.
    const fields = new Set(['path','method','processing_days','hours','length','width','height','weight','capacity','ship','fragile','separate','alternative','missed_shipping']);
    document.querySelectorAll('form[data-path-choice],.delivery form').forEach(form => {
        const action = form.querySelector('[name=action]')?.value;
        if (!form.hasAttribute('data-path-choice') && !['methods','box','variant'].includes(action)) return;
        const revision = form.querySelector('[name=revision]')?.value;
        if (!revision) return;
        const key = ['mm-setup', @json($maker->id), revision, action, form.elements.listing?.value, action === 'box' ? form.elements.package?.value : null].join('/');
        const controls = [...form.elements].filter(field => fields.has(field.name) || (field.name === 'package' && action === 'variant'));
        // The cutoff is a pair. A partial edit must never replace the shop's saved policy.
        const days = form.elements.order_days_before;
        const time = form.elements.order_time;
        const validCutoff = data => action === 'methods' && days && time &&
            ['pickup','both'].includes(form.elements.method?.value) &&
            typeof data.order_days_before === 'string' && /^(?:[1-9]|[1-8]\d|90)$/.test(data.order_days_before) &&
            typeof data.order_time === 'string' && /^(?:[01]\d|2[0-3]):[0-5]\d$/.test(data.order_time);
        try {
            const saved = JSON.parse(sessionStorage.getItem(key) || '{}');
            for (const field of controls) {
                if (typeof saved[field.name] !== 'string') continue;
                if (field.type === 'checkbox') field.checked = saved[field.name] === '1';
                else if (field.type === 'radio') field.checked = field.value === saved[field.name];
                else field.value = saved[field.name];
            }
            if (Object.keys(saved).length) form.dispatchEvent(new Event('change', {bubbles:true}));
            if (validCutoff(saved)) {
                days.value = saved.order_days_before;
                time.value = saved.order_time;
                time.dispatchEvent(new Event('input'));
            }
        } catch {}
        const remember = () => {
            const data = Object.fromEntries(controls.filter(field => field.type !== 'radio' || field.checked).map(field => [field.name,field.type === 'checkbox' ? (field.checked ? '1' : '0') : field.value]));
            const cutoff = {order_days_before: days?.value, order_time: time?.value};
            if (validCutoff(cutoff)) Object.assign(data, cutoff);
            try { sessionStorage.setItem(key, JSON.stringify(data)); } catch {}
        };
        form.addEventListener('input', remember);
        form.addEventListener('change', remember);
        form.addEventListener('submit', () => { try { sessionStorage.removeItem(key); } catch {} });
    });
})();
</script>
@endpush
