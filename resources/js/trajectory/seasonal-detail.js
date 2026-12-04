import {financeColors} from './visual-finance.js';
import {seasonSubject, seasonCoverage, seasonDates} from './seasonal-cards.js';

export function createSeasonalDetail({root, dialog, api, endpoint, getContext, esc, precise}) {
  const modal = root.querySelector('#tr-dialog');
  let sequence = 0;
  let pie = null;
  let opener = null;
  modal.addEventListener('close', () => {
    if (modal.open) return;
    sequence++;
    pie?.destroy();
    pie = null;
    const restore = opener;
    opener = null;
    if (!restore || restore.context !== getContext().key) return;
    const focused = modal.ownerDocument.activeElement;
    if (focused && focused !== modal.ownerDocument.body && !modal.contains(focused)) return;
    const card = [...root.querySelectorAll('[data-action="season-detail"]')].find(button =>
      ['spaceId','category','month','programId'].every(key => button.dataset[key] === restore.identity[key]));
    card?.focus({preventScroll:true});
  });

  return async function openSeason(target) {
    const subject = seasonSubject(target.dataset.category);
    if (!subject) return;
    const {category, month} = target.dataset;
    const spaceId = Number(target.dataset.spaceId);
    const context = getContext();
    const params = new URLSearchParams({category, month});
    if (context.account) params.set('account_id', context.account);
    if (target.dataset.programId) params.set('program_id', target.dataset.programId);
    const token = ++sequence;
    opener = {context:context.key, identity:{...target.dataset}};
    const current = () => token === sequence && modal.open && getContext().key === context.key;
    dialog(subject.name + ' spending · ' + month.slice(0, 4), '<section class="tr-season-detail" role="status">Loading annual spending…</section>', null);
    modal.querySelector('#tr-cancel').textContent = 'Close';
    const body = modal.querySelector('.tr-season-detail');
    try {
      const report = await api(endpoint('/seasonal-spending?' + params, spaceId));
      if (!current() || !body.isConnected) return;
      if (report.category !== category || report.space_id !== spaceId || (report.account_id ?? null) !== context.account ||
          (report.program_id ?? null) !== (Number(target.dataset.programId) || null) || !report.from?.startsWith(month.slice(0, 4) + '-01-01')) {
        throw Error('The spending details belong to a different selection. Reopen the card.');
      }
      body.removeAttribute('role');
      const amount = cents => Number.isSafeInteger(cents) ? precise(cents) : 'Unavailable';
      const groups = report.groups, entries = report.entries;
      const slices = groups.filter(group => group.purchases_cents > 0);
      const colors = new Map(slices.map((group, i) => [group.key, financeColors[i % financeColors.length]]));
      const totals = [['Purchases', report.purchases_cents], ['Refunds', report.refunds_cents], ['Net spending', report.net_spent_cents]];
      body.innerHTML = `<div class="tr-season-intro"><img alt="" width="500" height="160" src="${subject.photo}"><div><p>${esc(seasonDates(report))}</p><small>${esc(seasonCoverage(report))}</small></div></div>
        <dl class="tr-season-totals">${totals.map(([label,cents]) => '<div><dt>' + label + '</dt><dd>' + esc(amount(cents)) + '</dd></div>').join('')}</dl>
        <div class="tr-season-breakdown">${slices.length ? '<div class="tr-season-plot"><canvas id="tr-season-chart" role="img" aria-label="Share of purchases by spending group"></canvas></div>' : ''}
        <div class="tr-season-groups">${groups.map((group, i) => {
          const share = report.purchases_cents ? Math.round(group.purchases_cents / report.purchases_cents * 100) : 0;
          return `<button type="button" data-season-group="${i}" aria-pressed="false"><i aria-hidden="true" style="background:${colors.get(group.key) ?? '#89938c'}"></i><span>${esc(group.label)}</span><strong>${esc(amount(group.purchases_cents))} · ${share}%</strong></button>`;
        }).join('')}</div></div>
        <div class="tr-season-ledger-title"><h3 data-season-heading>Transactions</h3>${groups.length ? '<button type="button" data-season-all aria-pressed="true">All transactions</button>' : ''}</div>
        <div data-season-ledger></div>`;
      const ledger = body.querySelector('[data-season-ledger]');
      let selected = null, limit = 40;
      function showEntries() {
        const group = groups.find(item => item.key === selected);
        const matches = group ? entries.filter(row => row.group_key === selected) : entries;
        body.querySelector('[data-season-heading]').textContent = group ? group.label + ' transactions' : 'Transactions';
        for (const button of body.querySelectorAll('[data-season-group]')) button.setAttribute('aria-pressed', String(groups[Number(button.dataset.seasonGroup)].key === selected));
        body.querySelector('[data-season-all]')?.setAttribute('aria-pressed', String(!group));
        const rows = matches.slice(0, limit).map(row => `<tr><td>${esc(row.date)}</td><td>${esc(row.merchant)}${row.flow === 'refund' ? '<small>Refund</small>' : ''}</td><td>${esc(amount(-row.amount_cents))}</td></tr>`).join('');
        if (!rows) {
          ledger.innerHTML = '<p>' + (report.configured === false ? 'This household has no active ' + subject.name + ' spending category.' : report.net_spent_cents == null ? 'Transaction history is unavailable for this selection.' : 'No posted transactions in this selection.') + '</p>';
          return;
        }
        ledger.innerHTML = `<p role="status">${matches.length} ${matches.length === 1 ? 'entry' : 'entries'} · Net ${esc(amount(group ? group.net_spent_cents : report.net_spent_cents))}</p><table><thead><tr><th>Date</th><th>Merchant</th><th>Spending</th></tr></thead><tbody data-season-rows>${rows}</tbody></table>${limit < matches.length ? '<button type="button" data-season-more>Show more transactions</button>' : ''}`;
      }
      function select(key) {
        selected = key;
        limit = 40;
        showEntries();
      }
      body.onclick = event => {
        const button = event.target.closest('button');
        if (!button || !current()) return;
        if (button.hasAttribute('data-season-group')) select(groups[Number(button.dataset.seasonGroup)].key);
        else if (button.hasAttribute('data-season-all')) select(null);
        else if (button.hasAttribute('data-season-more')) {limit += 40;showEntries();}
      };
      showEntries();
      if (slices.length) {
        const {default:Chart}=await import('chart.js/auto');
        if (!current() || !body.isConnected) return;
        pie = new Chart(body.querySelector('canvas'), {type:'pie', data:{
          labels:slices.map(group => group.label),
          datasets:[{data:slices.map(group => group.purchases_cents), backgroundColor:slices.map(group => colors.get(group.key)), borderColor:'#fff', borderWidth:2, hoverOffset:0}],
        },options:{responsive:true, maintainAspectRatio:false, animation:false,
          plugins:{legend:{display:false},tooltip:{callbacks:{label:item => item.label + ' · ' + amount(item.raw)}}},
          onClick:(_event, hits) => {if (hits.length && current()) select(slices[hits[0].index].key);},
        }});
      }
    } catch (error) {
      if (current() && body.isConnected) {body.setAttribute('role','alert');body.textContent = error.message || 'Annual spending could not load. Reopen the card to try again.';}
    }
  };
}
