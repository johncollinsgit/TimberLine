import assert from 'node:assert/strict';
import test from 'node:test';
import {balanceNotice, welcomeUI} from '../../resources/js/trajectory/welcome.js';

function fixture(kind, extra = {}) {
  const data = {space: {id: 37, name: 'Studio', kind}, accounts: [], ...extra};
  const visited = [];
  const guide = welcomeUI({
    getData: () => data,
    esc: String,
    btn: (label, action, attrs) => `<button data-action="${action}" ${attrs}>${label}</button>`,
    navigate: view => visited.push(view),
    render: () => {},
  });
  const select = step => {
    guide.handle('welcome-step', {dataset: {step}});
    return guide.render();
  };
  return {data, guide, select, visited};
}

for (const kind of ['household', 'business']) {
  test(`${kind} setup opens the intended destination for every rendered review control`, () => {
    const {guide, select, visited} = fixture(kind);
    const destinations = {};
    for (const step of ['accounts', 'budget', 'income', 'bills', 'debt', 'sources']) {
      const buttons = select(step).matchAll(/<button data-action="welcome-go"[^>]*data-view="([^"]+)"[^>]*>([^<]+)<\/button>/g);
      for (const [, view, label] of buttons) {
        assert.equal(guide.handle('welcome-go', {dataset: {view}}), true, label);
        destinations[label] = visited.at(-1);
      }
    }
    assert.equal(visited.length, 8);
    assert.deepEqual(destinations, {
      'Review your budget': 'budget',
      'Review income sources': 'planning',
      'Review detected bills and subscriptions': 'home-review',
      'Review upcoming bills': 'home-bills',
      'Review debt and interest': 'assets',
      'Review accounts and sources': 'accounts',
      'Confirm classifications': 'home-review',
      'View financial position': 'overview',
    });
    assert.equal(guide.handle('welcome-go', {dataset: {view: 'unrelated'}}), false);
    assert.equal(visited.length, 8);
  });
}

test('setup describes source replacement only where available and respects account and provider availability', () => {
  const business = fixture('business');
  assert.doesNotMatch(business.select('accounts'), /Connect a bank|Import a statement/);
  assert.doesNotMatch(business.select('bills'), /medical payment/i);
  assert.match(business.select('income'), /customer receipts/);
  assert.match(business.select('sources'), /overlaps an imported account/);
  assert.doesNotMatch(business.select('sources'), /Choose current source/);
  assert.match(business.select('budget'), /\/trajectory\/spaces\/37\/cash-forecast/);
  const personal = fixture('household', {accounts: [{id: 1}], providers: {simplefin: true}});
  assert.match(personal.select('accounts'), /Connect a bank/);
  assert.match(personal.select('accounts'), /Import a statement/);
  assert.match(personal.select('sources'), /Choose current source/);
  assert.doesNotMatch(personal.select('budget'), /cash-forecast/);
});

test('stale balances offer an Accounts shortcut only when the dashboard reports them', () => {
  const {guide, data, select, visited} = fixture('business', {
    accounts: [{id: 1}], coverage: {blockers: ['Some account balances are stale.']},
  });
  assert.match(select('accounts'), /data-view="accounts"[^>]*>Review balance dates/);
  assert.match(balanceNotice(data), /Update balance.+Sync/);
  guide.handle('welcome-go', {dataset: {view: 'accounts'}});
  assert.deepEqual(visited, ['accounts']);
  data.coverage.blockers = ['Some spending accounts have less than 90 days of history.'];
  assert.equal(balanceNotice(data), '');
  assert.doesNotMatch(select('accounts'), /Review balance dates/);
});
