import {clean, makerWord} from './past-makers.js?v=2'

export function archiveFilter(query, place) {
    const location = clean(place).split(' ')
    const terms = clean(query).split(' ').filter(Boolean)
    // A town or event can be combined with a remembered product, e.g. "Greer candles".
    const words = terms.filter(word => !location.some(part => part.startsWith(word)))
    if (!words.length) return null
    return text => words.every(word => makerWord(text, word))
}

function archive(root) {
    const search = root.querySelector('input')
    const status = root.querySelector('.archive-status')
    const empty = root.querySelector('.past-none')
    const topics = [...root.querySelectorAll('.archive-picks button')]
    const groups = [...root.querySelectorAll('.archive-event')].map(node => {
        const head = node.querySelector('.archive-header')
        const place = [head.querySelector('strong').textContent, head.querySelector('small').textContent,
            node.dataset.place].join(' ')
        const makers = JSON.parse(node.querySelector('script').textContent).map(([key, name, sub, detail]) => ({
            name, sub, text: clean([name, sub, detail].join(' ')), href: head.href.split('#')[0] + '#past-' + key,
        }))
        return {node, place, makers, list: node.querySelector('.archive-matches'), tally: node.querySelector('.archive-tally')}
    })
    function draw() {
        let records = 0, events = 0
        const query = search.value.trim()
        for (const button of topics) button.setAttribute('aria-pressed', String(button.textContent === query))
        for (const {node, place, makers, list, tally} of groups) {
            const test = archiveFilter(query, place)
            const matches = test ? makers.filter(row => test(row.text)) : makers
            node.hidden = !matches.length
            list.replaceChildren()
            list.hidden = !test || !matches.length
            if (node.hidden) continue
            events++
            records += matches.length
            tally.textContent = matches.length + (matches.length === 1 ? ' maker' : ' makers')
            if (!test) continue
            for (const row of matches) {
                const item = document.createElement('a')
                item.href = row.href
                item.textContent = row.name
                if (row.sub && !clean(query).includes(clean(row.sub))) {
                    const sub = document.createElement('small')
                    sub.textContent = row.sub
                    item.append(sub)
                }
                list.append(item)
            }
        }
        status.textContent = !records ? '' : records.toLocaleString() + (records === 1 ? ' listing at ' : ' listings at ')
            + events + (events === 1 ? ' market' : ' markets')
        empty.hidden = records !== 0
    }
    for (const button of topics) button.addEventListener('click', () => {
        search.value = search.value === button.textContent ? '' : button.textContent
        draw()
    })
    empty.querySelector('button').addEventListener('click', () => { search.value = ''; draw(); search.focus() })
    search.addEventListener('input', draw)
    window.addEventListener('pageshow', draw)
    root.querySelector('.archive-search').hidden = false
    draw()
}
if (typeof document !== 'undefined') document.querySelectorAll('[data-maker-archive] .archive-search')
    .forEach(search => archive(search.closest('[data-maker-archive]')))
