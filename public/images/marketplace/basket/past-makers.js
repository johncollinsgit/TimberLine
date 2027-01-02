export const clean = value => value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f'’]/g, '')
    .replaceAll('&', ' and ')
    .replace(/[^a-z0-9]+/g, ' ').trim()

export function makerWord(text, word) {
    if (/^(pottery|potter|ceramics?)$/.test(word)) return /potter|ceramic|clayworks/.test(text)
    if (/^jewell?e?ry$/.test(word)) return /jewel/.test(text)
    if (word === 'woodwork') return /wood\s*work|woodcraft|woodturn/.test(text)
    if (word === 'honey') return /honey|bee farm/.test(text)
    return text.includes(word) || (word.length > 4 && word.endsWith('s') && text.includes(word.slice(0, -1)))
}

// Each term must match the maker or the same dated listing. Never mix booths across dates.
export function pastSearch(query, day) {
    const words = clean(query.toLowerCase().replace(/(?:\bbooth\s*#?|#)\s*(\d+)/g, ' booth$1 '))
        .split(' ').filter(Boolean)
    return (text, entries) => {
        const matches = word => {
            if (/^booth\d+$/.test(word)) return false
            if (/^\d+$/.test(word)) return words.length > 1 && text.replaceAll(' ', '').includes(words.join(''))
            return makerWord(text, word)
        }
        const missing = words.filter(word => !matches(word))
        if (!entries.length) return !day && !missing.length ? {} : null
        return entries.find(entry => (!day || entry.when === day) && missing.every(word => {
            if (/^(?:booth)?\d{1,3}$/.test(word)) return entry.numbers.includes(word.replace(/^booth/, ''))
            return entry.label.includes(word)
        }))
    }
}

function mount(root) {
    const search = root.querySelector('input')
    const select = root.querySelector('select')
    const count = root.querySelector('[data-past-count]')
    const empty = root.querySelector('.past-none')
    const more = root.querySelector('.past-more')
    const labels = new Map(Array.from(select?.options || [], item => [item.value, item.text]))
    if (!select) {
        const single = root.querySelector('[data-day]')
        if (single) labels.set(single.dataset.day, single.textContent.split(' · ')[0])
    }
    const months = new Intl.DateTimeFormat('en-US', {month: 'long', timeZone: 'UTC'})
    const dates = new Map([...labels].filter(([key]) => key).map(([key, label]) =>
        [key, clean(label + ' ' + months.format(new Date(key)) + ' ' + key)]))
    const rows = Array.from(root.querySelectorAll('.past-card'), node => {
        const match = node.querySelector('[data-past-match]')
        const days = Array.from(node.querySelectorAll('[data-day]'), span => ({
            when: span.dataset.day, numbers: span.dataset.booths?.split(',') || [],
            label: dates.get(span.dataset.day), span
        }))
        const name = node.querySelector('strong').textContent
        const sub = node.querySelector('.past-caption > span')?.textContent || ''
        const detail = node.querySelector('p')?.textContent || ''
        const text = clean([name, sub, detail].join(' '))
        const copy = node.querySelector('[data-past-link]')
        copy.hidden = false
        copy.addEventListener('click', async () => {
            const url = new URL(location.pathname, location.origin)
            url.hash = node.id + (match.dataset.date ? ':' + match.dataset.date : '')
            try {
                await navigator.clipboard.writeText(url.href)
                copy.textContent = 'Link copied'
                setTimeout(() => { copy.textContent = 'Copy link' }, 2500)
            } catch {
                const field = document.createElement('input')
                field.readOnly = true
                field.value = url.href
                field.setAttribute('aria-label', 'Link to this listing')
                copy.replaceWith(field)
                field.select()
            }
        })
        return {node, name, text, days, match}
    })
    const initial = root.querySelector('.past-compact') && !select ? 12 : 6
    let limit = initial
    function draw(reset = true) {
        if (reset) limit = initial
        const filter = pastSearch(search.value, select?.value)
        let found = 0
        for (const {node, text, days, match} of rows) {
            const listing = filter(text, days)
            if (listing) found++
            node.hidden = !listing || found > limit
            if (reset) node.open = false
            if (listing?.when && !node.hidden) {
                const {when, numbers} = listing
                match.dataset.date = select?.value || (!select || /\d/.test(search.value) ? when : '')
                match.textContent = labels.get(when) + (numbers.length ? ' · #' + numbers.join(', #') : '')
                for (const entry of days) entry.span.toggleAttribute('data-selected', entry.when === match.dataset.date)
            }
        }
        count.textContent = found + (found === 1 ? ' maker' : ' makers')
        more.hidden = found <= limit
        empty.hidden = found !== 0
    }
    function clear() {
        search.value = ''
        if (select) select.value = ''
    }
    function reveal() {
        const [hash, when] = location.hash.split(':')
        const row = rows.find(item => '#' + item.node.id === hash)
        if (!row) return
        search.value = row.name
        if (select) select.value = row.days.some(entry => entry.when === when) ? when : ''
        draw()
        row.node.open = true
        root.scrollIntoView({block: 'start'})
    }
    root.querySelector('.past-controls').hidden = false
    search.addEventListener('input', () => draw())
    select?.addEventListener('change', () => draw())
    empty.querySelector('button').addEventListener('click', () => { clear(); draw(); search.focus() })
    more.addEventListener('click', () => {
        const start = limit
        limit += 12
        draw(false)
        root.querySelectorAll('.past-card:not([hidden]) summary')[start]?.focus({preventScroll:true})
    })
    window.addEventListener('hashchange', reveal)
    draw()
    reveal()
}
if (typeof document !== 'undefined') document.querySelectorAll('[data-past-makers]').forEach(mount)
