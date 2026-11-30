export const transferRow = row => row.transfer_review || ['transfer','card_payment','owner_wages','owner_distribution'].includes(row.flow);
const names = {transfer:'Transfer',card_payment:'Card payment',owner_wages:'Owner wages',owner_distribution:'Owner distribution',duplicate:'Duplicate'};
export const movementLabel = row => names[row.flow] ?? 'Possible transfer';
export function transferButton(row, spaceId, esc) {
  if (!row.editable || row.pending) return '';
  return `<button type="button" class="tr-btn tr-transfer-match" data-action="transfer-match" data-id="${esc(row.source_transaction_id ?? row.id)}" data-space-id="${esc(spaceId)}" data-version="${esc(row.version)}">${row.transfer_review === 'matched' ? 'Matched' : row.transfer_review === 'changed' ? 'Review match' : 'Match'}</button>`;
}

export function createTransferMatching({root, api, endpoint, dialog, field, esc, getContext, onPurpose}) {
  let request = 0, pendingLookup = null;
  const amount = row => (row.currency ? new Intl.NumberFormat(undefined,{style:'currency',currency:row.currency}).format(row.amount_cents/100) : String(row.amount_cents/100));
  const evidence = row => `<div class="tr-row"><div><strong>${esc(row.merchant)}</strong><p class="tr-subtle">${esc(row.date)} · ${esc(row.space)} · ${esc(row.account ?? 'Account unavailable')}</p></div><strong>${esc(amount(row))}</strong></div>`;
  function choose(match, current) {
    const choices = match.purposes ?? [match.kind];
    const differentSpaces = match.left.space_id !== match.right.space_id;
    const confirm = values => {
      if (!current()) throw Error('Reopen the match in its original view.');
      const purpose = choices.length === 1 ? choices[0] : values.get('kind');
      if (!choices.includes(purpose)) throw Error('Choose the purpose of this movement.');
      return api(endpoint('/reconciliation',match.left.space_id),'POST',{
        left_id:match.left.id,right_id:match.right.id,left_version:match.left.version,right_version:match.right.version,kind:purpose,
      });
    };
    const select = choices.length === 1 ? `<p>Purpose · ${esc(names[choices[0]])}</p>` : field('kind','Money movement','text',differentSpaces ? '' : choices[0],
      [...(differentSpaces ? [{value:'',label:'Choose payment purpose'}] : []),...choices.map(value=>({value,label:names[value]}))]);
    dialog('Confirm match',evidence(match.left)+evidence(match.right)+select,confirm,'Confirm match');
  }
  async function open(spaceId, id = null, version = null) {
    const sequence = ++request, snapshot = getContext();
    const current = () => sequence === request && snapshot === getContext();
    pendingLookup?.abort();
    const controller = new AbortController();
    pendingLookup = controller;
    const heading = id ? 'Match transfer' : 'Review possible matches';
    dialog(heading,'<p role="status" data-transfer-loading>Looking for matching transactions…</p>',null);
    const loading = root.querySelector('[data-transfer-loading]');
    const modal = loading.closest('dialog');
    const visible = () => current() && modal.open && loading.isConnected;
    const onClose = () => { if (!modal.open) controller.abort(); };
    modal.addEventListener('close',onClose);
    let response;
    try {
      response = await api(endpoint(id ? `/transactions/${id}/match` : '/reconciliation',spaceId),'GET',null,controller.signal);
      if (!visible() || controller.signal.aborted) return;
      if (id && response.source?.version !== version) throw Error('The bank entry changed. Refresh before matching.');
    } catch (error) {
      if (visible() && !controller.signal.aborted) {
        loading.setAttribute('role','alert');
        loading.textContent = error.message || 'Matching transactions could not be loaded.';
      }
      return;
    } finally {
      modal.removeEventListener('close',onClose);
      if (pendingLookup === controller) pendingLookup = null;
    }
    if (response.matched) {
      const note = response.counterpart ? evidence(response.counterpart) : '<p>The matching entry is unavailable in your current financial spaces.</p>';
      dialog(response.can_undo ? 'Matched transfer' : 'Review existing match',evidence(response.source)+note+(response.can_undo ? '' : '<p>The saved match needs review because both original versions could not be verified.</p>'), response.can_undo ? async () => {
        if (!current()) throw Error('Reopen the match in its original view.');
        await api(endpoint(`/transactions/${id}/match/undo`,spaceId),'POST',{event_id:response.event_id});
      } : null,'Undo match');
      return;
    }
    const matches = id ? response.candidates : response;
    const buttons = matches.map((m,i)=>`<div class="tr-block">${id ? '' : evidence(m.left)}${evidence(m.right)}<button type="button" class="tr-btn tr-transfer-match" data-transfer-choice="${i}">Review match</button></div>`).join('');
    const purpose = id ? '<button type="button" class="tr-btn" data-transfer-purpose>Review financial purpose</button>' : '';
    dialog(id ? 'Match transfer' : 'Review possible matches',(id ? evidence(response.source) : '') + (buttons || '<p>No matching posted entry was found. The transfer remains unmatched.</p>') + purpose,null);
    for (const btn of root.querySelectorAll('[data-transfer-choice]')) btn.onclick=()=>{if(current())choose(matches[Number(btn.dataset.transferChoice)],current);};
    const review = root.querySelector('[data-transfer-purpose]');
    if (review) review.onclick=async()=>{if(current()) await onPurpose(spaceId,id,version,current);};
  }
  return {open};
}
