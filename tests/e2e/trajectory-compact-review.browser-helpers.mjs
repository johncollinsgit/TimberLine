import assert from 'node:assert/strict';
import {expect} from '@playwright/test';

const disclosure = '.tr-review-queue-open';
const primary = '.tr-review-queue-cta button';
const detailSelector = 'dialog.tr-review-queue-detail';

export async function checkCompactReview({context, origin, engine}) {
  const page = await context.newPage();
  const width = engine === 'webkit' ? 390 : 1440;
  const writes = [];
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  page.on('request', request => {
    const {pathname} = new URL(request.url());
    if (!pathname.startsWith('/trajectory/spaces/') || request.method() === 'GET') return;
    if (request.method() === 'POST' && /\/(classification-suggestions|evidence)$/.test(pathname)) return;
    writes.push([request.method(), pathname]);
  });
  try {
    await page.setViewportSize({width, height: 830});
    await page.goto(origin + '/trajectory?tab=home-review');
    const rows = page.locator('article.tr-review-queue-row');
    const schedule = rows.filter({hasText: 'Fictional North Road Utilities'});
    const manual = rows.filter({hasText: 'Fictional category review desktop'});
    const transfer = rows.filter({hasText: 'Fictional internal transfer ' + engine}).first();
    await expect(schedule).toHaveCount(1);
    await expect(manual).toHaveCount(1);
    await expect(transfer).toBeVisible();
    await expect(manual.locator(primary)).toBeEnabled();
    for (const row of [schedule, manual, transfer]) {
      await expect(row.getByRole('button')).toHaveCount(2);
      await expect(row.locator(primary)).toHaveCount(1);
      await expect(row.locator(disclosure)).toHaveAccessibleName(/Fictional/i);
      await expect(row.locator('.tr-review-queue-icon')).toBeVisible();
      await expect(row.locator('.tr-review-queue-amount')).toBeVisible();
      const layout = await row.evaluate(element => {
        const box = selector => element.querySelector(selector).getBoundingClientRect();
        const amount = box('.tr-review-queue-amount');
        const copy = box('.tr-review-queue-copy');
        const cta = box('.tr-review-queue-cta button');
        const rowBox = element.getBoundingClientRect();
        return {width:rowBox.width, height:rowBox.height, copyRight:copy.right, ctaLeft:cta.left,
          ctaRight:cta.right, rowRight:rowBox.right, amountTop:amount.top, amountBottom:amount.bottom,
          ctaTop:cta.top, ctaBottom:cta.bottom, pageWidth:document.documentElement.scrollWidth};
      });
      assert.ok(layout.pageWidth <= width + 1, 'The queue fits the viewport');
      assert.ok(layout.height <= 94, 'The compact row wraps naturally within its two-line layout');
      assert.ok(layout.ctaLeft >= layout.copyRight - 1, 'The primary action stays to the right of the merchant');
      assert.ok(layout.rowRight - layout.ctaRight < 25, 'The primary action aligns to the right edge');
      assert.ok(layout.ctaTop < layout.amountBottom && layout.ctaBottom > layout.amountTop, 'Amount and action share a row');
      await expect(row.getByText(/confidence|evidence|decline|edit transaction/i)).toHaveCount(0);
    }
    if (process.env.TRAJECTORY_HOME_PREVIEW) {
      await page.screenshot({path:process.env.TRAJECTORY_HOME_PREVIEW + '/review-' + width + '.png'});
    }
    await expect(transfer.locator(primary)).toHaveText('Match');
    await expect(transfer.locator('[data-action^="home-review-category-"]')).toHaveCount(0);

    const detail = page.locator(detailSelector);
    const openSchedule = schedule.locator(disclosure);
    await openSchedule.focus();
    await page.keyboard.press('Enter');
    await expect(detail).toBeVisible();
    await expect(detail).toContainText('Fictional North Road Utilities');
    await expect(detail).toContainText(/monthly/i);
    await expect(detail.getByRole('button', {name:'Close'})).toBeFocused();
    await expect(detail.getByText(/medium confidence · Evidence #\d+, #\d+, #\d+/i)).toBeVisible();
    await expect(detail.getByText(/3 posted expenses/i)).toBeVisible();
    const detailLayout = await detail.evaluate(dialog => {
      const box = selector => dialog.querySelector(selector).getBoundingClientRect();
      const heading = box('header h2'), close = box('header button');
      const merchant = box('.tr-review-detail-heading > strong:first-child');
      const amount = box('.tr-review-detail-heading > strong:nth-child(2)');
      return {titleTop:heading.top, titleBottom:heading.bottom, closeTop:close.top,
        closeBottom:close.bottom, merchantRight:merchant.right, amountLeft:amount.left};
    });
    assert.ok(detailLayout.closeTop < detailLayout.titleBottom && detailLayout.closeBottom > detailLayout.titleTop,
      'The close control is on the same line as the detail heading');
    assert.ok(detailLayout.amountLeft - detailLayout.merchantRight >= 6,
      'The merchant and amount have enough space to read separately');
    await expect(detail.getByRole('button', {name: /edit/i}).first()).toBeVisible();
    if (process.env.TRAJECTORY_HOME_PREVIEW) {
      await page.screenshot({path:process.env.TRAJECTORY_HOME_PREVIEW + '/review-detail-' + width + '.png'});
    }
    await page.keyboard.press('Escape');
    await expect(detail).toBeHidden();
    await expect(openSchedule).toBeFocused();

    await manual.locator(disclosure).click();
    await expect(detail).toBeVisible();
    await expect(detail).toContainText('Fictional category review desktop');
    await expect(detail.getByRole('button', {name: /decline/i})).toBeVisible();
    await detail.locator('[data-action="home-review-close-details"]').click();
    await expect(detail).toBeHidden();
    await expect(manual.locator(disclosure)).toBeFocused();

    await transfer.locator(disclosure).click();
    await expect(detail).toBeVisible();
    await expect(detail.locator('[data-action^="home-review-category-"], [data-action="home-review-promote"]')).toHaveCount(0);
    assert.deepEqual(writes, [], 'Viewing evidence, category options, and transfer details is read-only');
    const match = page.locator('#tr-dialog');
    await detail.getByRole('button', {name: 'Match', exact: true}).click();
    await expect(match.getByRole('heading', {name:'Match transfer'})).toBeVisible();
    await expect(detail).toBeHidden();
    await page.keyboard.press('Escape');
    await expect(match).toBeHidden();
    assert.deepEqual(writes, [], 'Opening and canceling matching from the detail leaves the ledger alone');

    await transfer.locator(primary).click();
    await expect(match.getByRole('heading', {name:'Match transfer'})).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(match).toBeHidden();
    assert.deepEqual(writes, [], 'Match opens the matching workflow without reconciling');

    await schedule.locator(primary).click();
    const undo = page.locator('[data-action="home-review-undo"]');
    await expect(undo).toBeVisible();
    assert.equal(writes.length, 1, 'The explicit confirmation records exactly one change');
    assert.match(writes[0][1], /\/transactions\/\d+\/home-review$/);
    await undo.click();
    await expect(schedule.locator(primary)).toBeVisible();
    await expect(undo).toBeHidden();
    assert.equal(writes.length, 2);
    assert.equal(writes[1][0], 'DELETE');
    assert.match(writes[1][1], /\/records\/\d+$/);
    assert.deepEqual(errors, []);
  } finally {
    await page.close();
  }
}
