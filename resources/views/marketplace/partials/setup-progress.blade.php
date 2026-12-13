@push('scripts')
<script>
(() => {
    // Keep only unfinished choices and measurements on this tab. Postal details, inventory,
    // approvals, banking details and customer data must never be replayed from storage.
    const fields = new Set(['path','method','processing_days','hours','length','width','height','weight','capacity']);
    document.querySelectorAll('form[data-path-choice],.delivery form.sheet').forEach(form => {
        const action = form.querySelector('[name=action]')?.value;
        if (!form.hasAttribute('data-path-choice') && !['methods','box','variant'].includes(action)) return;
        const revision = form.querySelector('[name=revision]')?.value;
        if (!revision) return;
        const key = ['mm-setup', @json($maker->id), revision, action, form.elements.listing?.value, form.elements.package?.value].join('/');
        const controls = [...form.elements].filter(field => fields.has(field.name));
        try {
            const saved = JSON.parse(sessionStorage.getItem(key) || '{}');
            for (const field of controls) {
                if (typeof saved[field.name] !== 'string') continue;
                if (field.type === 'radio') field.checked = field.value === saved[field.name];
                else field.value = saved[field.name];
            }
            if (Object.keys(saved).length) form.dispatchEvent(new Event('change', {bubbles:true}));
        } catch {}
        form.addEventListener('input', () => {
            const data = Object.fromEntries(controls.filter(field => field.type !== 'radio' || field.checked).map(field => [field.name,field.value]));
            try { sessionStorage.setItem(key, JSON.stringify(data)); } catch {}
        });
        form.addEventListener('submit', () => { try { sessionStorage.removeItem(key); } catch {} });
    });
})();
</script>
@endpush
