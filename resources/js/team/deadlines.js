// Use the same personal, unpaged totals as Studio. Event dates are not task deadlines.
function dueDay(task, timezone) {
  if (!task.due_at || !Number.isFinite(Date.parse(task.due_at))) return task.due_on || '';
  const parts = new Intl.DateTimeFormat('en', {
    timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit',
  }).formatToParts(new Date(task.due_at));
  const values = Object.fromEntries(parts.map(({ type, value }) => [type, value]));
  return [values.year, values.month, values.day].join('-');
}

export function installDeadlines(panel) {
  let current;
  function reset() {
    current?.abort();
    current = null;
    if (!panel) return;
    panel.hidden = true;
    for (const value of panel.querySelectorAll('strong')) value.textContent = '';
    panel.querySelector('small').textContent = '';
  }
  document.addEventListener('team:access-lost', reset);
  document.addEventListener('team:deadlines-clear', reset);
  async function render(home) {
    reset();
    if (!panel || !home?.counts || !window.TeamOperations?.assignedDeadlines) return;
    const request = new AbortController();
    current = request;
    const counts = { ...home.counts };
    function show(message = '', pending = false) {
      if (request.signal.aborted) return;
      for (const link of panel.querySelectorAll('[data-deadline]')) {
        const count = counts[link.dataset.deadline];
        link.classList.toggle('is-late', link.dataset.deadline === 'overdue' && count > 0);
        link.querySelector('strong').textContent = pending && !count ? '…' : count + (message || pending ? '+' : '');
      }
      const note = panel.querySelector('small');
      note.textContent = message;
      note.hidden = !message;
      panel.hidden = false;
    }
    show('', true);
    try {
      const result = await window.TeamOperations.assignedDeadlines(request.signal);
      if (request.signal.aborted) return;
      for (const task of result.items) {
        if (task.completed) continue;
        const day = dueDay(task, home.timezone);
        counts.all++;
        if (day === home.today) counts.today++;
        if (day && day < home.today) counts.overdue++;
      }
      show(result.has_more ? 'More Asana assignments are available in My Work.' : '');
    } catch {
      show('Only Teams tasks are counted. Open My Work to retry Asana.');
    }
  }
  return { render, reset };
}
