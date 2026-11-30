import assert from 'node:assert/strict';
import {expect} from '@playwright/test';

export async function checkTransactionStability({context, origin, engine}) {
  for (const view of ['home-transactions', 'transactions', 'analysis']) {
    const page = await context.newPage();
    page.setDefaultTimeout(12000);
    await page.setViewportSize({width:1440, height:900});
    let release;
    const hold = new Promise(resolve => {release = resolve;});
    let waiting = 0, completed = 0;
    const longCategory = 'Equipment and supplies shared across workspaces';
    await page.route('**/classification-suggestions', async route => {
      const response = await route.fetch();
      waiting++; await hold;
      try {
        if (view === 'home-transactions') {
          const body = await response.json();
          for (const row of body.rows.filter(row => row.editable)) {
            row.category ??= 'shopping';
            row.category_label = longCategory;
          }
          await route.fulfill({response, json:body});
        } else {
          await route.fulfill({response});
        }
        completed++;
      } catch {}
    });
    try {
      await page.goto(origin+'/trajectory?tab='+view);
      if (view === 'analysis') await page.locator('[data-action="vf-ledger-all"]').first().click();
      const rows = page.locator('#tr-content tr[data-list-key]');
      await expect.poll(() => waiting,{timeout:12000}).toBeGreaterThan(0);
      await expect(rows.first()).toBeVisible();
      const focus = view === 'home-transactions' ? page.getByRole('searchbox') : view === 'analysis' ? page.locator('.vf-ledger input[type=search]') : page.locator('#tr-content [data-action="classify"]').first();
      await focus.focus();
      // Persistent DOM identities catch refreshes even when a replacement happens to have identical geometry.
      await rows.evaluateAll(elements => {
        window.transactionStability = {rows:elements, focused:document.activeElement,
          geometry:elements.map(el=>({top:el.offsetTop,height:el.offsetHeight,width:el.offsetWidth})),
          columns:[...elements[0].cells].map(td=>td.offsetWidth)};
      });
      await rows.first().hover();
      release();
      await expect.poll(() => completed).toBe(waiting);
      if (view === 'home-transactions') {
        await expect(page.getByRole('button',{name:'Confirm '+longCategory, exact:true}).first()).toBeVisible();
      }
      await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
      const result = await page.evaluate(() => {
        const before=window.transactionStability;
        const after=[...document.querySelectorAll('#tr-content tr[data-list-key]')];
        return {sameRows:before.rows.every((r,i)=>r===after[i]),sameFocus:before.focused===document.activeElement,
          maxHeight:Math.max(...after.map((el,i)=>Math.abs(el.offsetHeight-before.geometry[i].height))),
          maxTop:Math.max(...after.map((el,i)=>Math.abs(el.offsetTop-before.geometry[i].top))),
          maxColumn:Math.max(...[...after[0].cells].map((el,i)=>Math.abs(el.offsetWidth-before.columns[i])))};
      });
      console.log('Transaction layout',engine,view,result);
      assert.ok(result.sameRows && result.sameFocus && result.maxHeight <= 1 && result.maxTop <= 1 && result.maxColumn <= 1, JSON.stringify({view,...result}));
      await page.evaluate(() => document.activeElement?.blur());
      const done = view === 'analysis' ? ['/analysis','/budget-envelopes','/visual-context'].map(suffix =>
        page.waitForResponse(r=>new URL(r.url()).pathname.endsWith(suffix) && r.ok()).then(r=>r.finished())) : [];
      await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
      await Promise.all(done);
      await page.evaluate(() => new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
      assert.ok(await rows.evaluateAll(els => els.every((row,i) => row === window.transactionStability.rows[i])), 'Unchanged foreground data preserves the visible transaction rows');
      await page.setViewportSize({width:390,height:844});
      await expect(rows.first()).toBeVisible();
      const mobileHeights=await rows.evaluateAll(els=>els.map(el=>el.offsetHeight));
      await page.mouse.move(5,10);
      await page.evaluate(() => new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
      assert.deepEqual(await rows.evaluateAll(els=>els.map(el=>el.offsetHeight)),mobileHeights);
    } finally {release();await page.close();}
  }
}
