// These reads update saved figures only. Bank/provider synchronization remains
// an explicit server/feed operation, and navigation/editing always wins.
export function canRefreshFinance({visible, online, hasData, tab, scope, loading, editing, linking, restoring, oauth, hasMetals = false, hasActiveRunway = false}) {
  return visible && online && hasData && !loading && !editing && !linking && !restoring && !oauth
    && ((scope !== 'both' && ['overview', 'home-pies', 'analysis', 'budget'].includes(tab))
      || (tab === 'assets' && hasMetals) || (tab === 'planning' && scope === 'personal' && hasActiveRunway));
}

export function createForegroundRefresh({eligible, snapshot, refresh}) {
  let running = false;
  return async function run() {
    if (running || !eligible()) return false;
    const before = snapshot();
    let active = true;
    const isCurrent = () => active && eligible() && before === snapshot();
    running = true;
    try {return await refresh(isCurrent);}
    finally {active = false; running = false;}
  };
}

// The initial read can use a calendar preset and a refresh can use its exact dates.
// Both projections carry the actual range, owner, basis, accounts and evidence.
export function sameFinancialSnapshot(before, after) {
  if (!before || !after) return false;
  if (before === after) return true;
  return JSON.stringify({...before, scope:{...before.scope, calendar_range:null}})
    === JSON.stringify({...after, scope:{...after.scope, calendar_range:null}});
}
