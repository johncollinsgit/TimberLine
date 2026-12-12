const vendors = @js($vendors);
const applications = @js($applicants);
const visitor = one('[data-board="visitor"]');
const owner = one('[data-board="owner"]');
const spaces = [...owner.querySelectorAll('[data-booth]')].map(button => button.dataset.booth);
const selected = {visitor:'B12', owner:'B12'};
const stops = new Set();
const ledger = one('[data-ledger]');
const review = one('[data-review]');
const intake = one('[data-intake]');
const paid = one('[data-paid]');
const papers = one('[data-papers]');
const message = one('[data-message]');
const who = booth => vendors.find(vendor => vendor.booth === booth);
const free = () => spaces.filter(space => !who(space));
const fee = 55;
let submitted = false;
function options(select, labels, index = 0) {
    select.replaceChildren(...labels.map((label,i) => new Option(label,i)));
    select.selectedIndex = index;
}
function openBooths(select) {
    const choices = free().map(label => new Option(label,label));
    select.replaceChildren(...choices);
    select.disabled = !choices.length;
}
function showBoard(board) {
    const key = board.dataset.board;
    const current = selected[key];
    const maker = who(current);
    for (const button of board.querySelectorAll('[data-booth]')) {
        const booth = button.dataset.booth;
        const occupant = who(booth);
        button.toggleAttribute('data-open', !occupant);
        button.setAttribute('aria-pressed', String(current === booth));
        button.setAttribute('aria-label', booth+' · '+(occupant?.name || 'Open booth'));
        button.querySelector('span').textContent = occupant?.craft || 'Open';
    }
    board.querySelector('[data-occupied]').textContent = (spaces.length-free().length)+' of '+spaces.length+' filled';
    board.querySelector('[data-selected-maker]').textContent = (maker?.name || 'Open booth')+' · '+current;
    board.querySelector('[data-selected-goods]').textContent = maker?.goods || 'No maker assigned yet.';
    if (board === visitor) {
        one('[data-soap-link]').hidden = !maker?.soap;
        const stop = one('[data-save-booth]');
        stop.hidden = !maker;
        stop.setAttribute('aria-pressed', String(stops.has(maker)));
        stop.textContent = stops.has(maker) ? 'Saved ✓' : 'Save stop';
        one('[data-itinerary]').hidden = !stops.size;
        one('[data-itinerary]').textContent = 'My stops · '+[...stops].map(v => v.booth+' '+v.name).join(' · ');
    } else {
        const choice = one('[data-move-choice]');
        openBooths(choice);
        choice.closest('label').hidden = one('[data-move]').hidden = !maker || choice.disabled;
    }
}
function sheet() {
    const vendor = vendors[ledger.selectedIndex];
    paid.checked = vendor.paid;
    papers.checked = vendor.papers;
    const location = vendor.booth ? 'Booth '+vendor.booth : 'Awaiting booth assignment';
    one('[data-balance]').textContent = location+' · '+(vendor.paid ? 'Paid in demo' : '$55 due')+' · '+(vendor.papers ? 'Agreement reviewed' : 'Agreement needed');
    const todos = [];
    if (!vendor.paid) todos.push('pay the $55 booth fee');
    if (!vendor.papers) todos.push('return your vendor agreement');
    const note = message.value === 'arrival'
        ? 'Please arrive at the east gate at 7:30 am on Saturday. '+(vendor.booth ? 'Your booth is '+vendor.booth+'.' : 'We’ll share your booth number once it’s assigned.')
        : todos.length ? 'Please '+todos.join(' and ')+' before Friday.' : 'Your fee and paperwork are complete. See you Saturday!';
    one('[data-preview]').textContent = 'Hi '+vendor.name+', thanks for joining Fern Hollow Market. '+note;
    const receipts = vendors.filter(v => v.paid).length;
    one('[data-count-confirmed]').textContent = vendors.length;
    one('[data-count-paid]').textContent = money(fee * receipts);
    one('[data-count-due]').textContent = money(fee * (vendors.length - receipts));
}
function renderReview() {
    const app = applications[review.selectedIndex];
    one('[data-app-name]').textContent = app.name;
    one('[data-photo]').src = '/images/marketplace/categories/'+app.photo+'.jpg';
    one('[data-app-goods]').textContent = app.goods;
    one('[data-proposal]').textContent = app.proposal;
    one('[data-decision]').textContent = app.booth ? 'Confirmed · Booth '+app.booth : (app.status || 'Awaiting review');
    one('[data-review-actions]').hidden = app.status === 'Confirmed';
    one('[data-confirm-step]').hidden = app.status !== 'Accepted';
    one('[data-assign-step]').hidden = app.status !== 'Confirmed' || !!app.booth;
    openBooths(one('[data-available]'));
    one('[data-assign]').disabled = !free().length;
    one('[data-confirm-vendor]').disabled = vendors.length >= spaces.length;
    one('[data-confirm-vendor]').textContent = vendors.length >= spaces.length ? 'All spaces claimed' : 'Simulate maker confirmation';
    for (const vote of all('[data-vote]')) vote.disabled = app.status === vote.dataset.vote;
}
function renderMarket(index = ledger.selectedIndex) {
    options(ledger, vendors.map(v => v.name),index);
    const directory = one('[data-directory]');
    directory.replaceChildren();
    for (const vendor of vendors.filter(v => v.booth)) {
        const row = document.createElement('div');
        row.className = 'try-row try-divider';
        const name = document.createElement('strong');
        name.textContent = vendor.name;
        const jump = document.createElement('button');
        jump.className = 'try-link';
        jump.textContent = 'Find '+vendor.booth;
        jump.onclick = () => {
            selected.visitor = vendor.booth;
            showBoard(visitor);
            visitor.querySelector('[aria-pressed="true"][data-booth]').focus();
            visitor.scrollIntoView({block:'center'});
        };
        row.append(name, jump);
        directory.append(row);
    }
    showBoard(visitor);
    showBoard(owner);
    sheet();
    renderReview();
}
on('[data-booth]', button => {
    const board = button.closest('[data-board]');
    selected[board.dataset.board] = button.dataset.booth;
    showBoard(board);
    if (board === owner && who(selected.owner)) {
        ledger.selectedIndex = vendors.indexOf(who(selected.owner));
        sheet();
    }
});
on('[data-move]', () => {
    const maker = who(selected.owner);
    const destination = one('[data-move-choice]').value;
    if (!maker || !free().includes(destination)) return;
    if (selected.visitor === maker.booth) selected.visitor = destination;
    maker.booth = selected.owner = destination;
    renderMarket(vendors.indexOf(maker));
    notice('Moved '+maker.name+' to '+destination+'.');
});
on('[data-save-booth]', () => {
    const maker = who(selected.visitor);
    if (stops.has(maker)) stops.delete(maker);
    else if (maker) stops.add(maker);
    showBoard(visitor);
});
on('[data-save-event]', button => {
    const save = button.getAttribute('aria-pressed') !== 'true';
    button.setAttribute('aria-pressed',String(save));
    button.textContent = save ? 'Saved ✓' : 'Save market';
    notice(save ? 'Market saved in this demo.' : 'Market removed from your demo plan.');
});
on('[data-vote]', button => {
    applications[review.selectedIndex].status = button.dataset.vote;
    renderReview();
});
on('[data-confirm-vendor]', () => {
    const app = applications[review.selectedIndex];
    if (app.status !== 'Accepted' || vendors.length >= spaces.length) return;
    Object.assign(app,{status:'Confirmed',paid:false,papers:false});
    vendors.push(app);
    renderMarket(vendors.length-1);
});
on('[data-assign]', () => {
    const app = applications[review.selectedIndex];
    const booth = one('[data-available]').value;
    if (app.status !== 'Confirmed' || app.booth || !free().includes(booth)) return;
    app.booth = selected.owner = booth;
    renderMarket(vendors.indexOf(app));
    notice('Assigned '+app.name+' to '+booth+'.');
});
review.onchange = renderReview;
ledger.onchange = message.onchange = sheet;
paid.onchange = papers.onchange = () => {
    Object.assign(vendors[ledger.selectedIndex],{paid: paid.checked, papers: papers.checked});
    sheet();
};
function signup() {
    const copy = {
        listing:'This event is listed for visitors. No vendor applications are collected here.',
        external:'The organizer uses a separate registration site. External links are disabled in this demo.',
        invite:'Vendor participation is by invitation only.',
        hosted:'Makers can apply here. Try a prefilled sample submission.'
    };
    const full = vendors.length >= spaces.length;
    one('[data-how]').textContent = one('[data-mode-copy]').textContent = intake.value === 'hosted' && full
        ? 'All booths are claimed. The sample application is closed.' : copy[intake.value];
    one('[data-apply]').hidden = intake.value !== 'hosted' || full;
    one('[data-apply]').textContent = submitted ? 'View demo application' : 'Try applying';
}
intake.onchange = signup;
one('[data-confirm-vendor]').addEventListener('click',signup);
on('[data-apply]', () => {
    if (submitted) { review.selectedIndex = applications.length-1; renderReview(); view('workspace',true); }
    else openDialog('[data-application]');
});
on('[data-submit-sample]', () => {
    if (submitted) return;
    submitted = true;
    applications.push({name:'Juniper Bench', craft:'Jewelry', goods:'Hammered brass earrings and pendants', proposal:'I make each piece by hand and bring my own display racks.', photo:'jewelry'});
    options(review,applications.map(app => app.name),applications.length-1);
    one('[data-application]').close();
    renderReview();
    signup();
    view('workspace', true);
    review.focus();
});
options(review,applications.map(app => app.name));
renderMarket(vendors.findIndex(v => v.soap));
signup();
