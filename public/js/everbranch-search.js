/* Everbranch search v1. Shared by Teams and the standalone campus demo. No dependencies. */
(function (global) {
  'use strict';
  const textValue = value => value == null ? '' : typeof value === 'string' ? value : String(value);
  const normalize = value => textValue(value).normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ').trim().replace(/\s+/g, ' ');
  const words = value => normalize(value).split(' ').filter(Boolean);
  function parse(value) {
    const raw = String(value || '').trim().slice(0, 500), commandsOnly = raw.startsWith('>');
    const text = commandsOnly ? raw.slice(1).trim() : raw;
    const phrases = [...text.matchAll(/"([^"]+)"/g)].map(match => normalize(match[1])).filter(Boolean);
    const normalized = normalize(text.replace(/"([^"]+)"/g, '$1'));
    return { text: normalized, compactText: normalized.replace(/ /g, ''), terms: words(text), phrases, commandsOnly };
  }
  function distance(a, b, max) {
    a = [...a]; b = [...b];
    if (Math.abs(a.length - b.length) > max) return max + 1;
    let previous = Array.from({ length: b.length + 1 }, (_, i) => i), beforePrevious;
    for (let i = 1; i <= a.length; i++) {
      const row = [i];
      for (let j = 1; j <= b.length; j++) {
        row[j] = Math.min(row[j - 1] + 1, previous[j] + 1, previous[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
        if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) row[j] = Math.min(row[j], beforePrevious[j - 2] + 1);
      }
      beforePrevious = previous; previous = row;
    }
    return previous[b.length];
  }
  const prepared = new WeakMap();
  function prepare(document) {
    // Compare source strings before allocating a combined signature on every keystroke.
    // String conversion also observes in-place changes to non-string input values.
    const sourceTitle = textValue(document.title), sourceBody = textValue(document.body), sourceIdentifier = textValue(document.identifier), sourceId = textValue(document.id), sourceUpdated = textValue(document.updated_at), effectiveId = textValue(document.identifier || document.id || '');
    let cached = prepared.get(document);
    if (!cached || cached.sourceTitle !== sourceTitle || cached.sourceBody !== sourceBody || cached.sourceIdentifier !== sourceIdentifier || cached.sourceId !== sourceId || cached.sourceUpdated !== sourceUpdated || cached.effectiveId !== effectiveId) {
      const title = normalize(sourceTitle), body = normalize(sourceBody), id = normalize(document.identifier || document.id);
      const combined = title + ' ' + body;
      cached = { signature: [sourceTitle, sourceBody, sourceIdentifier, sourceId, sourceUpdated].join('\u0000'), sourceTitle, sourceBody, sourceIdentifier, sourceId, sourceUpdated, effectiveId, title, body, id, compactId: id.replace(/ /g, ''), combined, titleWords: title.split(' ').filter(Boolean), allWords: combined.split(' ').filter(Boolean), idWords: id.split(' ').filter(Boolean), updated: -(Date.parse(document.updated_at || '') || 0) };
      prepared.set(document, cached);
    }
    return cached;
  }
  function matchesWord(list, term, prefix) {
    for (let i = 0; i < list.length; i++) {
      const word = list[i];
      if (word === term || (prefix && word.startsWith(term))) return true;
    }
    return false;
  }
  function score(document, input) {
    const query = typeof input === 'string' ? parse(input) : input;
    if (query.commandsOnly && document.type !== 'command') return null;
    return scorePrepared(document, query, prepare(document));
  }
  function scorePrepared(document, query, fields) {
    const { title, compactId, combined, titleWords, allWords, idWords, updated } = fields;
    const compactQuery = query.compactText ?? query.text.replace(/ /g, '');
    if (compactQuery && compactId === compactQuery) return [0, 0, document.completed || document.archived ? 1 : 0, updated, String(document.id)];
    for (let i = 0; i < query.phrases.length; i++) {
      if (i in query.phrases && !combined.includes(query.phrases[i])) return null;
    }
    if (!query.terms.length) return [0, 0, 0, 0, String(document.id)];
    let typos = 0, bodyMatches = 0;
    for (let i = 0; i < query.terms.length; i++) {
      const term = query.terms[i], last = i === query.terms.length - 1;
      if (matchesWord(titleWords, term, last) || matchesWord(idWords, term, last) || (query.terms.length === 1 && compactId.startsWith(compactQuery))) continue;
      if (matchesWord(allWords, term, last)) { bodyMatches++; continue; }
      // Never fuzzy-match identifiers. Only natural-language fields participate.
      const length = [...term].length, allowed = length >= 9 ? 2 : length >= 5 ? 1 : 0;
      if (!allowed) return null;
      let best = allowed + 1, inTitle = false;
      for (const word of allWords) {
        const variants = last ? [word, ...[length - 1, length, length + 1].filter(n => n > 0 && n < [...word].length).map(n => [...word].slice(0, n).join(''))] : [word];
        const edit = Math.min(...variants.map(value => distance(term, value, allowed)));
        if (edit < best) { best = edit; inTitle = titleWords.includes(word); }
      }
      if (best > allowed) return null;
      typos += best; if (!inTitle) bodyMatches++;
    }
    const tier = compactId === compactQuery ? 0 : title === query.text ? 1 : title.startsWith(query.text) ? 2 : !bodyMatches ? 3 : 4;
    return [tier, typos, document.completed || document.archived ? 1 : 0, updated, String(document.id)];
  }
  const compare = (a, b) => { for (let i = 0; i < a.length; i++) { if (a[i] < b[i]) return -1; if (a[i] > b[i]) return 1; } return 0; };
  const labelFor = value => String(value || '').replace(/[_-]/g, ' ').replace(/^./, letter => letter.toUpperCase());
  const ranked = new WeakMap();
  const previousSearch = new WeakMap();
  function search(documents, input, filters = {}) {
    const query = parse(input), key = JSON.stringify(query), seen = new Set(), rows = [];
    const previous = previousSearch.get(documents);
    let unchanged = Boolean(previous);
    for (let i = 0; i < documents.length; i++) {
      if (!(i in documents)) continue;
      const doc = documents[i];
      if (seen.has(doc.id)) continue;
      seen.add(doc.id);
      if ((filters.type && doc.type !== filters.type) || (filters.project && !(doc.projects || []).includes(filters.project)) || (filters.person && !(doc.people || []).includes(filters.person)) || (filters.state === 'active' && (doc.completed || doc.archived)) || (filters.state === 'closed' && !(doc.completed || doc.archived))) continue;
      if (query.commandsOnly && doc.type !== 'command') continue;
      const fields = prepare(doc), closed = Boolean(doc.completed || doc.archived);
      let entry = ranked.get(doc);
      // One private rank per document avoids repeated allocations for an unchanged
      // query. Source conversion, state/type and every filter remain checked live.
      if (!entry || entry.fields !== fields || entry.key !== key || entry.type !== doc.type || entry.closed !== closed) {
        entry = { fields, key, type: doc.type, closed, rank: scorePrepared(doc, query, fields) };
        ranked.set(doc, entry);
      }
      const rank = entry.rank;
      if (rank) {
        const prior = previous?.input[rows.length];
        if (prior && prior.document === doc && prior.entry === entry) rows.push(prior);
        else { unchanged = false; rows.push({ document: doc, entry, rank }); }
      }
    }
    // Reuse ordering only after scanning every current document and filter.
    // Return a fresh array so callers cannot mutate the private cached ordering.
    if (unchanged && rows.length === previous.input.length) return previous.sorted.map(row => row.document);
    const sorted = rows.slice();
    // Search ranks have four numeric components followed by a lexical stable ID.
    sorted.sort((a, b) => a.rank[0] - b.rank[0] || a.rank[1] - b.rank[1] || a.rank[2] - b.rank[2] || a.rank[3] - b.rank[3] || (a.rank[4] < b.rank[4] ? -1 : a.rank[4] > b.rank[4] ? 1 : 0));
    previousSearch.set(documents, { input: rows, sorted });
    return sorted.map(row => row.document);
  }
  function element(tag, text, className) { const node = document.createElement(tag); if (text != null) node.textContent = text; if (className) node.className = className; return node; }
  function highlight(node, text, input) {
    node.replaceChildren();
    const terms = parse(input).terms, source = String(text || '');
    // Render plain text nodes and marks only, including untrusted source content.
    for (const token of source.split(/(\s+)/)) {
      const normalized = normalize(token);
      node.append(normalized && terms.some(term => normalized.includes(term)) ? element('mark', token) : document.createTextNode(token));
    }
  }
  function palette(options) {
    const host = options.host, returnTarget = () => options.returnFocus?.() || input;
    host.classList.add('eb-search');
    const form = element('form'), label = element('label', 'Search workspace or run a command', 'eb-sr'), input = element('input'), shortcut = element('kbd', /Mac|iPhone|iPad/.test(global.navigator?.platform || '') ? '⌘ K' : 'Ctrl K');
    const uid = options.id || 'eb-global';
    input.id = uid + '-query'; label.htmlFor = input.id;
    input.type = 'search'; input.maxLength = 500; input.placeholder = 'Search workspace or run a command…'; input.autocomplete = 'off'; input.spellcheck = false;
    input.setAttribute('role', 'combobox'); input.setAttribute('aria-autocomplete', 'list'); input.setAttribute('aria-expanded', 'false'); input.setAttribute('aria-controls', uid + '-list'); input.setAttribute('aria-haspopup', 'listbox');
    form.setAttribute('role', 'search'); form.append(label, input, shortcut);
    const panel = element('section', null, 'eb-search-panel'), head = element('div', null, 'eb-search-head'), heading = element('strong', 'Search workspace'), close = element('button', 'Close', 'eb-search-close');
    close.type = 'button'; close.setAttribute('aria-label', 'Close workspace search');
    head.append(heading, close);
    const filters = element('div', null, 'eb-search-filters'), selects = {};
    const filterToggle = options.collapsibleFilters ? element('button', 'Filters', 'eb-search-filter-toggle') : null;
    filters.id = uid + '-filters';
    function setFiltersOpen(open) {
      if (!filterToggle) return;
      filters.hidden = !open; filterToggle.setAttribute('aria-expanded', String(open));
    }
    function updateFilterLabel() {
      if (!filterToggle) return;
      const count = Object.values(selects).filter(select => select.value).length;
      const label = count ? `Filters (${count})` : 'Filters';
      // WebKit drops an in-flight click if its text node is replaced.
      if (filterToggle.textContent !== label) filterToggle.textContent = label;
    }
    if (filterToggle) {
      filterToggle.type = 'button'; filterToggle.setAttribute('aria-controls', filters.id);
      // Safari does not focus mouse-clicked buttons. Keep search focus while
      // revealing filters so focusout cannot close the panel before the click.
      filterToggle.onmousedown = event => event.preventDefault();
      filterToggle.onclick = () => setFiltersOpen(filters.hidden);
      head.insertBefore(filterToggle, close); setFiltersOpen(false);
    }
    for (const [key, title, items] of [['type', 'All types', []], ['project', 'All projects / areas', []], ['person', 'Anyone', []], ['state', 'All work', [{ id: 'active', title: 'Active work' }, { id: 'closed', title: 'Completed / archived' }]]]) {
      if (options.filterKeys && !options.filterKeys.includes(key)) continue;
      const select = element('select'); select.setAttribute('aria-label', title); select.append(new Option(title, ''));
      for (const item of items) select.append(new Option(item.title, item.id));
      select.onchange = () => { updateFilterLabel(); run(); }; selects[key] = select; filters.append(select);
    }
    if (!Object.keys(selects).length) filters.hidden = true;
    const status = element('p', '', 'eb-search-status'); status.setAttribute('role', 'status'); status.setAttribute('aria-live', 'polite');
    const list = element('div', null, 'eb-search-list'); list.id = uid + '-list'; list.setAttribute('role', 'listbox'); list.setAttribute('aria-label', 'Workspace search results');
    const more = element('button', 'View all results', 'eb-search-more'); more.type = 'button'; more.onmousedown = event => event.preventDefault();
    const footer = element('div', '↑ ↓ Navigate   ↵ Open   Esc Close   > Commands', 'eb-search-footer');
    panel.append(head, filters, status, list, more, footer); panel.hidden = true; host.replaceChildren(form, panel);
    let serial = 0, controller, timer, rows = [], active = -1, cursor = null, expanded = false, scope = '', recent = [], opened = false, composing = false, bodyOverflow;
    const optionState = new WeakMap();
    const rowIdentity = row => JSON.stringify([scope, row.id, row.type, row.target?.kind, row.target?.area, row.target?.id, row.target?.url]);
    const selectedFilters = () => Object.fromEntries(Object.entries(selects).map(([key, select]) => [key, select.value]));
    const recentKey = () => 'everbranch-search-v1:' + scope;
    function changeScope(next) {
      if (scope === next) return;
      serial++; controller?.abort(); closePanel(false); scope = next; input.value = ''; recent = []; rows = []; list.replaceChildren();
      Object.values(selects).forEach(select => { select.value = ''; });
      updateFilterLabel(); setFiltersOpen(false);
      try { const stored = JSON.parse(sessionStorage.getItem(recentKey()) || '[]'); recent = Array.isArray(stored) ? stored.filter(id => typeof id === 'string').slice(0, 8) : []; } catch { /* Session storage is optional. */ }
    }
    function choose(index) { active = index; [...list.children].forEach((node, i) => node.setAttribute('aria-selected', String(i === active))); if (active >= 0 && list.children[active]) { input.setAttribute('aria-activedescendant', list.children[active].id); list.children[active].scrollIntoView({ block: 'nearest' }); } else input.removeAttribute('aria-activedescendant'); }
    function closePanel(focus = true) { opened = false; panel.hidden = true; setFiltersOpen(false); input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); host.removeAttribute('role'); host.removeAttribute('aria-modal'); if (bodyOverflow !== undefined) { document.body.style.overflow = bodyOverflow; bodyOverflow = undefined; } serial++; controller?.abort(); clearTimeout(timer); if (focus) { input.onfocus = null; returnTarget()?.focus({ preventScroll: true }); input.onfocus = () => { if (!opened) show(); }; } }
    function expand() {
      opened = true; panel.hidden = false; input.setAttribute('aria-expanded', 'true');
      if (global.matchMedia?.('(max-width: 650px)').matches) { host.setAttribute('role', 'dialog'); host.setAttribute('aria-modal', 'true'); host.setAttribute('aria-label', 'Search workspace'); if (bodyOverflow === undefined) bodyOverflow = document.body.style.overflow; document.body.style.overflow = 'hidden'; }
    }
    function show() { if (options.available?.() === false) return; options.beforeOpen?.(); expand(); run(); }
    async function activate(index) {
      const row = rows[index]; if (!row || !opened || options.available?.() === false) return;
      const currentScope = scope, ticket = serial;
      try {
        const accepted = await options.open(row, () => opened && scope === currentScope && ticket === serial && options.available?.() !== false);
        if (scope !== currentScope || ticket !== serial || accepted === false) return;
        if (row.type !== 'command' && options.remember?.(row) !== false) { recent = [row.id, ...recent.filter(id => id !== row.id)].slice(0, 8); try { sessionStorage.setItem(recentKey(), JSON.stringify(recent)); } catch { /* Optional. */ } }
        closePanel(false);
      } catch (error) { status.textContent = error.message || 'This item could not be opened. Search again.'; }
    }
    function facets(data) {
      for (const key of ['type', 'project', 'person']) {
        if (!data?.[key] || !selects[key]) continue;
        const select = selects[key], value = select.value;
        const previousLabel = select.selectedOptions[0]?.textContent;
        select.replaceChildren(select.options[0]);
        for (const item of data[key]) select.append(new Option(key === 'type' ? labelFor(item.title) : item.title, item.id));
        if (key === 'type' && value && ![...select.options].some(option => option.value === value)) select.append(new Option(previousLabel || labelFor(value), value));
        select.value = value; if (select.value !== value) select.value = '';
      }
      updateFilterLabel();
    }
    function paint(result, append, preserveSelection = false) {
      const previousActive = active, selectedKey = preserveSelection && rows[active] ? rowIdentity(rows[active]) : null;
      rows = append ? [...new Map([...rows, ...(result.items || [])].map(row => [row.id, row])).values()] : (result.items || []);
      cursor = result.next_cursor || null; facets(result.facets);
      // Keep an unchanged result and its descendants connected while the apps
      // stage arrives between pointerdown and pointerup. Replacing the option
      // here discards the browser's pending click before it can be revalidated.
      const existing = new Map([...list.children].map(node => [optionState.get(node)?.key, node])), retained = new Set();
      const ticket = serial, currentScope = scope, currentQuery = input.value;
      active = -1; input.removeAttribute('aria-activedescendant');
      for (const [i, row] of rows.entries()) {
        const key = rowIdentity(row), signature = JSON.stringify([currentQuery, row.type, row.title, row.context, row.status, row.source, row.synced_at, row.snippet, row.body]);
        let option = existing.get(key);
        if (!option || optionState.get(option)?.signature !== signature) {
          option = element('div', null, 'eb-search-option'); option.setAttribute('role', 'option'); option.setAttribute('aria-selected', 'false');
          const badge = element('span', row.type === 'command' ? '⌘' : ({ task: '✓', project: '▦', file: '▤', person: '◉', request: '◇', job: '⚒' }[row.type] || '◈'), 'eb-search-icon'); badge.setAttribute('aria-hidden', 'true');
          const text = element('div', null, 'eb-search-copy'), title = element('strong'); highlight(title, row.title, currentQuery);
          const context = element('small', [labelFor(row.type), row.context, labelFor(row.status), row.source, row.synced_at ? 'Synced ' + new Date(row.synced_at).toLocaleString() : ''].filter(Boolean).join(' · '));
          text.append(title, context);
          if (row.snippet || row.body) { const snippet = element('span', null, 'eb-search-snippet'); highlight(snippet, row.snippet || row.body.slice(0, 180), currentQuery); text.append(snippet); }
          option.append(badge, text); optionState.set(option, { key, signature });
        }
        option.id = uid + '-result-' + i;
        const currentIndex = () => opened && scope === currentScope && serial === ticket && input.value === currentQuery && option.parentNode === list && options.available?.() !== false ? rows.findIndex(item => rowIdentity(item) === key) : -1;
        option.onpointermove = () => { const index = currentIndex(); if (index >= 0) choose(index); };
        option.onmousedown = event => event.preventDefault();
        option.onclick = () => { const index = currentIndex(); if (index >= 0) activate(index); };
        if (list.children[i] !== option) list.insertBefore(option, list.children[i] || null);
        retained.add(option);
      }
      for (const node of [...list.children]) if (!retained.has(node)) node.remove();
      if (rows.length) { const selected = selectedKey ? rows.findIndex(row => rowIdentity(row) === selectedKey) : -1; choose(selected >= 0 ? selected : append ? Math.max(0, previousActive) : 0); }
      status.textContent = rows.length ? (input.value.trim() ? rows.length + (rows.length === 1 ? ' result' : ' results') : 'Recent items and commands') + (cursor ? ' · More available' : '') : result.partial_notice ? '' : 'No results. Try fewer words or clear a filter.';
      if (result.partial_notice) status.textContent += (status.textContent ? ' · ' : '') + result.partial_notice;
      const returnToInput = document.activeElement === more && !cursor;
      more.hidden = !cursor; more.textContent = expanded ? 'Load more results' : 'View all results'; more.disabled = false;
      if (returnToInput) input.focus({ preventScroll: true });
    }
    async function run(append = false) {
      clearTimeout(timer); if (!opened || options.available?.() === false) return;
      const ticket = ++serial, currentScope = scope; controller?.abort(); controller = new AbortController();
      if (!append) { expanded = false; cursor = null; rows = []; list.replaceChildren(); input.removeAttribute('aria-activedescendant'); }
      status.textContent = 'Searching…'; more.disabled = true;
      try {
        let progressed = false;
        const result = await options.search({ q: input.value, filters: selectedFilters(), cursor: append ? cursor : null, limit: append ? 25 : 8, recent, signal: controller.signal, onProgress: partial => {
          if (ticket !== serial || currentScope !== scope || !opened) return false;
          paint(partial, append, progressed); progressed = true;
          status.textContent = (rows.length ? rows.length + (rows.length === 1 ? ' result · ' : ' results · ') : '') + 'Searching other apps…';
          return true;
        } });
        if (ticket !== serial || currentScope !== scope || !opened) return;
        paint(result, append, progressed);
      } catch (error) {
        if (ticket !== serial || error.name === 'AbortError') return;
        list.replaceChildren(); rows = []; cursor = null; more.hidden = true; status.textContent = error.message || 'Search is unavailable. Try again.';
      }
    }
    form.onsubmit = event => { event.preventDefault(); if (!opened) show(); else if (active >= 0) activate(active); else if (rows.length) activate(0); else run(); };
    input.onfocus = () => { if (!opened) show(); };
    input.addEventListener('compositionstart', () => { composing = true; }); input.addEventListener('compositionend', () => { composing = false; run(); });
    input.oninput = () => { serial++; controller?.abort(); rows = []; list.replaceChildren(); input.removeAttribute('aria-activedescendant'); cursor = null; more.hidden = true; status.textContent = 'Searching…'; if (!opened) expand(); clearTimeout(timer); if (!composing) timer = setTimeout(() => run(), options.inputDelay ?? 100); };
    host.addEventListener('keydown', event => {
      if (event.isComposing) return;
      if (event.key === 'Escape' && opened) { event.preventDefault(); event.stopPropagation(); closePanel(); }
      if (event.target === input && ['ArrowDown', 'ArrowUp'].includes(event.key)) { event.preventDefault(); if (!opened) show(); else choose(Math.max(0, Math.min(rows.length - 1, active + (event.key === 'ArrowDown' ? 1 : -1)))); }
      if (event.key === 'Tab' && opened && global.matchMedia?.('(max-width: 650px)').matches) {
        const controls = [input, ...(filterToggle ? [filterToggle] : []), close, ...(!filters.hidden ? Object.values(selects) : []), ...(!more.hidden ? [more] : [])]; const index = controls.indexOf(document.activeElement);
        if (event.shiftKey && index === 0) { event.preventDefault(); controls.at(-1).focus(); } else if (!event.shiftKey && index === controls.length - 1) { event.preventDefault(); input.focus(); }
      }
    });
    const outside = event => { if (opened && !host.contains(event.target)) closePanel(false); };
    const shortcutHandler = event => { if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k' && options.available?.() !== false) { if (document.querySelector('dialog[open]') && !host.closest('dialog')) return; event.preventDefault(); event.stopImmediatePropagation(); input.focus(); show(); } };
    document.addEventListener('pointerdown', outside); document.addEventListener('keydown', shortcutHandler, true);
    host.addEventListener('focusout', () => { setTimeout(() => { if (opened && !host.contains(document.activeElement)) closePanel(false); }, 0); });
    close.onclick = () => closePanel(); more.onclick = () => { expanded = true; input.focus({ preventScroll: true }); run(true); };
    changeScope(options.scope || '');
    return { input, panel, show, close: closePanel, refresh: () => opened && run(), setScope: changeScope, destroy() { closePanel(false); document.removeEventListener('pointerdown', outside); document.removeEventListener('keydown', shortcutHandler, true); host.replaceChildren(); } };
  }
  global.EverbranchSearch = { normalize, words, parse, prepare, score, compare, search, palette, distance };
})(globalThis);
