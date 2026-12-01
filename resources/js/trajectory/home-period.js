export const homeViews = ['overview','home-transactions','home-pies','home-bills','home-review'];
export const isHomeView = view => homeViews.includes(view);

const namedPeriods = {day:'Today',week:'Week',quarter:'Quarter',year:'Year',all:'All history',custom:'Date range'};
const rangeDates = new Intl.DateTimeFormat('en-US',{month:'short',day:'numeric',year:'numeric',timeZone:'UTC'});

export function monthRange(month, offset = 0) {
  if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(month)) return null;
  const [year, index] = month.split('-').map(Number);
  if (year < 1000 || year > 9999) return null;
  const start = new Date(Date.UTC(year, index - 1 + offset, 1));
  if (start.getUTCFullYear() < 1000 || start.getUTCFullYear() > 9999) return null;
  const end = new Date(Date.UTC(start.getUTCFullYear(), start.getUTCMonth() + 1, 0));
  return {start:start.toISOString().slice(0,10), end:end.toISOString().slice(0,10)};
}

export function initHomeNavigation(root, {onView, onMonth, onCurrentMonth}) {
  const tabs = root.querySelector('#tr-home-tabs'), nav = root.querySelector('#tr-month-nav');
  const picker = root.querySelector('#tr-month-picker'), content = root.querySelector('#tr-content');
  const viewChoice = root.querySelector('#tr-home-choice'), viewPicker = root.querySelector('#tr-home-view-picker');
  const compact = root.ownerDocument.defaultView.matchMedia('(max-width: 900px)');
  viewPicker.addEventListener('change', () => onView(viewPicker.value));
  const buttons = [...tabs.querySelectorAll('[data-home-view]')];
  const arrows = [root.querySelector('#tr-month-prev'), root.querySelector('#tr-month-next')];
  for (const [index, button] of arrows.entries()) {
    button.addEventListener('click', () => {
      const range = monthRange(picker.value, index ? 1 : -1);
      if (range) onMonth(range.start.slice(0,7));
    });
  }
  const chooser = nav.querySelector('#tr-calendar-chooser'), form = chooser.querySelector('form');
  const closeChooser = (focus = true) => {
    if (chooser.hidden) return;
    chooser.hidden=true;picker.setAttribute('aria-expanded','false');
    if (focus) picker.focus({preventScroll:true});
  };
  picker.addEventListener('click', () => {
    if (!chooser.hidden) {closeChooser();return;}
    const [year, month] = picker.value.split('-');
    form.elements.year.value=year;form.elements.month.value=month;
    chooser.hidden=false;picker.setAttribute('aria-expanded','true');form.elements.month.focus();
  });
  form.addEventListener('submit', event => {
    event.preventDefault();
    const month = form.elements.year.value + '-' + form.elements.month.value;
    if (monthRange(month)) {closeChooser();onMonth(month);}
  });
  chooser.querySelector('[data-current-calendar]').addEventListener('click', () => {
    closeChooser();
    onCurrentMonth();
  });
  chooser.querySelector('[data-close-calendar]').addEventListener('click',()=>closeChooser());
  chooser.addEventListener('keydown',event=>{if(event.key==='Escape'){event.preventDefault();closeChooser();}});
  for (const type of ['pointerdown','focusin']) root.ownerDocument.addEventListener(type,event=>{
    if (!chooser.contains(event.target) && !picker.contains(event.target)) closeChooser(false);
  });
  tabs.addEventListener('click', event => {
    const button = event.target.closest('[data-home-view]');
    if (button) onView(button.dataset.homeView);
  });
  tabs.addEventListener('keydown', event => {
    const index = buttons.indexOf(event.target);
    if (index < 0 || !['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) return;
    event.preventDefault();
    const next = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1
      : (index + (event.key === 'ArrowRight' ? 1 : -1) + buttons.length) % buttons.length;
    buttons[next].focus();buttons[next].click();
  });
  function syncPanel() {
    if (viewChoice.hidden) {
      for (const attribute of ['role','aria-labelledby','aria-label','tabindex']) content.removeAttribute(attribute);
      return;
    }
    content.setAttribute('role',compact.matches?'region':'tabpanel');
    if (compact.matches) {
      content.removeAttribute('aria-labelledby');content.setAttribute('aria-label',viewPicker.selectedOptions[0].textContent);
    } else {
      content.removeAttribute('aria-label');content.setAttribute('aria-labelledby','tr-tab-' + viewPicker.value);
    }
    content.tabIndex = 0;
  }
  compact.addEventListener('change',syncPanel);
  return function sync(view, month, period = 'month', range = null) {
    const home = isHomeView(view);
    root.classList.toggle('tr-home-view', home);
    tabs.hidden = !home;viewChoice.hidden = !home;
    if (home) viewPicker.value = view;
    nav.hidden = !home && view !== 'budget';
    if (picker.value !== (month || '')) picker.value = month || '';
    for (const node of [picker, ...arrows]) node.disabled = !month;
    const name = month ? new Intl.DateTimeFormat('en-US',{month:'long',timeZone:'UTC'}).format(new Date(month+'-01T12:00:00Z')) : 'Month';
    const periodName = namedPeriods[period];
    const detail = periodName && range ? rangeDates.formatRange(new Date(range.start+'T12:00:00Z'), new Date(range.end+'T12:00:00Z')) : month?.slice(0,4) || '';
    nav.classList.toggle('tr-long-period',Boolean(periodName));
    nav.querySelector('#tr-month-name').textContent = periodName || name;
    nav.querySelector('#tr-month-year').textContent = detail;
    picker.setAttribute('aria-label',month?'Choose reporting month, '+(periodName || name)+' '+detail:'Choose reporting month');
    if (nav.hidden) closeChooser(false);
    for (const button of buttons) {
      const selected = button.dataset.homeView === view;
      button.setAttribute('aria-selected', String(selected));
      button.tabIndex = selected ? 0 : -1;
    }
    syncPanel();
  };
}
