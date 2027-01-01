// Lay out show dates and confirmed setup windows in the same row, even at a month boundary.
export function eventTracks(row, week, entries, {add, range, chooseEvent}) {
    const last = add(week,6);
    const column = day => Math.max(0,Math.min(6,(Date.parse(day)-Date.parse(week))/86400000));
    const spans = entries.flatMap(item => item.eligible.map(day => ({
        item, day, first:day.setup?.day || day.start,
    }))).filter(({first,day}) => first <= last && day.end >= week);
    spans.sort((a,b) => a.first.localeCompare(b.first) || b.day.end.localeCompare(a.day.end)
        || a.item.name.localeCompare(b.item.name));
    const occupied = [];
    for (const {item,day,first} of spans) {
        let lane = occupied.findIndex(end => end < first);
        if (lane < 0) lane = occupied.length;
        occupied[lane] = day.end;
        function segment(start, end, setup) {
            if (start > last || end < week) return;
            const label = document.createElement('button');
            label.type = 'button';
            label.className = 'ed-track' + (setup ? ' ed-setup' : '');
            label.style.gridColumn = (column(start)+1) + ' / ' + (column(end)+2);
            label.style.gridRow = String(lane+2);
            label.dataset.place = item.place.split(', ').at(-1).split(' ')[0];
            label.dataset.tone = String([...item.card.dataset.key].reduce((n,c) => n+c.charCodeAt(0),0) % 5);
            label.dataset.show = item.card.dataset.key;
            label.dataset.tentative = day.tentative ? 'yes' : 'no';
            const going = item.going.has(day.start);
            label.classList.toggle('is-going',going);
            label.classList.toggle('is-considering',!going && item.saves.has(day.start));
            label.classList.toggle('is-clashing',!!day.conflict && (going || item.saves.has(day.start)));
            label.classList.toggle('is-continued',start<week);
            label.classList.toggle('is-longer',end>last);
            const title = (setup ? 'Setup · ' : '') + item.name + ' · ' + item.place + ' · ' + range(start,end,true);
            label.title = title + (setup ? ' · ' + day.setup.note : '') + (day.estimate ? ' · Estimated date' : day.tentative ? ' · Tentative' : '');
            label.setAttribute('aria-label', label.title + (going ? ' · Going' : ''));
            const copy = document.createElement('span');
            copy.textContent = (going ? '✓ ' : item.saves.has(day.start) ? '♥ ' : '') + (setup ?
                (day.setup.optional ? 'Setup option' : 'Setup') : (item.card.dataset.short || item.name));
            label.append(copy);
            if (item.card.dataset.initials && !setup) label.dataset.initials = item.card.dataset.initials;
            if (!setup && column(end)-column(start) >= 2) {
                const town=document.createElement('small');
                town.textContent=item.place;
                label.append(town);
            }
            label.onclick = () => chooseEvent(item,day,label);
            row.append(label);
        }
        if (first < day.start) segment(first,add(day.start,-1),true);
        segment(day.start,day.end,false);
    }
    row.style.setProperty('--lanes',String(occupied.length));
}
