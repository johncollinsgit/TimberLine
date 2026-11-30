import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {recognizedMerchant, merchantIcon, categoryIcon} from '../../resources/js/trajectory/transaction-icons.js';

test('known exact names and supported store descriptors use bundled symbols', () => {
  const sprite = readFileSync(new URL('../../public/trajectory-brand/transaction-merchants.svg',import.meta.url),'utf8');
  for (const [merchant, id] of [['Target #1234','target'], ['WM Supercenter #321 Greenville SC','walmart'],
    ['POS DEBIT Starbucks','starbucks'], ['AMZN MKTP US*A123BC','amazon'], ["McDonald’s #21","mcdonalds"],
    ['APPLE.COM/BILL','apple'], ['netflix.com','netflix'], ['Shopify','shopify']]) {
    assert.equal(recognizedMerchant({merchant}),id);
    assert.ok(sprite.includes('id="'+id+'"'));
    assert.ok(merchantIcon({merchant}).includes('/trajectory-brand/transaction-merchants.svg#'+id));
  }
  assert.doesNotMatch(sprite, /<script|<image|onload=|href=/i);
});

test('ambiguous labels, P2P descriptors and redacted counterparties fall back to the saved category', () => {
  const grocery = categoryIcon({category:'groceries'});
  for (const merchant of ['Target Practice LLC', 'Apple Valley Farm', 'Netflix reimbursement from Pat', 'Amazon',
    'PAYPAL *TARGET','VENMO *WALMART','Zelle to Shell','Cash App from Target','Amazonia','Spotify <script>','SHELL #1 MONEY TRANSFER']) {
    const row = {merchant,category:'groceries'};
    if (merchant === 'Amazon') row.source_identity = {authorized_source:false};
    assert.equal(merchantIcon(row),grocery);
  }
  assert.equal(recognizedMerchant({merchant:'Target',flow:'transfer'}),null);
  assert.notEqual(categoryIcon({category:'groceries'}),categoryIcon({category:'health'}));
  assert.equal(categoryIcon({category:'taxi_money'}),categoryIcon({category:'unknown_custom'}));
  assert.notEqual(categoryIcon({category:'health',split_categories:['health','shopping']}),categoryIcon({category:'health'}));
  assert.match(grocery,/aria-hidden="true"/);
});
