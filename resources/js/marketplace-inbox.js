import '../css/marketplace-inbox.css';

const desk = document.querySelector('[data-inbox]');
if (desk) {
    const rail = desk.querySelector('.inbox-rail');
    const find = rail.querySelector('[type=search]');
    const filters = rail.querySelector('.ib-filters');
    const choices = [...rail.querySelectorAll('[data-inbox-filter]')];
    const rows = [...rail.querySelectorAll('[data-inbox-row]')];
    const blank = rail.querySelector('[data-no-results]');
    let selected = 'All';
    if (find) {
        find.parentElement.hidden = false;
        if (filters) filters.hidden = false;
        function filter() {
            const words = find.value.trim().toLocaleLowerCase().split(/\s+/);
            for (const row of rows) {
                const match = selected === 'All' || selected === row.dataset.inboxRow || (selected === 'Unread' && +row.dataset.unread > 0);
                const text = row.innerText || row.textContent;
                row.hidden = !match || !words.every(word => text.toLocaleLowerCase().includes(word));
            }
            for (const choice of choices) choice.setAttribute('aria-pressed', String(selected === choice.dataset.inboxFilter));
            for (const context of rail.querySelectorAll('.inbox-stream > :is(h2,details)')) context.hidden = !!find.value || selected !== 'All';
            blank.hidden = rows.some(row => !row.hidden);
            rail.querySelector('.inbox-stream').scrollTop = 0;
        }
        find.addEventListener('input', filter);
        for (const button of choices) button.addEventListener('click', () => { selected = button.dataset.inboxFilter; filter(); });
        blank.querySelector('button').addEventListener('click', () => { selected = 'All'; find.value = ''; filter(); find.focus(); });
    }
    const chosen = rail.querySelector('a[aria-current]');
    if (chosen) {
        const list = rail.querySelector('.inbox-stream');
        const distance = chosen.getBoundingClientRect().top - list.getBoundingClientRect().top;
        if (distance + chosen.offsetHeight > list.clientHeight) list.scrollTop = distance - 8;
    }
    const history = desk.querySelector('.chat-scroll');
    if (history && !history.querySelector('.chat-focused,:target') && !location.hash) {
        // A normal visit starts at the most recent message. Alert and product links keep their target.
        const end = () => { history.scrollTop = history.scrollHeight; };
        end();
        window.addEventListener('load', end, {once:true});
    }
    const emoji = desk.querySelector('.inbox-emoji');
    const pop = desk.querySelector('#inbox-reactions');
    const field = emoji?.form?.querySelector('[name=body]');
    if (field && pop?.showPopover) {
        emoji.hidden = false;
        pop.addEventListener('click', e => {
            const button = e.target.closest('button');
            if (!button) return;
            const text = button.textContent;
            const size = field.value.length - field.selectionEnd + field.selectionStart + text.length;
            if (size <= field.maxLength) {
                field.setRangeText(text,field.selectionStart,field.selectionEnd,'end');
                field.dispatchEvent(new Event('input',{bubbles:true}));
            }
            pop.hidePopover();
            field.focus();
        });
    }
}
