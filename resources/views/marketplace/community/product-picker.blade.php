<dialog class="studio-picker" aria-labelledby="studio-picker-title" data-product-picker>
    <header>
        <h2 id="studio-picker-title">Link a product</h2>
        <button class="studio-close" type="button" data-close aria-label="Close product picker">
            <svg aria-hidden="true" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>
        </button>
    </header>
    <input type="search" aria-label="Search products and options" placeholder="Search products and options" autocomplete="off" autofocus>
    <div class="studio-results" data-results></div>
    <p role="status" hidden>No matches. Try a different name.</p>
    <button class="studio-unlink" type="button" data-unlink>Remove product link</button>
</dialog>
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const dialog = document.querySelector('[data-product-picker]');
    const field = document.querySelector('[data-pick-product]');
    if (!dialog?.showModal || !field) return;
    const select = field.form.elements.product;
    const results = dialog.querySelector('[data-results]');
    const search = dialog.querySelector('[type=search]');
    const empty = dialog.querySelector('[role=status]');
    const unlink = dialog.querySelector('[data-unlink]');
    function product(target, option) {
        target.replaceChildren();
        if (option.dataset.photo) {
            const photo = new Image(48,48);
            photo.loading = 'lazy';
            photo.alt = '';
            photo.referrerPolicy = 'no-referrer';
            photo.src = option.dataset.photo;
            target.append(photo);
        }
        const name = document.createElement('span');
        name.textContent = option.text;
        const detail = document.createElement('b');
        detail.textContent = [option.dataset.price,option.dataset.source].filter(Boolean).join(' · ');
        name.append(detail);
        target.append(name);
    }
    function display() {
        const current = select.selectedOptions[0];
        const label = field.querySelector('[data-choice-text]');
        field.classList.toggle('has-product', Boolean(select.value));
        if (select.value) product(label,current);
        else label.textContent = 'No product';
        unlink.hidden = !select.value;
    }
    function choose(value) {
        select.value = value;
        select.dispatchEvent(new Event('change',{bubbles:true}));
        dialog.close();
        field.focus({preventScroll:true});
    }
    function filter() {
        const words = search.value.toLowerCase().trim().split(/\s+/);
        let count = 0;
        for (const row of results.children) {
            const text = row.textContent.toLowerCase();
            row.hidden = !words.every(word=>text.includes(word));
            if (!row.hidden) count++;
        }
        empty.hidden = count>0;
        results.scrollTop = 0;
    }
    field.addEventListener('click', () => {
        if (!results.childElementCount) {
            for (const option of select.options) {
                if (!option.value) continue;
                const row = document.createElement('button');
                row.type = 'button';
                row.value = option.value;
                product(row,option);
                results.append(row);
            }
        }
        for (const row of results.children) row.setAttribute('aria-pressed',String(row.value===select.value));
        search.value = '';
        filter();
        dialog.showModal();
        results.querySelector('[aria-pressed=true]')?.scrollIntoView({block:'nearest'});
    });
    search.addEventListener('input',filter);
    results.addEventListener('click', event=>{
        const button = event.target.closest('button');
        if (button) choose(button.value);
    });
    unlink.addEventListener('click',()=>choose(''));
    dialog.querySelector('[data-close]').addEventListener('click',()=>dialog.close());
    select.addEventListener('change',display);
    window.addEventListener('pageshow',display);
    display();
    select.closest('[data-product-fallback]').hidden = true;
    field.hidden = false;
});
</script>
@endpush
