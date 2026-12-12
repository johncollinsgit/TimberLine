(() => {
  const story = document.querySelector("#inside .mfs-story");
  if (!story) return;

  const tabs = Array.from(story.querySelectorAll('[role="tab"]'));
  const panels = tabs.map(tab => document.getElementById(tab.getAttribute("aria-controls")));
  const photos = Array.from(document.querySelectorAll("#inside .mfs-photo[data-moment]"));

  function chooseMoment(selectedIndex) {
    tabs.forEach((tab, index) => {
      const active = index === selectedIndex;
      tab.setAttribute("aria-selected", String(active));
      tab.tabIndex = active ? 0 : -1;
      panels[index].hidden = !active;
    });
    photos.forEach(photo => {
      photo.hidden = photo.dataset.moment !== panels[selectedIndex].id;
    });
  }

  tabs.forEach((tab, index) => {
    tab.addEventListener("click", () => chooseMoment(index));
    tab.addEventListener("keydown", event => {
      const destinations = {
        ArrowLeft: (index + tabs.length - 1) % tabs.length,
        ArrowRight: (index + 1) % tabs.length,
        Home: 0,
        End: tabs.length - 1
      };
      if (!Object.hasOwn(destinations, event.key)) return;
      event.preventDefault();
      const selected = destinations[event.key];
      chooseMoment(selected);
      tabs[selected].focus();
    });
  });
})();

(() => {
  document.querySelectorAll('#field-guide .field-example').forEach(example => {
    const label = example.querySelector('.field-toggle');
    const closedLabel = label.textContent;
    example.addEventListener('toggle', () => {
      label.textContent = example.open ? label.dataset.open : closedLabel;
    });
  });
})();

(() => {
  const page = document.getElementById('audiences');
  const stories = [...page.querySelectorAll('[data-audience]')];

  function showLinkedStory() {
    const [prefix, category] = location.hash.slice(1).split('-');
    if (prefix !== 'audiences') return;
    const selected = stories.find(story => story.dataset.audience === category) || stories[0];
    for (const story of stories) story.hidden = story !== selected;
    page.setAttribute('aria-labelledby', selected.getAttribute('aria-labelledby'));
  }

  window.addEventListener('hashchange', showLinkedStory);
  showLinkedStory();
})();

(() => {
  const header = document.querySelector('.topbar');
  const menu = document.getElementById('menu-toggle');
  const links = document.getElementById('primary-links');
  const mains = [...document.querySelectorAll('body > main')];
  const desktop = matchMedia('(min-width: 1001px)');
  const originalTitle = document.title;

  function openMenu(open) {
    header.classList.toggle('menu-open', open);
    menu.setAttribute('aria-expanded', String(open));
    menu.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
  }
  menu.addEventListener('click', () => openMenu(menu.getAttribute('aria-expanded') !== 'true'));
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && menu.getAttribute('aria-expanded') === 'true') {
      openMenu(false);
      menu.focus();
    }
  });
  document.addEventListener('pointerdown', event => {
    if (!header.contains(event.target)) openMenu(false);
  });
  header.addEventListener('focusout', event => {
    if (event.relatedTarget && !header.contains(event.relatedTarget)) openMenu(false);
  });
  links.addEventListener('click', () => openMenu(false));
  desktop.addEventListener('change', () => openMenu(false));

  const home = document.getElementById('homepage');
  const demoPages = {
    'demo-camp': {category: '#audiences-camp', title: 'Tina Collins Dance & Sign Camp demo workspace'},
    'demo-field': {category: '#audiences-field', title: 'Collins Upstate Electric demo workspace'},
    'demo-makers': {category: '#audiences-shops', title: 'Modern Forestry demo workspace'},
    'demo-teams': {category: '#audiences-teams', title: 'Teams demo workspace'},
    'demo-cafe': {category: '#audiences-cafe', title: 'Coffee shop demo workspace'}
  };
  let previous;
  function route(isInitial) {
    const key = location.hash.slice(1);
    const [rootKey, view] = key.split('/');
    const demoPage = Object.hasOwn(demoPages, rootKey) ? demoPages[rootKey] : null;
    const target = document.getElementById(demoPage ? rootKey : key);
    const page = key.startsWith('audiences-') ? document.getElementById('audiences') : target?.closest('main') || home;
    document.body.classList.toggle('in-workspace', Boolean(demoPage));
    for (const main of mains) main.hidden = main !== page;
    for (const link of links.querySelectorAll('a')) {
      if (demoPage?.category === link.hash) link.setAttribute('aria-current', 'location');
      else if (link.hash === location.hash) link.setAttribute('aria-current', 'page');
      else link.removeAttribute('aria-current');
    }
    openMenu(false);
    document.title = page === home ? originalTitle :
      ((demoPage && (view ? view[0].toUpperCase() + view.slice(1) + ' | ' : '') + demoPage.title) || (page.id === 'audiences' ? (links.querySelector('[aria-current]')?.textContent || 'Everbranch') :
      page.id === 'founder' ? 'John Collins, founder' : 'The field guide')) + ' | Everbranch';
    if (page !== home || previous && page !== previous) {
      if (page !== home || !target || target === home) window.scrollTo({top: 0, behavior:'instant'});
      else target.scrollIntoView({block:'start', behavior:'instant'});
    }
    if (demoPage) page.querySelector('.eb-stage').scrollTop = 0;
    if (!isInitial && (previous !== page || page !== home && !demoPage)) {
      const focusTarget = page === home && target ? target : page;
      focusTarget.tabIndex = -1;
      focusTarget.focus({preventScroll:true});
    }
    previous = page;
  }
  window.addEventListener('hashchange', () => route(false));
  route(true);
})();

(() => {
  const workspace = document.getElementById('demo-teams');
  if (!workspace) return;

  const tasks = [
    {id: 'map', title: 'Update the booth map', group: 'Booth planning', due: 'Friday', ref: 'MKT-101', photo: '/brand/watercolor-home/desk-map.webp', detail: 'The organizer moved our table to booth 12 under the poplars. Mark the new spot on the printed map that goes in the van.', owner: 'rae', status: 'active'},
    {id: 'crates', title: 'Pack the display crates', group: 'Market supplies', due: 'Friday', ref: 'MKT-102', photo: '/brand/watercolor-home/desk-crates.webp', detail: 'Pack the tablecloth, price cards, and wrapped stock in the two blue crates. The folding table goes in the van last so it comes out first.', owner: 'jules', status: 'done'},
    {id: 'unloading', title: 'Confirm the unloading spot', group: 'Transport', due: 'Saturday', ref: 'MKT-103', photo: '/brand/watercolor-home/desk-van.webp', detail: 'Check with the organizer that our van can use the north gate at 7:30. Pass the gate and time to the driver before Friday close.', owner: 'ellis', status: 'open'}
  ];
  const teammates = {rae: 'Rae', jules: 'Jules', ellis: 'Ellis'};
  const roles = {rae: 'Booth coordinator', jules: 'Display and stock', ellis: 'Transport'};
  const statuses = {open: 'Open', active: 'In progress', done: 'Done'};
  const pages = {
    overview: ['Market prep', 'Choose a task for Saturday’s market to see who’s handling it and what happens next.'],
    tasks: ['All work', 'Review task details, assign a teammate, and update progress.'],
    team: ['Team members', 'See who’s working the market and the tasks each person owns.']
  };
  const storageKey = 'everbranch.watercolor.market-team.v1';
  const get = key => workspace.querySelector('#td-' + key);
  const owner = get('owner');
  const status = get('status');
  const filter = get('person-filter');
  const announce = message => get('announcement').textContent = message;

  function initialAssignments() {
    return Object.fromEntries(tasks.map(task => [task.id, {owner: task.owner, status: task.status}]));
  }
  function readAssignments(raw) {
    const values = initialAssignments();
    if (!raw) return values;
    let saved;
    try { saved = JSON.parse(raw); } catch { return values; }
    for (const task of tasks) {
      const entry = saved?.[task.id];
      if (Object.hasOwn(teammates, entry?.owner)) values[task.id].owner = entry.owner;
      if (Object.hasOwn(statuses, entry?.status)) values[task.id].status = entry.status;
    }
    return values;
  }
  let assignments = initialAssignments();
  try { assignments = readAssignments(localStorage.getItem(storageKey)); } catch { /* Session-only demo. */ }
  function save() {
    try { localStorage.setItem(storageKey, JSON.stringify(assignments)); } catch { /* In-memory state is still usable. */ }
  }
  for (const [key,name] of Object.entries(teammates)) {
    owner.add(new Option(name,key));
    filter.add(new Option(name,key));
  }
  for (const [key,name] of Object.entries(statuses)) status.add(new Option(name,key));
  let selected = tasks[0];
  const taskLink = task => '#demo-teams/tasks/' + task.id;
  const element = (tag, cls, value) => {
    const el = document.createElement(tag);
    if (cls) el.className = cls;
    if (value !== undefined) el.textContent = value;
    return el;
  };
  function pill(task) {
    const key = assignments[task.id].status;
    const label = element('span','td-pill',statuses[key]);
    label.dataset.status = key;
    return label;
  }
  function projectCard(task) {
    const link = element('a','td-project');
    link.href = taskLink(task);
    const photo = element('img');
    photo.src = task.photo;
    photo.alt = '';
    const copy = element('div','td-project-copy');
    const fields = element('dl');
    for (const [name,value] of [['Assigned to',teammates[assignments[task.id].owner]],['Due',task.due]]) {
      const pair = element('div');
      pair.append(element('dt','',name),element('dd','',value));
      fields.append(pair);
    }
    copy.append(element('small','',task.group),element('h2','',task.title),fields,pill(task),element('span','td-action','Open task'));
    link.append(photo,copy);
    return link;
  }
  function taskRow(task) {
    const link = element('a','td-row');
    link.href = taskLink(task);
    if (task.id === selected.id) link.setAttribute('aria-current','true');
    const text = element('span','td-row-copy');
    text.append(element('strong','',task.title),element('small','',teammates[assignments[task.id].owner] + ' · ' + task.ref));
    link.append(text,pill(task));
    return link;
  }
  function memberRow([key,name]) {
    const row = element('div','td-member');
    const text = element('div');
    text.append(element('strong','',name),element('small','',roles[key]));
    const count = tasks.filter(task => assignments[task.id].owner === key).length;
    const action = element('button','',count + (count === 1 ? ' task' : ' tasks'));
    action.type = 'button';
    action.setAttribute('aria-label','View tasks assigned to ' + name);
    action.addEventListener('click', () => {
      filter.value = key;
      location.hash = '#demo-teams/tasks';
    });
    row.append(element('span','td-avatar',name[0]),text,action);
    return row;
  }
  function render() {
    const [base, section, record] = location.hash.slice(1).split('/');
    if (base !== 'demo-teams') return;
    const page = Object.hasOwn(pages,section) ? section : 'overview';
    const linkedTask = tasks.find(task => task.id === record);
    get('tasks').dataset.record = String(page === 'tasks' && Boolean(linkedTask));
    if (linkedTask && page === 'tasks') selected = linkedTask;
    for (const key of Object.keys(pages)) get(key).hidden = key !== page;
    workspace.querySelector('#teams-workspace-title').textContent = pages[page][0];
    get('subtitle').textContent = pages[page][1];
    if (page === 'overview') {
      get('active').textContent = tasks.filter(t => assignments[t.id].status === 'active').length;
      get('done').textContent = tasks.filter(t => assignments[t.id].status === 'done').length;
      get('project-grid').replaceChildren(...tasks.map(projectCard));
      return;
    }
    if (page === 'team') {
      get('people').replaceChildren(...Object.entries(teammates).map(memberRow));
      return;
    }
    if (linkedTask && filter.value && assignments[linkedTask.id].owner !== filter.value) filter.value = '';
    const available = tasks.filter(task => !filter.value || assignments[task.id].owner === filter.value);
    if (available.length && !available.includes(selected)) selected = available[0];
    get('list').replaceChildren(...available.map(taskRow));
    get('match-count').textContent = available.length + (available.length === 1 ? ' task' : ' tasks');
    get('detail').hidden = !available.length;
    if (!available.length) {
      get('list').append(element('p','td-empty','No tasks assigned to this teammate.'));
      return;
    }
    get('task-ref').textContent = selected.ref + ' · ' + selected.group;
    get('detail-title').textContent = selected.title;
    get('description').textContent = selected.detail;
    get('due').textContent = selected.due;
    owner.value = assignments[selected.id].owner;
    status.value = assignments[selected.id].status;
  }
  function changeAssignment(event) {
    const field = event.target;
    assignments[selected.id][field.name] = field.value;
    save();
    announce(selected.title + ' updated. Assigned to ' + teammates[assignments[selected.id].owner] + '. ' + statuses[assignments[selected.id].status] + '.');
    render();
  }
  owner.addEventListener('change', changeAssignment);
  status.addEventListener('change', changeAssignment);
  filter.addEventListener('change', () => {
    if (location.hash !== '#demo-teams/tasks') location.hash = '#demo-teams/tasks';
    else render();
  });
  get('reset').addEventListener('click', () => {
    assignments = initialAssignments();
    filter.value = '';
    save();
    render();
    announce('The market team’s sample assignments and task statuses have been restored.');
  });
  window.addEventListener('storage', event => {
    if (event.key !== storageKey && event.key !== null) return;
    assignments = readAssignments(event.newValue);
    render();
  });
  window.addEventListener('hashchange', render);
  render();
})();

(() => {
  const workspace = document.getElementById('demo-cafe');
  if (!workspace) return;
  const get = id => workspace.querySelector('#cafe-' + id);
  const orders = [
    {id:'boxes', slug:'boxes', number:'LC-1048', time:'8:00 AM', title:'Meeting coffee', initial:0,
      items:['2 boxes of house drip coffee','16 cups and lids','Oat milk on the side'],
      request:'Set both boxes aside for pickup at the side counter.',
      notes:['Oat milk is packed separately.','Cups and lids are packed.','Both boxes are on the pickup shelf.']},
    {id:'walkers', slug:'trail', number:'LC-1049', time:'8:20 AM', title:'Trail walkers', initial:1,
      items:['2 hot oat lattes','2 blueberry muffins'], request:'Picking up on the way to the trailhead.',
      notes:['Muffins are in the kraft bag.','Both cups are on the pickup shelf.','Drink carrier is packed.']},
    {id:'bread', slug:'bakery', number:'LC-1050', time:'9:00 AM', title:'Bakery pickup', initial:0,
      items:['1 decaf pour-over','1 loaf of cinnamon bread'], request:'Leave the loaf whole and bag it separately.',
      notes:['The loaf is wrapped and labeled.','Decaf beans are ground.','The order is on the pickup shelf.']}
  ];
  const statuses = ['Preparing','Ready','Collected'];
  const actions = ['Mark ready','Mark collected','Pickup complete'];
  const titles = {overview:'Coffee shop', pickups:'Pickups', notes:'Shift notes'};
  const subtitles = {overview:'Choose a pickup to view its order and shift handoff.', pickups:'Morning orders for collection at Laurel Creek Coffee.', notes:'Pickup instructions for the next barista.'};
  const key = 'everbranch.watercolor.cafe.demo.v1';
  const defaults = () => Object.fromEntries(orders.map(order => [order.id,{status:order.initial, noteText:''}]));
  let state = defaults();
  let canSave = true;
  let selected = orders[0];
  let view = 'overview';
  const rows = new Map();
  const editor = get('handoff-text');
  const announcement = get('announcement');

  function readState() {
    if (!canSave) return state;
    try {
      const raw = localStorage.getItem(key);
      const parsed = raw ? JSON.parse(raw) : {};
      const restored = defaults();
      for (const order of orders) {
        const item = parsed?.[order.id];
        if (Number.isInteger(item?.status) && item.status >= order.initial && item.status < statuses.length) {
          restored[order.id].status = item.status;
        }
        if (typeof item?.noteText === 'string') restored[order.id].noteText = item.noteText.slice(0,400);
        else if (Number.isInteger(item?.note)) restored[order.id].noteText = order.notes[item.note] || '';
      }
      return restored;
    } catch {
      return state;
    }
  }
  function save(next) {
    state = next;
    if (canSave) {
      try { localStorage.setItem(key, JSON.stringify(state)); }
      catch { canSave = false; }
    }
  }
  function make(tag, text, className) {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (className) node.className = className;
    return node;
  }
  const pickupPath = order => '#demo-cafe/pickups/' + order.slug;
  const notePath = order => '#demo-cafe/notes/' + order.slug;

  for (const order of orders) {
    const row = document.createElement('tr');
    const orderCell = row.insertCell();
    const link = make('a', undefined, 'cf-order-open');
    link.href = pickupPath(order);
    link.append(make('strong',order.title),make('small',order.number));
    orderCell.append(link);
    row.insertCell().textContent = order.time;
    const badge = make('span',undefined,'cf-badge');
    row.insertCell().append(badge);
    get('ticket-list').append(row);

    const noteLink = make('a',undefined,'cf-note-select');
    noteLink.href = notePath(order);
    const summary = make('span');
    noteLink.append(make('strong',order.time + ' · ' + order.title),summary);
    get('order-notes').append(noteLink);
    rows.set(order.id,{row, link, badge, noteLink, summary});
  }

  function render() {
    const counts = [0,0,0];
    for (const order of orders) {
      const item = state[order.id];
      counts[item.status]++;
      const {row, link, badge, noteLink, summary} = rows.get(order.id);
      row.dataset.active = String(order === selected);
      for (const anchor of [link,noteLink]) {
        if (order === selected) anchor.setAttribute('aria-current','true');
        else anchor.removeAttribute('aria-current');
      }
      for (const label of [badge,get('card-' + order.slug)]) {
        label.dataset.state = String(item.status);
        label.textContent = statuses[item.status];
      }
      summary.textContent = item.noteText || 'No handoff note yet.';
    }
    get('total').textContent = String(orders.length);
    get('ready').textContent = String(counts[1]);
    get('collected').textContent = String(counts[2]);
    get('workspace-title').textContent = titles[view];
    get('subtitle').textContent = subtitles[view];
    get('overview').hidden = view !== 'overview';
    get('pickups').hidden = view !== 'pickups';
    get('ticket-detail').hidden = view !== 'pickups';
    get('notes').hidden = view !== 'notes';
    const item = state[selected.id];
    get('ticket-time').textContent = selected.number + ' · ' + selected.time + ' pickup';
    get('ticket-title').textContent = selected.title;
    get('ticket-state').textContent = statuses[item.status];
    get('ticket-state').dataset.state = String(item.status);
    get('order-items').replaceChildren(...selected.items.map(line => make('li',line)));
    get('order-request').textContent = selected.request;
    get('advance').disabled = item.status === statuses.length - 1;
    get('advance').textContent = actions[item.status];
    get('handoff-current').textContent = item.noteText || 'No handoff note yet.';
    get('note-order').textContent = selected.number + ' · ' + selected.title;
    if (document.activeElement !== editor) editor.value = item.noteText;
  }

  function route() {
    const [base, section, record] = location.hash.slice(1).split('/');
    if (base !== 'demo-cafe') return;
    view = section === 'pickups' || section === 'notes' ? section : 'overview';
    const order = orders.find(order => order.slug === record);
    if (order) selected = order;
    editor.value = state[selected.id].noteText;
    announcement.textContent = '';
    render();
  }
  get('advance').addEventListener('click', () => {
    const next = readState();
    const item = next[selected.id];
    item.status = Math.min(item.status + 1, statuses.length - 1);
    save(next);
    render();
    announcement.textContent = selected.title + ' marked ' + statuses[item.status].toLowerCase() + '.';
  });
  get('edit-note').addEventListener('click', () => { location.hash = notePath(selected); });
  get('handoff-form').addEventListener('submit', event => {
    event.preventDefault();
    const next = readState();
    next[selected.id].noteText = editor.value.trim().slice(0,400);
    save(next);
    editor.value = state[selected.id].noteText;
    render();
    announcement.textContent = 'Handoff saved for ' + selected.title.toLowerCase() + '.';
  });
  get('reset').addEventListener('click', () => {
    save(defaults());
    editor.value = state[selected.id].noteText;
    render();
    announcement.textContent = 'The original morning pickups have been restored.';
  });
  window.addEventListener('hashchange',route);
  window.addEventListener('storage',event => {
    if (event.key !== key && event.key !== null) return;
    state = readState();
    render();
  });
  state = readState();
  route();
})();

(() => {
  const root = document.getElementById('demo-makers');
  if (!root) return;
  const $ = id => root.querySelector('#mk-' + id);
  // Prices are Modern Forestry cotton-wick variants. Quantities and orders below are sample records.
  const candles = [
    {id:'gingersnap', name:'Gingersnap', size:'16 oz', price:3000, opening:12, photo:'/brand/watercolor-home/gingersnap.jpg'},
    {id:'orange-pomander', name:'Orange Pomander', size:'8 oz', price:2000, opening:9, photo:'/brand/watercolor-home/mf-orange-pomander.webp'},
    {id:'christmas-garland', name:'Christmas Garland', size:'4 oz', price:1400, opening:6, photo:'/brand/watercolor-home/mf-christmas-garland.webp'}
  ];
  const byId = new Map(candles.map(candle => [candle.id, candle]));
  const storageKey = 'everbranch.watercolor.modern-forestry.sales.v1';
  const secondOrderBonus = 500;  // Modern Forestry Rewards FAQ, in cents.
  const seedOrders = 1;
  const usd = new Intl.NumberFormat('en-US', {style:'currency',currency:'USD'});
  const money = cents => usd.format(cents / 100);
  const newId = () => globalThis.crypto?.randomUUID?.() || Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
  const newState = () => ({sales:[], cart:{}, draft:newId()});
  let data = newState();
  let storageAvailable = true;
  let busy = false;
  let displayedRoute = '';
  function readSaved() {
    if (!storageAvailable) return data;
    try {
      const raw = localStorage.getItem(storageKey);
      if (raw === null) return data;
      const value = JSON.parse(raw);
      const validLines = lines => lines && typeof lines === 'object' && !Array.isArray(lines) &&
        Object.entries(lines).every(([key, qty]) => byId.has(key) && Number.isInteger(qty) && qty > 0 && qty <= byId.get(key).opening);
      const validId = id => typeof id === 'string' && /^[a-z0-9-]{4,70}$/i.test(id);
      if (validId(value?.draft) && validLines(value.cart) && Array.isArray(value.sales) &&
          value.sales.every(sale => validId(sale?.id) && validLines(sale.lines) && Object.keys(sale.lines).length)) {
        const ids = [value.draft, ...value.sales.map(sale => sale.id)];
        const fits = candles.every(candle => value.sales.reduce((n,sale) => n + (sale.lines[candle.id] || 0), value.cart[candle.id] || 0) <= candle.opening);
        if (new Set(ids).size === ids.length && fits) return value;
      }
    } catch { /* Browser storage may be unavailable. The sample remains usable in this tab. */ }
    return data;
  }
  data = readSaved();
  function journal() {
    const stock = Object.fromEntries(candles.map(candle => [candle.id, candle.opening]));
    let balance = 0;
    const entries = data.sales.map((sale, i) => {
      const number = seedOrders + i + 1;
      const earned = number === 2 ? secondOrderBonus : 0;
      const cashBefore = balance;
      balance += earned;
      const lines = Object.entries(sale.lines).map(([key, quantity]) => {
        const candle = byId.get(key);
        const before = stock[key];
        stock[key] -= quantity;
        return {candle, quantity, amount:candle.price * quantity, before, after:stock[key]};
      });
      return {id:sale.id, number, ref:'MF-' + (1040 + i), lines, total:lines.reduce((sum,line) => sum + line.amount, 0), earned, cashBefore, cashAfter:balance};
    });
    return {stock, balance, entries};
  }
  function element(tag, text, cls) {
    const el = document.createElement(tag);
    if (text !== undefined) el.textContent = text;
    if (cls) el.className = cls;
    return el;
  }
  function link(text, route, cls) {
    const el = element('a', text, cls);
    el.href = '#demo-makers' + route;
    return el;
  }
  function table(headers, rows) {
    const grid = element('table');
    const head = grid.createTHead().insertRow();
    for (const label of headers) {
      const cell = element('th', label); cell.scope = 'col'; head.append(cell);
    }
    const body = grid.createTBody();
    for (const fields of rows) {
      const row = body.insertRow();
      for (const value of fields) row.insertCell().append(value);
    }
    return grid;
  }
  function facts(list) {
    const dl = element('dl', undefined, 'mk-facts');
    for (const [label, value] of list) {
      const pair = element('div');
      pair.append(element('dt',label), element('dd',value));
      dl.append(pair);
    }
    return dl;
  }
  function msg(text) { $('message').textContent = text; }
  async function mutate(action) {
    if (busy) return;
    busy = true;
    try {
      const update = () => {
        data = readSaved();
        const outcome = action(journal());
        if (storageAvailable) {
          try { localStorage.setItem(storageKey, JSON.stringify(data)); } catch { storageAvailable = false; }
        }
        render();
        if (outcome?.route !== undefined) location.hash = '#demo-makers' + outcome.route;
        if (outcome?.focus) root.querySelector(outcome.focus)?.focus({preventScroll:true});
        if (outcome?.message) msg(outcome.message);
      };
      if (navigator.locks?.request) await navigator.locks.request(storageKey, update);
      else update();
    } finally { busy = false; }
  }
  for (const candle of candles) $('product').add(new Option(candle.name + ' · ' + candle.size, candle.id));
  function renderProduct(stock) {
    const candle = byId.get($('product').value) || candles[0];
    const remaining = stock[candle.id] - (data.cart[candle.id] || 0);
    if ($('product-photo').getAttribute('src') !== candle.photo) $('product-photo').src = candle.photo;
    $('price').textContent = money(candle.price);
    $('available').textContent = stock[candle.id] + (stock[candle.id] === 1 ? ' candle' : ' candles');
    $('quantity').max = String(Math.max(0,remaining));
    $('quantity').disabled = remaining < 1;
    $('add').disabled = remaining < 1;
    $('add').textContent = remaining ? 'Add to sale' : stock[candle.id] ? 'All available jars added' : 'Sold out';
  }
  function editButton(label, name, action, id, disabled = false) {
    const button = element('button', label, 'mk-secondary');
    button.type = 'button'; button.dataset.action = action; button.dataset.candle = id;
    button.disabled = disabled; button.setAttribute('aria-label', name);
    return button;
  }
  function renderBasket(model) {
    renderProduct(model.stock);
    let total = 0;
    const lines = Object.entries(data.cart).map(([id, qty]) => {
      const candle = byId.get(id);
      total += qty * candle.price;
      const row = element('div', undefined, 'mk-basket-row');
      const info = element('div', undefined, 'mk-line-info');
      info.append(element('strong', candle.name + ' · ' + candle.size), element('span', money(qty*candle.price)));
      const controls = element('div', undefined, 'mk-line-controls');
      const qtyLabel = element('span', 'Qty ' + qty);
      controls.append(editButton('−', 'Decrease ' + candle.name + ' quantity', 'less', id, qty === 1),
        qtyLabel, editButton('+', 'Increase ' + candle.name + ' quantity', 'more', id, qty >= model.stock[id]),
        editButton('Remove', 'Remove ' + candle.name, 'remove', id));
      row.append(info, controls);
      return row;
    });
    $('basket-lines').replaceChildren(...lines);
    $('basket-empty').hidden = Boolean(lines.length);
    $('total').textContent = money(total);
    const eligible = model.entries.length + seedOrders === 1;
    $('preview-reward').textContent = money(lines.length && eligible ? secondOrderBonus : 0);
    $('eligibility').textContent = eligible
      ? 'Rowan has one previous order. Completing order two earns $5 in Candle Cash.'
      : 'Rowan earned the $5 second-order reward on their earlier sale.';
    $('complete').disabled = !lines.length;
  }
  function renderInventory(model, sku) {
    const rows = candles.map(candle => [link(candle.name + ' · ' + candle.size, '/inventory/' + candle.id),
      String(model.stock[candle.id]), String(candle.opening-model.stock[candle.id]), money(candle.price)]);
    $('stock-list').replaceChildren(...rows.map(fields => {
      const row = element('tr'); for (const value of fields) row.insertCell().append(value); return row;
    }));
    const selected = byId.get(sku);
    $('history-title').textContent = selected ? selected.name + ' stock movements' : 'Stock movements';
    const movements = [];
    for (const entry of [...model.entries].reverse()) {
      for (const line of entry.lines) {
        if (!selected || line.candle === selected) movements.push([link(entry.ref, '/receipt/' + entry.id), line.candle.name,
          '−' + line.quantity, String(line.after)]);
      }
    }
    $('stock-history').replaceChildren(movements.length ? table(['Sale','Candle','Out','Stock after'],movements)
      : element('p', 'Sold jars will appear here when you complete a sale.', 'mk-empty'));
    $('stock-to-sale').href = '#demo-makers/sale' + (selected ? '/' + selected.id : '');
    $('show-all-stock').hidden = !selected;
  }
  function renderRewards(model) {
    $('balance').textContent = money(model.balance);
    $('orders').textContent = seedOrders + model.entries.length;
    const rows = [...model.entries].reverse().map(entry => [
      link(entry.ref, '/receipt/' + entry.id),
      entry.earned ? 'Second-order reward' : 'Purchase after second order',
      entry.earned ? '+' + money(entry.earned) : money(0), money(entry.cashAfter)
    ]);
    rows.push(['Opening balance','One previous purchase',money(0),money(0)]);
    $('ledger').replaceChildren(table(['Sale','Activity','Credit','Balance'],rows));
  }
  function renderReceipt(model, id) {
    const sale = model.entries.find(entry => entry.id === id);
    const body = $('receipt-body');
    if (!sale) { body.replaceChildren(element('h2','Receipt unavailable'),element('p','This receipt belongs to an earlier demo. Start a new sale to see its receipt.')); return; }
    const rows = sale.lines.map(line => [line.candle.name + ' · ' + line.candle.size, String(line.quantity), money(line.amount),
      line.before + ' → ' + line.after + ' jars']);
    const wrap = element('div', undefined, 'mk-table-wrap');
    wrap.append(table(['Candle','Qty','Amount','Inventory before → after'],rows));
    body.replaceChildren(element('h2','Sale ' + sale.ref),element('p','Rowan Miller · Order ' + sale.number),wrap,
      facts([['Sale total',money(sale.total)],['Candle Cash earned',money(sale.earned)],
        ['Candle Cash before → after',money(sale.cashBefore)+' → '+money(sale.cashAfter)]]),
      element('p',sale.earned ? 'Rowan’s second order earned $5. It’s now in their Candle Cash account.'
        : 'Rowan’s second-order reward was already credited. Their Candle Cash balance stays the same.', 'mk-status'));
  }
  const pages = {
    overview:['Modern Forestry candle studio','Ring up a candle at the market, then follow it back to the studio shelf and the shopper’s rewards.'],
    sale:['Market counter','Rowan Miller is picking up a gift. Add candles to their basket, then complete the demo sale.'],
    inventory:['Candle inventory','Select a scent to trace its shelf count to a receipt.'],
    rewards:['Candle Cash','Follow the credits earned by this returning customer.'],
    receipt:['Sale receipt','See the stock and rewards recorded with this purchase.']
  };
  function render() {
    const [route, requested, record] = location.hash.slice(1).split('/');
    if (route !== 'demo-makers') return;
    const view = Object.hasOwn(pages,requested) ? requested : 'overview';
    if (displayedRoute !== location.hash) {
      msg('');
      if (view === 'sale' && byId.has(record)) { $('product').value = record; $('quantity').value = '1'; }
    }
    displayedRoute = location.hash;
    root.querySelector('#makers-workspace-title').textContent = pages[view][0];
    $('subtitle').textContent = pages[view][1];
    for (const page of Object.keys(pages)) $(page).hidden = view !== page;
    const model = journal();
    if (view === 'overview') {
      $('sales-count').textContent = model.entries.length;
      $('total-stock').textContent = Object.values(model.stock).reduce((a,b) => a+b,0);
      $('overview-cash').textContent = money(model.balance);
    }
    if (view === 'sale') renderBasket(model);
    if (view === 'inventory') renderInventory(model,record);
    if (view === 'rewards') renderRewards(model);
    if (view === 'receipt') renderReceipt(model,record);
  }
  $('product').addEventListener('change', () => { $('quantity').value = '1'; renderProduct(journal().stock); });
  $('add-form').addEventListener('submit', event => {
    event.preventDefault();
    const id = $('product').value, quantity = Number($('quantity').value);
    mutate(model => {
      const candle = byId.get(id), count = (data.cart[id] || 0) + quantity;
      if (!candle || !Number.isInteger(quantity) || quantity < 1 || count > model.stock[id]) return {message:'Choose a quantity available on the shelf.'};
      data.cart[id] = count;
      $('quantity').value = '1';
      return {message:quantity + ' × ' + candle.name + ' added to the sale.'};
    });
  });
  $('basket-lines').addEventListener('click', event => {
    const button = event.target.closest('button[data-candle]');
    if (!button) return;
    const {candle:id, action} = button.dataset;
    mutate(model => {
      if (!data.cart[id]) return;
      if (action === 'remove') delete data.cart[id];
      else if (action === 'more' && data.cart[id] < model.stock[id]) data.cart[id]++;
      else if (action === 'less' && data.cart[id] > 1) data.cart[id]--;
      const nextAction = action === 'more' && data.cart[id] >= model.stock[id] ? 'less' :
        action === 'less' && data.cart[id] === 1 ? 'more' : action;
      return {message:byId.get(id).name + (data.cart[id] ? ' quantity is ' + data.cart[id] + '.' : ' removed from the sale.'),
        focus: data.cart[id] ? '[data-candle="'+ id +'"][data-action="'+ nextAction +'"]' : '#mk-product'};
    });
  });
  $('complete').addEventListener('click', () => {
    const draft = data.draft;
    mutate(model => {
      const existing = model.entries.find(entry => entry.id === draft);
      if (existing) return {route:'/receipt/' + existing.id};
      if (data.draft !== draft || !Object.keys(data.cart).length) return {message:'Add a candle before completing the sale.'};
      if (Object.entries(data.cart).some(([id,qty]) => qty > model.stock[id])) return {message:'Adjust the basket to the stock still on hand.'};
      data.sales.push({id:draft, lines:{...data.cart}});
      data.cart = {}; data.draft = newId();
      return {route:'/receipt/' + draft};
    });
  });
  $('reset').addEventListener('click', () => {
    mutate(() => {
      data = newState(); $('product').value = candles[0].id; $('quantity').value = '1';
      return {route:'',message:'The studio demo has been reset.'};
    });
  });
  window.addEventListener('hashchange',render);
  window.addEventListener('storage',event => {
    if (event.key !== storageKey && event.key !== null) return;
    data = event.newValue ? readSaved() : newState(); render();
  });
  render();
})();

(() => {
  const narrow = matchMedia('(max-width: 760px), (orientation: landscape) and (max-width: 960px) and (max-height: 500px)');
  for (const app of document.querySelectorAll('.eb-workspace')) {
    const rail = app.querySelector('.eb-rail');
    const frame = app.querySelector('.eb-app-frame');
    const stage = frame.querySelector('.eb-stage');
    const footer = frame.querySelector('.eb-app-foot');
    const opener = frame.querySelector('[data-eb-open]');
    const scrim = app.querySelector('.eb-scrim');
    const picker = rail.querySelector('[data-eb-picker]');
    const workspacePickers = app.querySelectorAll('[data-eb-workspace]');
    const links = rail.querySelector('.eb-navigation');

    function setDrawer(open, restoreFocus = true) {
      const wasOpen = app.classList.contains('eb-drawer-open');
      app.classList.toggle('eb-drawer-open', open);
      rail.inert = narrow.matches && !open;
      frame.inert = open;
      scrim.hidden = !open;
      opener.setAttribute('aria-expanded', String(open));
      if (open) rail.querySelector('button').focus();
      else if (wasOpen && restoreFocus && !app.hidden) opener.focus({preventScroll: true});
    }
    function markSelection() {
      const [base, view = '', record = ''] = location.hash.slice(1).split('/');
      if (base !== app.id) return;
      for (const link of rail.querySelectorAll('.eb-link')) {
        const detail = link.dataset.workspaceRecord;
        const parentView = base === 'demo-makers' && view === 'receipt' ? 'sale' : view;
        const current = detail ? detail === record : link.dataset.workspaceView === parentView;
        if (current) link.setAttribute('aria-current', !detail && record ? 'location' : 'page');
        else link.removeAttribute('aria-current');
      }
      const choice = Array.from(picker.options).find(option => record && option.value.endsWith('/' + record));
      picker.value = choice ? choice.value : picker.options[0].value;
    }
    function synchronize() {
      setDrawer(false, location.hash.split('/')[0] === '#' + app.id);
      markSelection();
    }
    function arrangeFrame() {
      (narrow.matches ? stage : frame).append(footer);
      setDrawer(false, false);
    }
    if (app.id === 'demo-field') {
      let previousRecords = '';
      app.addEventListener('field-records', event => {
        const records = event.detail;
        const currentRecords = JSON.stringify(records);
        if (currentRecords === previousRecords) return;
        previousRecords = currentRecords;
        links.querySelectorAll('.eb-record').forEach(link => link.remove());
        picker.length = 1;
        for (const {id, title} of records) {
          const url = '#demo-field/jobs/' + encodeURIComponent(id);
          picker.add(new Option(title, url));
          const link = document.createElement('a');
          link.href = url;
          link.className = 'eb-link eb-record';
          link.dataset.workspaceRecord = id;
          const dot = document.createElement('i');
          dot.setAttribute('aria-hidden', 'true');
          link.append(dot, document.createTextNode(title));
          links.append(link);
        }
        markSelection();
      });
    }
    opener.addEventListener('click', () => setDrawer(true));
    app.querySelectorAll('[data-eb-close]').forEach(button => button.addEventListener('click', () => setDrawer(false)));
    rail.addEventListener('click', event => {
      if (event.target.closest('a') && app.classList.contains('eb-drawer-open')) setDrawer(false);
    });
    picker.addEventListener('change', () => {
      if (app.classList.contains('eb-drawer-open')) setDrawer(false);
      location.hash = picker.value;
    });
    for (const workspacePicker of workspacePickers) workspacePicker.addEventListener('change', () => {
      const destination = workspacePicker.value;
      workspacePicker.value = '#' + app.id;
      setDrawer(false);
      location.assign(destination);
    });
    rail.addEventListener('keydown', event => {
      if (!app.classList.contains('eb-drawer-open')) return;
      if (event.key === 'Escape') {
        event.preventDefault();
        setDrawer(false);
      }
      if (event.key === 'Tab') {
        const items = rail.querySelectorAll('button, select, a[href]');
        const first = items[0], last = items[items.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
      }
    });
    narrow.addEventListener('change', arrangeFrame);
    window.addEventListener('hashchange', synchronize);
    arrangeFrame();
    markSelection();
  }
})();

(() => {
  const root = document.getElementById('demo-field');
  if (!root) return;
  const get = name => root.querySelector('#fd-' + name);
  const key = 'everbranch.watercolor.collins-field.v1';
  const customers = {
    avery: {name:'Avery Lane', site:'Laurel House', email:'avery@example.test'},
    morgan: {name:'Morgan Reed', site:'Maple Cottage', email:'morgan@example.test'},
    ellis: {name:'Ellis Hart', site:'Orchard House', email:'ellis@example.test'}
  };
  const stageNames = {request:'New request', quote:'Awaiting approval', approval:'Ready to schedule', visit:'Scheduled', finish:'Work completed', follow:'Follow-up sent'};
  const pages = {
    overview:['Service overview','Avery’s porch light flickers. Take the request, book the visit, and check in after dark.'],
    requests:['Quote requests','Review the customer’s request and prepare a quote for approval.'],
    schedule:['Electrician schedule','Assign an approved job to an electrician and book the service visit.'],
    jobs:['Jobs & follow-up','Open a job to record the work, then check in with the customer.']
  };
  const texts = {request:'Request received', quote:'Demo quote sent', approval:'Customer approved quote', visit:'Visit scheduled', finish:'Work completed', follow:'Demo follow-up sent'};
  const money = cents => new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'}).format(cents / 100);
  const stage = job => job.events[job.events.length - 1].type;
  const last = (job,type) => job.events.filter(event => event.type === type).at(-1);
  const path = (view,id) => '#demo-field/' + view + (id ? '/' + id : '');
  const dateString = value => [value.getFullYear(), String(value.getMonth() + 1).padStart(2,'0'), String(value.getDate()).padStart(2,'0')].join('-');
  const tomorrow = () => { const date = new Date(); date.setDate(date.getDate() + 1); return dateString(date); };
  const appointment = visit => new Date(visit.date + 'T' + visit.time).toLocaleString('en-US',{weekday:'short',month:'short',day:'numeric',year:'numeric',hour:'numeric',minute:'2-digit'});
  const scheduledElectricians = ['Alex Reed','Jamie Cole'];
  const times = ['08:00','09:00','10:00','11:00','13:00','14:00','15:00'];
  const makeId = () => globalThis.crypto?.randomUUID?.() || Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
  function initial() {
    return [{id:'porch-light',ref:'CU-1042',title:'Replace the porch light',customer:'avery',
      request:'Our front porch light flickers. We have a new fixture ready. Could you quote the replacement? The side gate will be open for the electrician.',
      events:[{type:'request'}]}];
  }
  function readJobs() {
    try {
      const raw = localStorage.getItem(key);
      if (!raw) return null;
      const records = JSON.parse(raw);
      if (Array.isArray(records) && records.length && records.every(job =>
        job && typeof job.id === 'string' && /^[a-z\d-]+$/.test(job.id) && typeof job.title === 'string' &&
        typeof job.ref === 'string' && typeof job.request === 'string' && Object.hasOwn(customers,job.customer) &&
        Array.isArray(job.events) && job.events[0]?.type === 'request' &&
        job.events.every(event => event && Object.hasOwn(stageNames,event.type)))) return records;
    } catch { /* The demo can also be used without browser storage. */ }
    return null;
  }
  let jobs = readJobs() || initial();
  let canStore = true;
  let pending = false;
  let editingVisit = '';
  let displayed = '';
  const form = (name, field) => get(name + '-form').elements.namedItem(field);
  function locationParts() {
    const [base, requested, id] = location.hash.slice(1).split('/');
    const view = Object.hasOwn(pages,requested) ? requested : 'overview';
    return {base, view, id};
  }
  function selected(records, id) { return id ? records.find(job => job.id === id) : records[0]; }
  function make(tag, value, className) {
    const el = document.createElement(tag);
    if (value !== undefined) el.textContent = value;
    if (className) el.className = className;
    return el;
  }
  function fact(term, value) {
    const pair = make('div');
    pair.append(make('dt',term),make('dd',value));
    return pair;
  }
  function summary(event, job) {
    const customer = customers[job.customer];
    switch (event.type) {
      case 'request': return customer.name + ' requested a quote at ' + customer.site + '.';
      case 'quote': return money(event.cents) + ' · ' + event.scope;
      case 'approval': return customer.name + ' accepted the demo quote for ' + money(last(job,'quote').cents) + '.';
      case 'visit': return event.electrician + ' · ' + appointment(event);
      case 'finish': return event.note;
      case 'follow': return 'To ' + customer.name + ' (' + customer.email + ') · ' + event.message;
    }
  }
  function listRecords(view, current) {
    get('queue-title').textContent = {requests:'Request inbox', schedule:'Service visits', jobs:'Job records'}[view];
    get('worklist').replaceChildren(...jobs.map(job => {
      const link = make('a',undefined,'fd-workrow');
      link.href = path(view,job.id);
      if (current?.id === job.id) link.setAttribute('aria-current','page');
      const visit = last(job,'visit');
      const status = stageNames[stage(job)];
      link.append(make('strong',job.title),make('span',view === 'schedule' && visit ? visit.electrician + ' · ' + appointment(visit) : job.ref + ' · ' + status));
      return link;
    }));
  }
  function fillRecord(job) {
    const client = customers[job.customer], quote = last(job,'quote'), visit = last(job,'visit');
    get('number').textContent = job.ref;
    get('record-title').textContent = job.title;
    get('stage').textContent = stageNames[stage(job)];
    get('request-copy').textContent = job.request;
    const values = [fact('Customer',client.name),fact('Service site',client.site)];
    if (quote) values.push(fact('Quote',money(quote.cents)));
    if (visit) values.push(fact('Electrician',visit.electrician),fact('Appointment',appointment(visit)));
    get('facts').replaceChildren(...values);
    let visits = 0;
    get('history').replaceChildren(...job.events.map(event => {
      const item = make('li');
      const label = event.type === 'visit' && ++visits > 1 ? 'Visit rescheduled' : texts[event.type];
      item.append(make('strong',label),make('span',summary(event,job)));
      return item;
    }));
  }
  function nextStep(text, view, id) {
    get('next').hidden = false;
    get('next-link').textContent = text;
    get('next-link').href = path(view,id);
  }
  function setVisitFields(job) {
    const visit = last(job,'visit');
    form('visit','electrician').value = visit?.electrician || scheduledElectricians[0];
    form('visit','date').min = dateString(new Date());
    form('visit','date').value = visit?.date || tomorrow();
    form('visit','time').value = visit?.time || '09:00';
    get('dispatch-title').textContent = visit ? 'Reschedule the visit' : 'Schedule the electrician';
    get('book').textContent = visit ? 'Save new appointment' : 'Schedule visit';
  }
  function actions(job,view) {
    const current = stage(job);
    for (const id of ['quote','approval','dispatch','finish','follow','next']) get(id).hidden = true;
    get('reschedule')?.remove();
    if (view === 'requests' && current === 'request') {
      get('quote').hidden = false;
      form('quote','amount').value = job.id === 'porch-light' ? '180.00' : '';
      form('quote','scope').value = job.id === 'porch-light' ? 'Replace the customer-supplied front porch light and confirm operation.' : '';
    } else if (view === 'requests' && current === 'quote') {
      get('approval').hidden = false;
    } else if (view === 'schedule' && (current === 'approval' || (current === 'visit' && editingVisit === job.id))) {
      get('dispatch').hidden = false;
      setVisitFields(job);
    } else if (view === 'schedule' && current === 'visit') {
      nextStep('Open scheduled job','jobs',job.id);
      const change = make('button','Reschedule visit','fd-secondary');
      change.type = 'button'; change.id = 'fd-reschedule';
      change.addEventListener('click',() => { editingVisit = job.id; render(); form('visit','electrician').focus(); });
      get('next').append(change);
    } else if (view === 'jobs' && current === 'visit') {
      get('finish').hidden = false;
      form('finish','note').value = job.id === 'porch-light' ? 'Replaced the customer-supplied porch light and confirmed it works with Avery.' : '';
    } else if (view === 'jobs' && current === 'finish') {
      get('follow').hidden = false;
      const client = customers[job.customer];
      get('recipient').textContent = 'To ' + client.name + ' · ' + client.email;
      form('follow','message').value = 'Hi ' + client.name.split(' ')[0] + ', thanks for having ' + last(job,'visit').electrician.split(' ')[0] + ' out to ' + client.site + '. ' + (job.id === 'porch-light' ? 'How is the new porch light working?' : 'How is everything working after the visit?') + ' Reply if you need a hand. — Collins Upstate Electric';
    } else if (current === 'request' || current === 'quote') nextStep('Review quote request','requests',job.id);
    else if (current === 'approval') nextStep('Schedule electrician','schedule',job.id);
    else if (view !== 'jobs') nextStep(current === 'visit' ? 'Open scheduled job' : 'Open job history','jobs',job.id);
  }
  function render() {
    root.dispatchEvent(new CustomEvent('field-records',{detail:jobs.map(job => ({id:job.id,title:job.title}))}));
    const {base,view,id} = locationParts();
    if (base !== 'demo-field') { displayed = ''; return; }
    if (displayed !== location.hash) { editingVisit = ''; get('message').textContent = ''; }
    displayed = location.hash;
    root.querySelector('#field-workspace-title').textContent = pages[view][0];
    get('subtitle').textContent = pages[view][1];
    get('overview').hidden = view !== 'overview';
    get('desk').hidden = view === 'overview';
    if (view === 'overview') {
      get('open-count').textContent = jobs.filter(job => ['request','quote'].includes(stage(job))).length;
      get('visit-count').textContent = jobs.filter(job => stage(job) === 'visit').length;
      get('followed-count').textContent = jobs.filter(job => stage(job) === 'follow').length;
      return;
    }
    const adding = view === 'requests' && id === 'new';
    const job = adding ? null : selected(jobs,id) || jobs[0];
    get('add').hidden = !adding;
    get('record').hidden = adding;
    listRecords(view,job);
    if (adding) return;
    fillRecord(job); actions(job,view);
  }

  // Same-origin tabs share a lock and always re-check the job's current stage before committing an event.
  async function update(action) {
    if (pending) return;
    pending = true;
    try {
      const apply = () => {
        if (canStore) jobs = readJobs() || jobs;
        const result = action();
        if (!result) { render(); return; }
        if (result.error && !result.refresh) { get('message').textContent = result.message; return; }
        if (!result.error && canStore) {
          try { localStorage.setItem(key,JSON.stringify(jobs)); } catch { canStore = false; }
        }
        if (result.route) location.hash = result.route;
        render();
        get('message').textContent = result.message || '';
        if (result.focus) get(result.focus)?.focus();
      };
      if (navigator.locks?.request) await navigator.locks.request(key,apply);
      else apply();
    } finally { pending = false; }
  }
  function progress(allowed, change) {
    const current = locationParts(), id = selected(jobs,current.id)?.id;
    update(() => {
      const job = jobs.find(item => item.id === id);
      if (!job || !allowed.includes(stage(job))) return {error:true,refresh:true,message:'This job has already moved on. Its latest status is shown.'};
      return change(job);
    });
  }
  const trimmed = (name,field) => form(name,field).value.trim();
  function validText(input) {
    if (input.value.trim()) return true;
    input.setCustomValidity('Enter a few words for this field.'); input.reportValidity(); return false;
  }
  root.addEventListener('input',event => {
    if (event.target.setCustomValidity) event.target.setCustomValidity('');
    if (event.target.form === get('visit-form')) form('visit','date').setCustomValidity('');
  });
  get('new-form').addEventListener('submit',event => {
    event.preventDefault();
    const title = trimmed('new','title'), request = trimmed('new','request'), customer = form('new','customer').value;
    if (!validText(form('new','title')) || !validText(form('new','request')) || !Object.hasOwn(customers,customer)) return;
    update(() => {
      const job = {id:makeId(),ref:'CU-' + (1042 + jobs.length),title,request,customer,events:[{type:'request'}]};
      jobs.push(job); get('new-form').reset();
      return {route:path('requests',job.id),message:'Quote request received.'};
    });
  });
  get('quote-form').addEventListener('submit',event => {
    event.preventDefault();
    const cents = Math.round(Number(form('quote','amount').value) * 100), scope = trimmed('quote','scope');
    if (!validText(form('quote','scope')) || !Number.isSafeInteger(cents) || cents < 1 || cents > 10000000) return;
    progress(['request'],job => {
      job.events.push({type:'quote',cents,scope});
      return {message:'Demo quote sent. Try accepting it as the sample customer.',focus:'approve'};
    });
  });
  get('approve').addEventListener('click', () => progress(['quote'],job => {
    job.events.push({type:'approval'});
    return {route:path('schedule',job.id),message:'Quote approved. Choose an electrician and visit time.'};
  }));
  get('visit-form').addEventListener('submit',event => {
    event.preventDefault();
    const electrician = form('visit','electrician').value, date = form('visit','date').value, time = form('visit','time').value;
    if (!scheduledElectricians.includes(electrician) || !times.includes(time) || !date || !(new Date(date+'T'+time).getTime() > Date.now())) {
      form('visit','date').setCustomValidity('Choose an appointment in the future.'); form('visit','date').reportValidity(); return;
    }
    progress(['approval','visit'],job => {
      const visit = {type:'visit',electrician,date,time};
      const other = jobs.find(item => {
        const slot = last(item,'visit');
        return item.id !== job.id && slot && slot.electrician === electrician && slot.date === date && slot.time === time;
      });
      if (other) return {error:true,message:electrician + ' is already scheduled for ' + other.title + ' at that time. Choose another slot.'};
      const prior = last(job,'visit');
      if (!prior || prior.electrician !== electrician || prior.date !== date || prior.time !== time) job.events.push(visit);
      editingVisit = '';
      return {message:'Visit saved for ' + appointment(visit) + '.',focus:'next-link'};
    });
  });
  get('finish-form').addEventListener('submit',event => {
    event.preventDefault();
    const note = trimmed('finish','note'); if (!validText(form('finish','note'))) return;
    progress(['visit'],job => { job.events.push({type:'finish',note}); return {message:'Work completed. The customer follow-up is ready to review.'}; });
  });
  get('follow-form').addEventListener('submit',event => {
    event.preventDefault();
    const message = trimmed('follow','message'); if (!validText(form('follow','message'))) return;
    progress(['finish'],job => { job.events.push({type:'follow',message}); return {message:'Demo follow-up sent to ' + customers[job.customer].name + '.'}; });
  });
  get('reset').addEventListener('click',() => update(() => {
    jobs = initial(); editingVisit = ''; get('new-form').reset();
    return {route:'#demo-field',message:'The sample porch-light request is ready again.'};
  }));
  window.addEventListener('storage',event => {
    if (event.key === key || event.key === null) { jobs = readJobs() || initial(); render(); }
  });
  window.addEventListener('hashchange',render);
  render();
})();

(() => {
  const root = document.getElementById('demo-camp');
  if (!root) return;
  const byId = name => root.querySelector('#dc-' + name);
  const sessions = {
    'summer-movement': {name:'Summer Movement', focus:'Ballet & creative movement', time:'Tuesdays, 9–10 AM', capacity:3, story:'Try first ballet steps and turn them into a story.'},
    'hands-in-motion': {name:'Hands in Motion', focus:'American Sign Language & dance', time:'Wednesdays, 10–11 AM', capacity:3, story:'Learn a sign, add a gesture, and tell a story together.'},
    'rhythm-circle': {name:'Rhythm Circle', focus:'Tap & rhythm', time:'Fridays, 1–2 PM', capacity:2, story:'Follow the beat, trade tap patterns, and make music with your feet.'}
  };
  const families = {
    finch:{name:'Finch family', dancers:{wren:'Wren',kit:'Kit'}},
    wilder:{name:'Wilder family', dancers:{finn:'Finn',bea:'Bea'}},
    reed:{name:'Reed family', dancers:{olive:'Olive',milo:'Milo'}},
    lane:{name:'Lane family', dancers:{arlo:'Arlo',jules:'Jules'}}
  };
  const labels = {
    overview:['Camp overview','A family asks for a spot. Tina reviews the request. A dancer joins the circle.'],
    registration:['Camp registration','Choose a family and send their request to the studio for review.'],
    sessions:['Session rosters','Review family requests and see who is coming to each session.'],
    families:['Family confirmations','Open a family’s confirmation or move their dancer to another session.']
  };
  const key = 'everbranch.watercolor.tina-camp.v1';
  const fresh = () => [
    {id:'finn-ballet',family:'wilder',dancer:'finn',session:'summer-movement',stage:'confirmed'},
    {id:'olive-asl',family:'reed',dancer:'olive',session:'hands-in-motion',stage:'confirmed'},
    {id:'arlo-tap',family:'lane',dancer:'arlo',session:'rhythm-circle',stage:'confirmed'},
    {id:'bea-tap',family:'wilder',dancer:'bea',session:'rhythm-circle',stage:'confirmed'}
  ];
  const path = (view,id) => '#demo-camp/' + view + (id ? '/' + id : '');
  const form = byId('registration-form'), move = byId('move-form');
  const control = name => form.elements.namedItem(name);
  const destination = move.elements.namedItem('destination');
  const sessionIds = Object.keys(sessions);
  let storageAvailable = true, busy = false, renderedHash = null;
  let rows = read();
  function read() {
    try {
      const raw = localStorage.getItem(key);
      if (!raw) return fresh();
      const list = JSON.parse(raw);
      if (Array.isArray(list) && list.every(row => row && typeof row.id === 'string' && /^[a-z\d-]+$/.test(row.id)
        && Object.hasOwn(families,row.family) && Object.hasOwn(families[row.family].dancers,row.dancer)
        && Object.hasOwn(sessions,row.session) && ['requested','confirmed'].includes(row.stage))) return list;
    } catch { /* Apps opened from a local file can run with in-memory storage. */ }
    return fresh();
  }
  function route() {
    const [base,slug,id] = location.hash.slice(1).split('/');
    return {active:base === 'demo-camp', view:Object.hasOwn(labels,slug) ? slug : 'overview', id};
  }
  const nameOf = row => families[row.family].dancers[row.dancer];
  const roster = id => rows.filter(row => row.session === id && row.stage === 'confirmed');
  const open = id => sessions[id].capacity - roster(id).length;
  const placeText = num => num === 0 ? 'Full' : num + (num === 1 ? ' spot open' : ' spots open');
  function element(tag,text,cls) {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (cls) node.className = cls;
    return node;
  }
  function link(text,href,cls) {
    const node = element('a',text,cls); node.href = href; return node;
  }
  function fillSelect(select,choices,preferred) {
    const retained = preferred || select.value;
    select.replaceChildren(...choices.map(([value,label]) => new Option(label,value)));
    if (choices.some(([value]) => value === retained)) select.value = retained;
  }
  function card(id,selected) {
    const session = sessions[id], node = link('',path('sessions',id),'dc-card');
    if (selected === id) node.setAttribute('aria-current','page');
    const count = element('span',placeText(open(id)),'dc-pill');
    if (!open(id)) count.classList.add('dc-full');
    const heading = element('div',undefined,'dc-card-head');
    heading.append(element('small',session.focus),count);
    node.append(heading,element('h3',session.name),element('span',session.time,'dc-time'),element('p',session.story),element('span','Open roster','dc-action'));
    return node;
  }
  function lineList(id,items,empty) {
    byId(id).replaceChildren(...(items.length ? items : [element('p',empty,'dc-empty')]));
  }
  function entry(title,detail,action) {
    const row = element('div',undefined,'dc-row'), text = element('div');
    text.append(element('strong',title),element('span',detail)); row.append(text,action);
    return row;
  }
  function previewLink(row) { return link('Preview confirmation',path('families',row.id)); }
  function match(family,dancer,session,exceptId) {
    return rows.find(row => row.id !== exceptId && row.family === family && row.dancer === dancer && row.session === session);
  }
  function availability() {
    const family = control('family').value, dancer = control('dancer').value, session = control('session').value;
    if (!Object.hasOwn(sessions,session)) return;
    const existing = match(family,dancer,session), remaining = open(session);
    let message = placeText(remaining) + '. Tina reviews requests before assigning a spot.';
    if (existing) message = existing.stage === 'requested' ? 'This dancer already has a request for this session.' : 'This dancer is already on the roster for this session.';
    else if (!remaining) message = 'This session is full. Choose another session to request a spot.';
    byId('availability').textContent = message; byId('submit').disabled = Boolean(existing) || !remaining;
  }
  function registration(forSession) {
    fillSelect(control('family'),Object.entries(families).map(([id,family]) => [id,family.name]));
    fillSelect(control('dancer'),Object.entries(families[control('family').value].dancers));
    fillSelect(control('session'),sessionIds.map(id => [id,sessions[id].name + ' · ' + placeText(open(id))]),forSession);
    availability();
    lineList('request-list',rows.filter(row => row.stage === 'requested').map(row =>
      entry(nameOf(row) + ' · ' + families[row.family].name,sessions[row.session].name,link('Review request',path('sessions',row.session)))),'New family requests appear here for Tina to review.');
  }
  function showSession(id) {
    byId('session-cards').replaceChildren(...sessionIds.map(key => card(key,id)));
    const hasSession = Object.hasOwn(sessions,id);
    byId('sessions').classList.toggle('dc-selected',hasSession);
    byId('session-detail').hidden = !hasSession;
    if (!hasSession) return;
    const session = sessions[id], confirmed = roster(id);
    byId('session-title').textContent = session.name;
    byId('session-meta').textContent = session.time + ' · ' + confirmed.length + ' of ' + session.capacity + ' spots filled';
    byId('request-link').href = path('registration',id); byId('request-link').hidden = !open(id);
    lineList('review-list',rows.filter(row => row.session === id && row.stage === 'requested').map(row => {
      const action = element('button',open(id) ? 'Confirm spot' : 'Session full','dc-primary');
      action.type = 'button'; action.dataset.confirm = row.id; action.disabled = !open(id);
      return entry(nameOf(row),families[row.family].name,action);
    }),'No requests waiting for review.');
    lineList('roster-list',confirmed.reverse().map(row => entry(nameOf(row),families[row.family].name,previewLink(row))),'The first confirmed dancer will appear here.');
  }
  function showFamily(id) {
    const confirmed = rows.filter(row => row.stage === 'confirmed').reverse();
    const row = confirmed.find(item => item.id === id) || confirmed[0];
    byId('families').classList.toggle('dc-selected',Boolean(row && row.id === id));
    lineList('confirm-list',confirmed.map(item => {
      const node = link('',path('families',item.id),'dc-family-link');
      node.append(element('strong',nameOf(item) + ' · ' + families[item.family].name),element('span',sessions[item.session].name));
      if (item === row) node.setAttribute('aria-current','page');
      return node;
    }),'Confirmed registrations appear here.');
    byId('family-detail').hidden = !row; if (!row) return;
    const family = families[row.family], session = sessions[row.session];
    byId('family-heading').textContent = nameOf(row) + ' is on the roster';
    byId('to').textContent = 'To the ' + family.name;
    byId('greeting').textContent = 'Hello, ' + family.name + '!';
    byId('letter-body').textContent = 'We’ve saved a spot for ' + nameOf(row) + ' in ' + session.name + '. We’ll meet on ' + session.time + '.';
    byId('roster-link').href = path('sessions',row.session);
    move.dataset.booking = row.id;
    const options = sessionIds.filter(id => id !== row.session && open(id) > 0 && !match(row.family,row.dancer,id,row.id));
    fillSelect(destination,options.length ? options.map(id => [id,sessions[id].name + ' · ' + placeText(open(id))]) : [['','No other sessions available']]);
    destination.disabled = !options.length; byId('move').disabled = !options.length;
  }
  function render() {
    renderedHash = location.hash;
    const {active,view,id} = route(); if (!active) return;
    root.querySelector('#camp-workspace-title').textContent = labels[view][0]; byId('context').textContent = labels[view][1];
    byId('back').hidden = view === 'overview'; byId('status').textContent = '';
    for (const name of Object.keys(labels)) byId(name).hidden = name !== view;
    if (view === 'overview') {
      const count = rows.filter(row => row.stage === 'confirmed').length;
      const wren = rows.find(row => row.family === 'finch' && row.dancer === 'wren');
      const available = sessionIds.find(id => open(id) > 0), start = byId('start');
      if (wren) {
        const waiting = wren.stage === 'requested';
        byId('hero-story').textContent = waiting ? 'The Finch family’s request has arrived. Open Tina’s roster to review Wren’s spot in ' + sessions[wren.session].name + '.' : 'Wren is on the roster for ' + sessions[wren.session].name + '. Open the note the Finch family can take with them.';
        start.textContent = waiting ? 'Review Wren’s request' : 'See Wren’s confirmation';
        start.href = waiting ? path('sessions',wren.session) : path('families',wren.id);
      } else {
        byId('hero-story').textContent = available ? 'The Finch family would love a spot in ' + sessions[available].name + '. Help them request one, then open Tina’s roster to welcome Wren to camp.' : 'Every spot has a dancer. Open the rosters to see which families are joining the circle.';
        start.textContent = available ? 'Start Wren’s registration' : 'Open camp rosters';
        start.href = available ? path('registration',available) : path('sessions');
      }
      byId('pending-total').textContent = rows.length - count; byId('roster-total').textContent = count;
      byId('open-total').textContent = sessionIds.reduce((sum,id) => sum + open(id),0);
      byId('overview-cards').replaceChildren(...sessionIds.map(id => card(id)));
    } else if (view === 'registration') registration(id);
    else if (view === 'sessions') showSession(id);
    else showFamily(id);
  }
  async function update(change) {
    if (busy) return; busy = true;
    try {
      const apply = () => {
        if (storageAvailable) rows = read();
        const result = change();
        if (result.changed && storageAvailable) {
          try { localStorage.setItem(key,JSON.stringify(rows)); }
          catch { storageAvailable = false; }
        }
        if (result.route) location.hash = result.route;
        render(); byId('status').textContent = result.message;
      };
      if (navigator.locks?.request) await navigator.locks.request(key,apply);
      else apply();
    } finally { busy = false; }
  }
  control('family').addEventListener('change',() => {
    fillSelect(control('dancer'),Object.entries(families[control('family').value].dancers)); availability();
  });
  byId('start').addEventListener('click',() => {
    if (!byId('start').hash.startsWith(path('registration'))) return;
    fillSelect(control('family'),Object.entries(families).map(([id,family]) => [id,family.name]),'finch');
    fillSelect(control('dancer'),Object.entries(families.finch.dancers),'wren');
  });
  form.addEventListener('change',availability);
  form.addEventListener('submit',event => {
    event.preventDefault();
    const family = control('family').value, dancer = control('dancer').value, session = control('session').value;
    if (!Object.hasOwn(families,family) || !Object.hasOwn(families[family].dancers,dancer) || !Object.hasOwn(sessions,session)) return;
    update(() => {
      if (match(family,dancer,session)) return {message:'This dancer already has a registration for that session.'};
      if (open(session) < 1) return {message:'This session just filled. Choose another camp session.'};
      const id = globalThis.crypto?.randomUUID?.() || 'request-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
      const row = {id,family,dancer,session,stage:'requested'}; rows.push(row);
      return {changed:true,route:path('sessions',session),message:nameOf(row) + '’s request is ready for Tina to review.'};
    });
  });
  byId('review-list').addEventListener('click',event => {
    const button = event.target.closest('[data-confirm]'); if (!button) return;
    update(() => {
      const row = rows.find(item => item.id === button.dataset.confirm);
      if (!row || row.stage !== 'requested') return {message:'The roster is up to date.'};
      if (open(row.session) < 1) return {message:'This session has filled.'};
      row.stage = 'confirmed';
      return {changed:true,message:nameOf(row) + ' is on the roster. Their family confirmation is ready to preview.'};
    });
  });
  move.addEventListener('submit',event => {
    event.preventDefault(); const id = move.dataset.booking, target = destination.value;
    update(() => {
      const row = rows.find(item => item.id === id && item.stage === 'confirmed');
      if (!row || !Object.hasOwn(sessions,target) || row.session === target || !open(target) || match(row.family,row.dancer,target,id))
        return {message:'That move is unavailable. Check the session options.'};
      const previous = sessions[row.session].name; row.session = target;
      return {changed:true,route:path('families',id),message:nameOf(row) + ' moved to ' + sessions[target].name + '. Their spot in ' + previous + ' is open again.'};
    });
  });
  byId('reset').addEventListener('click',() => {
    if (window.confirm('Reset sample families, registrations and rosters?')) update(() => {
      rows = fresh(); form.reset(); return {changed:true,route:'#demo-camp',message:'Sample registrations restored.'};
    });
  });
  window.addEventListener('hashchange',() => { if (location.hash !== renderedHash) render(); });
  window.addEventListener('storage',event => {
    if (event.key !== key && event.key !== null) return;
    rows = read(); render();
  });
  render();
})();

(() => {
  'use strict';
  const opening = document.getElementById('opening');
  const owner = opening?.querySelector('.traveler');
  const backdrop = opening?.querySelector('.landscape');
  const landscape = backdrop?.matches('img') ? backdrop : backdrop?.querySelector('img');
  const paper = opening?.querySelector('#pigment-wash');
  const ink = paper?.getContext('2d');
  const skip = opening?.querySelector('#skip-opening');
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const unboot = () => document.documentElement.classList.remove('wash-boot');
  if (!owner || !landscape || !ink || (location.hash && location.hash !== '#opening') || reduced.matches) { unboot(); return; }

  const clamp = x => Math.max(0, Math.min(1, x));
  const mix = (a,b,t) => a + (b-a)*t;
  function smooth(a,b,x) { const t = clamp((x-a)/(b-a)); return t*t*(3-2*t); }
  function glide(a,b,x) { const t = clamp((x-a)/(b-a)); return t*t*t*(t*(t*6-15)+10); }
  function grain(x,y) {
    let n = Math.imul(x ^ 173, 374761393) + Math.imul(y ^ 89, 668265263);
    n = Math.imul(n ^ (n >>> 13), 1274126177);
    return ((n ^ (n >>> 16)) >>> 0) / 4294967295;
  }
  function field(x,y) {
    const ix=Math.floor(x), iy=Math.floor(y), fx=smooth(0,1,x-ix), fy=smooth(0,1,y-iy);
    return mix(mix(grain(ix,iy),grain(ix+1,iy),fx),mix(grain(ix,iy+1),grain(ix+1,iy+1),fx),fy);
  }
  function crop(width,height) {
    const iw=landscape.naturalWidth, ih=landscape.naturalHeight;
    const s=Math.max(width/iw,height/ih);
    const spanX=width/(s*iw), spanY=height/(s*ih);
    const pos=getComputedStyle(landscape).objectPosition.split(/\s+/);
    const fraction=(v) => v?.endsWith('%') ? parseFloat(v)/100 : .5;
    return {spanX,spanY,x:(1-spanX)*fraction(pos[0]),y:(1-spanY)*fraction(pos[1])};
  }

  // Three wet passes follow the shapes in the original painting. A very thin
  // first stain precedes the richer color; darker foliage holds its detail
  // until the foreground pass, even where a branch extends into the sky.
  function mixPigments(width,height,frame) {
    const density=Math.min(.9,500/Math.max(width,height));
    const w=paper.width=Math.max(1,Math.round(width*density));
    const h=paper.height=Math.max(1,Math.round(height*density));
    let source;
    try {
      const sample=document.createElement('canvas');
      sample.width=w; sample.height=h;
      const ctx=sample.getContext('2d',{willReadFrequently:true});
      ctx.drawImage(landscape,frame.x*landscape.naturalWidth,frame.y*landscape.naturalHeight,
        frame.spanX*landscape.naturalWidth,frame.spanY*landscape.naturalHeight,0,0,w,h);
      source=ctx.getImageData(0,0,w,h).data;
    } catch { /* The authored hills also work when sampling is unavailable. */ }
    const pixels=ink.createImageData(w,h);
    const arrival=new Float32Array(w*h), texture=new Uint8Array(w*h);
    for (let y=0;y<h;y++) for (let x=0;x<w;x++) {
      const k=y*w+x, screenX=(x+.5)/w, screenY=(y+.5)/h;
      const u=frame.x+frame.spanX*screenX, v=frame.y+frame.spanY*screenY;
      const irregular=.071*(field(u*13,v*10)-.5)+.047*(field(u*31,v*24)-.5)+.016*(grain(x,y)-.5);
      const ridge=.44-.036*Math.sin(4.8*u);
      const ridgeline=.105+.34*Math.abs(screenX-.50)+.67*Math.abs(v-ridge);
      const wooded=.31+.26*Math.abs(screenX-.62)+.62*Math.abs(v-(.58+.08*Math.sin(u*6)));
      const rock=.53+.31*Math.abs(screenX-.68)+.52*Math.abs(v-(.83-.11*u));
      let time=mix(ridgeline,wooded,smooth(ridge+.021,ridge+.11,v));
      time=mix(time,rock,smooth(.62+.087*(1-u),.73+.09*(1-u),v));
      if (source) {
        const j=k*4, luma=.22*source[j]+.68*source[j+1]+.10*source[j+2];
        const silhouette=Math.max(smooth(.70,.86,u)*(1-smooth(.58,.76,v)),
          (1-smooth(.16,.23,u))*smooth(.50,.63,v));
        const pigment=silhouette*(1-smooth(92,199,luma));
        time=mix(time,Math.max(time,.58+.15*Math.abs(v-.48)+.13*Math.abs(screenX-.5)),pigment);
      }
      arrival[k]=time+irregular;
      texture[k]=Math.round(3.5*grain(x,y)+2.5*field(x*.10,y*.17));
    }
    return function draw(progress) {
      for(let i=0;i<arrival.length;i++) {
        const d=progress-arrival[i], j=i*4;
        if(d>.16) { pixels.data[j+3]=0; continue; }
        const stain=.24*smooth(-.103,.003,d)+.60*smooth(-.013,.079,d)+.16*smooth(.047,.145,d);
        const edge=smooth(-.068,-.008,d)*(1-smooth(.009,.065,d));
        pixels.data[j]=251-texture[i]-18*edge;
        pixels.data[j+1]=250-texture[i]-12*edge;
        pixels.data[j+2]=242-texture[i]-13*edge;
        pixels.data[j+3]=255*(1-stain);
      }
      ink.putImageData(pixels,0,0);
    };
  }

  // Re-sample the intact painting. Wind flexes the foliage at its painted
  // coordinates, falling to zero where each bough joins the trunk.
  function makeSceneMotion(width,height,frame) {
    const surface=document.createElement('canvas');
    surface.className='landscape-motion';
    surface.setAttribute('aria-hidden','true');
    const gl=surface.getContext('webgl',{alpha:false,antialias:false,powerPreference:'low-power',depth:false,stencil:false});
    if(!gl) return null;
    const vertex='attribute vec2 a; varying vec2 screen; void main(){screen=vec2((a.x+1.)*.5,(1.-a.y)*.5);gl_Position=vec4(a,0.,1.);}';
    const fragment=`
      precision highp float;
      uniform sampler2D art;
      uniform vec4 cropBox;
      uniform float time, retreat, wind;
      varying vec2 screen;
      void main() {
        vec2 sourceUV=cropBox.xy+screen*cropBox.zw;
        float ground=smoothstep(.41,.87,sourceUV.y);
        float depth=mix(.060,.142,ground);
        vec2 shot=(screen-vec2(.5))/(1.+depth*retreat)+vec2(.5);
        shot+=vec2(-.011-.013*ground,.014+.007*ground)*retreat;
        vec2 uv=cropBox.xy+shot*cropBox.zw;
        float reach=clamp((.959-uv.x)/.19,0.,1.);
        float bough=smoothstep(.705,.764,uv.x)*(1.-smoothstep(.46,.665,uv.y))*reach*reach;
        float gust=sin(time*1.24+.52*sin(time*.66));
        uv.y+=wind*bough*(.0037*gust+.0014*sin(2.13*time+uv.y*27.)+.0005*sin(time*2.8+uv.x*42.));
        uv.x+=wind*bough*.0012*sin(time*1.09-uv.y*11.);
        float left1=(1.-smoothstep(.023,.075,abs(uv.x-.056)))*smoothstep(.49,.555,uv.y)*(1.-smoothstep(.56,.87,uv.y));
        float left2=(1.-smoothstep(.024,.072,abs(uv.x-.148)))*smoothstep(.55,.63,uv.y)*(1.-smoothstep(.63,.92,uv.y));
        uv.x+=wind*(left1*.0037*sin(time*1.08+.72)+left2*.0033*sin(time*1.31-.5));
        uv.y+=wind*(left1+left2)*.00055*sin(time*2.04+uv.x*21.);
        gl_FragColor=texture2D(art,clamp(uv,0.,1.));
      }`;
    const shaders=[];
    let program,buffer,texture;
    function dispose() {
      surface.remove();
      if(texture) gl.deleteTexture(texture);
      if(buffer) gl.deleteBuffer(buffer);
      if(program) gl.deleteProgram(program);
      shaders.forEach(s=>gl.deleteShader(s));
      gl.getExtension('WEBGL_lose_context')?.loseContext();
    }
    try {
      for(const [kind,source] of [[gl.VERTEX_SHADER,vertex],[gl.FRAGMENT_SHADER,fragment]]) {
        const shader=gl.createShader(kind);
        shaders.push(shader); gl.shaderSource(shader,source); gl.compileShader(shader);
        if(!gl.getShaderParameter(shader,gl.COMPILE_STATUS)) throw new Error('Uncompiled landscape shader');
      }
      program=gl.createProgram();
      shaders.forEach(shader=>gl.attachShader(program,shader)); gl.linkProgram(program);
      if(!gl.getProgramParameter(program,gl.LINK_STATUS)) throw new Error('Unlinked landscape shader');
      gl.useProgram(program);
      const density=Math.min(devicePixelRatio||1,1.5,1920/Math.max(width,height));
      surface.width=Math.round(width*density); surface.height=Math.round(height*density);
      gl.viewport(0,0,surface.width,surface.height);
      buffer=gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER,buffer);
      gl.bufferData(gl.ARRAY_BUFFER,new Float32Array([-1,-1,3,-1,-1,3]),gl.STATIC_DRAW);
      const a=gl.getAttribLocation(program,'a');
      gl.enableVertexAttribArray(a); gl.vertexAttribPointer(a,2,gl.FLOAT,false,0,0);
      texture=gl.createTexture(); gl.bindTexture(gl.TEXTURE_2D,texture);
      gl.texParameteri(gl.TEXTURE_2D,gl.TEXTURE_WRAP_S,gl.CLAMP_TO_EDGE);
      gl.texParameteri(gl.TEXTURE_2D,gl.TEXTURE_WRAP_T,gl.CLAMP_TO_EDGE);
      gl.texParameteri(gl.TEXTURE_2D,gl.TEXTURE_MIN_FILTER,gl.LINEAR);
      gl.texParameteri(gl.TEXTURE_2D,gl.TEXTURE_MAG_FILTER,gl.LINEAR);
      gl.texImage2D(gl.TEXTURE_2D,0,gl.RGB,gl.RGB,gl.UNSIGNED_BYTE,landscape);
      gl.uniform4f(gl.getUniformLocation(program,'cropBox'),frame.x,frame.y,frame.spanX,frame.spanY);
      const clock=gl.getUniformLocation(program,'time');
      const camera=gl.getUniformLocation(program,'retreat');
      const gust=gl.getUniformLocation(program,'wind');
      const draw=(seconds,retreat,strength,opacity) => {
        gl.uniform1f(clock,seconds); gl.uniform1f(camera,retreat); gl.uniform1f(gust,strength);
        gl.drawArrays(gl.TRIANGLES,0,3);
        surface.style.opacity=opacity.toFixed(3);
      };
      draw(0,1,0,1);
      backdrop.after(surface);
      surface.addEventListener('webglcontextlost',()=>surface.remove(),{once:true});
      return {draw,dispose};
    } catch { dispose(); return null; }
  }

  let playing=false, started=false, dead=false, raf=0, waitTimer=0, motion;
  let leafFlight;
  function flyLeaf() {
    const leaf = opening.querySelector('#identity .big-leaf');
    if (!leaf?.animate || reduced.matches) return;
    const bounds = leaf.getBoundingClientRect();
    const dx = innerWidth - bounds.left;
    const dy = Math.min(bounds.top * .7, bounds.height * 1.4);
    // Turn as the leaf crosses the ridge, then settle beside the carved E.
    const path = [
      [0, 1.05, -.55, -102, .66], [.16, .78, -.86, -138, .56],
      [.3, .57, -.90, -205, .64], [.44, .36, -.71, -150, .61],
      [.56, .19, -.88, -98, .7], [.64, .075, -.69, -41, .79],
      [.74, -.022, -.13, 13, .95], [.81, .013, .06, -6, 1.02],
      [.89, -.003, -.015, 2, .996], [1, 0, 0, 0, 1],
    ];
    leafFlight = leaf.animate(path.map(([offset, x, y, rotation, size]) => ({
      offset, transform: 'translate(' + x * dx + 'px,' + y * dy + 'px) rotate(' + rotation + 'deg) scale(' + size + ')'
    })), { duration: 2210, easing: 'cubic-bezier(.22,.25,.32,.94)' });
  }
  const set=(key,value) => opening.style.setProperty(key,value);
  function shot(x,y,zoom) {
    set('--shot-x',x.toFixed(2)+'px'); set('--shot-y',y.toFixed(2)+'px'); set('--shot-zoom',zoom.toFixed(5));
  }
  function stop() {
    dead=true; playing=false;
    leafFlight?.cancel();
    clearTimeout(waitTimer); cancelAnimationFrame(raf);
    opening.classList.remove('wash-opening');
    unboot();
    if(document.activeElement===skip) opening.querySelector('.journey,.topbar a')?.focus({preventScroll:true});
    motion?.dispose(); motion=null;
  }
  function visible() {
    const r=opening.getBoundingClientRect();
    return r.bottom>0 && r.top<window.innerHeight;
  }
  async function begin() {
    if(started || dead || document.hidden || !visible() || reduced.matches) return;
    started=true; playing=true; unboot();
    const bounds=opening.getBoundingClientRect();
    // The initial and final position use the same center and transform origin.
    const initially=owner.getBoundingClientRect();
    const center=(box) => [bounds.left+bounds.width*.50-box.left-box.width/2,
      bounds.top+bounds.height*.50-box.top-box.height/2];
    const initialCenter=center(initially);
    const startZoom=(w,h) => Math.max(1,Math.min(1.72,.83*bounds.width/Math.max(1,w),.77*bounds.height/Math.max(1,h)));
    shot(...initialCenter,startZoom(initially.width,initially.height));
    opening.classList.add('wash-opening');
    paper.width=paper.height=1;
    ink.fillStyle='#f8f7ef'; ink.fillRect(0,0,1,1);
    try {
      await Promise.race([Promise.all([landscape,owner].map(i=>i.decode?.())),
        new Promise(resolve=>{waitTimer=setTimeout(resolve,1900);})]);
      clearTimeout(waitTimer);
      if(dead) return;
      if(![landscape,owner].every(i=>i.complete&&i.naturalWidth)) { stop(); return; }
      shot(0,0,1);
      const final=owner.getBoundingClientRect(), [dx,dy]=center(final);
      const zoom=startZoom(final.width,final.height);
      shot(dx,dy,zoom);
      const width=bounds.width,height=bounds.height;
      const frame=crop(width,height);
      const pigment=mixPigments(width,height,frame);
      pigment(-.25);
      motion=makeSceneMotion(width,height,frame);
      const origin=performance.now(), duration=6150;
      let lastPaint=-100, lastCamera=-100;
      function tick(now) {
        if(dead) return;
        const elapsed=(now-origin)/1000, t=clamp((now-origin)/duration);
        const travel=glide(.115,.83,t), pull=glide(.105,.875,t);
        if(playing) {
          shot(dx*(1-travel)+width*.016*Math.sin(Math.PI*travel),
            dy*(1-travel)-height*.05*Math.sin(Math.PI*travel),1+(zoom-1)*(1-pull));
          set('--back-zoom',(1+.094*(1-pull)).toFixed(5));
          set('--back-x',(width*.014*(1-pull)).toFixed(2)+'px');
          set('--back-y',(-height*.013*(1-pull)).toFixed(2)+'px');
          set('--mist-amount',smooth(.42,.87,t).toFixed(3));
          const logo=smooth(.735,.925,t), line=smooth(.815,.986,t);
          if (logo > 0 && !leafFlight) flyLeaf();
          set('--identity-visible',logo>0?'visible':'hidden'); set('--identity-amount',logo.toFixed(3));
          set('--identity-rise',((1-logo)*13).toFixed(2)+'px');
          set('--details-visible',line>0?'visible':'hidden'); set('--details-amount',line.toFixed(3));
          set('--details-rise',((1-line)*8).toFixed(2)+'px');
          if(now-lastPaint>=32) {
            pigment(mix(-.14,1.17,smooth(.115,.885,t)));
            lastPaint=now;
          }
          if(t===1) {
            playing=false;
            opening.classList.remove('wash-opening');
            if(document.activeElement===skip) opening.querySelector('.journey,.topbar a')?.focus({preventScroll:true});
          }
        }
        if(now-lastCamera>=32 && motion) {
          const wind=smooth(.38,2.75,elapsed)*(1-smooth(7.6,10.0,elapsed));
          motion.draw(elapsed,1-pull,wind,1-smooth(9.55,10.15,elapsed));
          lastCamera=now;
        }
        if(elapsed>=10.2 || (!playing && !motion)) { stop(); return; }
        raf=requestAnimationFrame(tick);
      }
      raf=requestAnimationFrame(tick);
    } catch { stop(); }
  }
  skip?.addEventListener('click',stop);
  opening.addEventListener('slidechange',stop,{once:true});
  document.addEventListener('keydown',e=>{ if(e.key==='Escape'&&playing) stop(); });
  document.addEventListener('visibilitychange',()=>{
    if(document.hidden&&started) stop();
    else if(!document.hidden) begin();
  });
  reduced.addEventListener('change',()=>{ if(reduced.matches) stop(); });
  window.addEventListener('pagehide',stop,{once:true});
  if('IntersectionObserver' in window) new IntersectionObserver(([entry])=>{
    if(entry.isIntersecting) begin();
    else if(started) stop();
  }).observe(opening);
  if('ResizeObserver' in window) {
    let previousWidth=opening.clientWidth;
    const observer=new ResizeObserver(()=>{
      if(started && Math.abs(opening.clientWidth-previousWidth)>3) { stop(); observer.disconnect(); }
      previousWidth=opening.clientWidth;
    });
    observer.observe(opening);
  }
  begin();
})();

(() => {
  const hero = document.getElementById('opening');
  const slides = [...hero.querySelectorAll('[aria-roledescription="slide"]')];
  const picker = hero.querySelector('.banner-dots');
  const motion = matchMedia('(prefers-reduced-motion: reduce)');
  const cycleMs = 6000;
  const dissolveMs = 1600;
  let inView = true;
  let opening = hero.classList.contains('wash-opening');
  let current = 0;
  let timer;
  let finishTransition;

  const dots = slides.map((slide, index) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.setAttribute('aria-label', 'Show slide ' + (index + 1) + ' of ' + slides.length + ', ' + slide.getAttribute('aria-label'));
    button.setAttribute('aria-controls', slide.id);
    if (index === current) button.setAttribute('aria-current', 'true');
    button.addEventListener('click', () => selectSlide(index));
    return picker.appendChild(button);
  });

  function selectSlide(index) {
    if (index === current) {
      schedule();
      return;
    }
    finishTransition?.();
    hero.dispatchEvent(new Event('slidechange'));
    const previous = slides[current];
    dots[current].removeAttribute('aria-current');
    current = index;
    const next = slides[current];
    dots[current].setAttribute('aria-current', 'true');
    previous.inert = true;
    previous.setAttribute('aria-hidden', 'true');
    next.hidden = false;
    next.style.zIndex = '1';
    const animations = [];
    function settle() {
      for (const animation of animations) {
        animation.onfinish = null;
        animation.cancel();
      }
      previous.hidden = true;
      previous.inert = false;
      previous.removeAttribute('aria-hidden');
      next.style.removeProperty('z-index');
      finishTransition = null;
    }
    if (next.animate && !motion.matches) {
      const outgoingCopy = previous.querySelector('.hero-message, .product-copy');
      const incomingCopy = next.querySelector('.hero-message, .product-copy');
      const outgoing = outgoingCopy.animate([{opacity: 1}, {opacity: 0}], {duration: 350, fill: 'forwards'});
      const incoming = incomingCopy.animate([{opacity: 0}, {opacity: 1}], {duration: 620, delay: 520, fill: 'both'});
      const dissolve = next.animate([{opacity: 0}, {opacity: 1}], {duration: dissolveMs, easing: 'ease-in-out'});
      animations.push(outgoing, incoming, dissolve);
      finishTransition = settle;
      dissolve.onfinish = settle;
    } else {
      settle();
    }
    schedule();
  }
  function schedule() {
    clearTimeout(timer);
    if (opening || motion.matches || !inView || document.hidden ||
        hero.closest('[hidden]') || hero.querySelector('a:focus-visible, button:focus-visible')) return;
    timer = setTimeout(() => selectSlide((current + 1) % slides.length), cycleMs);
  }
  new MutationObserver(() => {
    const nowOpening = hero.classList.contains('wash-opening');
    if (opening === nowOpening) return;
    opening = nowOpening;
    schedule();
  }).observe(hero, {attributes: true, attributeFilter: ['class']});
  if ('IntersectionObserver' in window) {
    new IntersectionObserver(([entry]) => {
      inView = entry.isIntersecting;
      schedule();
    }, {threshold: .15}).observe(hero);
  }
  hero.addEventListener('focusin', schedule);
  hero.addEventListener('focusout', () => setTimeout(schedule, 0));
  motion.addEventListener('change', () => {
    if (motion.matches) finishTransition?.();
    schedule();
  });
  document.addEventListener('visibilitychange', schedule);
  window.addEventListener('pagehide', () => clearTimeout(timer));
  window.addEventListener('pageshow', schedule);
  schedule();
})();
