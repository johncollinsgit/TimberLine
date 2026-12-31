import assert from 'node:assert/strict';
import {expect} from '@playwright/test';

export async function checkLedgerActions({context,origin,engine}) {
  const page=await context.newPage(), phone=engine==='webkit';
  try {
    const suggestions=new Set();
    page.on('request',request=>{
      if(new URL(request.url()).pathname.endsWith('/classification-suggestions')) suggestions.add(request);
    });
    page.on('requestfinished',request=>suggestions.delete(request));
    page.on('requestfailed',request=>suggestions.delete(request));
    await page.setViewportSize({width:phone?390:1440,height:880});
    await page.goto(origin+'/trajectory?tab=home-transactions');
    const content=page.locator('#tr-content'), modal=page.locator('#tr-dialog');
    const search=content.getByRole('searchbox'), filter='Fictional category review';
    const rows=content.locator('tr[data-list-key]').filter({hasText:filter});
    const searchForRows=async()=>{await search.fill(filter);await content.getByRole('button',{name:'Search',exact:true}).click();await expect(rows).toHaveCount(2);};
    await searchForRows();
    const sort=content.getByRole('combobox',{name:'Sort by'});
    await expect(sort).toHaveValue('newest');
    const amounts=()=>rows.locator('[data-label="Amount"]').allTextContents().then(cells=>cells.map(cell=>Math.abs(Number(cell.replace(/[^0-9.-]/g,'')))));
    await sort.selectOption('largest');
    const high=await amounts();assert.deepEqual(high,high.toSorted((a,b)=>b-a));assert.ok(high[0]>high[1]);
    await sort.selectOption('smallest');assert.deepEqual(await amounts(),high.toReversed());
    await sort.selectOption('newest');
    for (const width of phone ? [320,390] : [1440]) {
      await page.setViewportSize({width,height:880});
      const sortBox=await sort.boundingBox();
      assert.ok(sortBox.height>=(phone?44:42),JSON.stringify({width,sortBox}));
      const geometry=await page.locator('.tr-transaction-tools').evaluate(tools=>{
        const input=tools.querySelector('input');
        const buttons=[...tools.querySelectorAll('button,summary,select')].filter(button=>button.getClientRects().length).map(button=>button.getBoundingClientRect().bottom);
        const style=getComputedStyle(input), hint=getComputedStyle(input,'::placeholder');
        const context=document.createElement('canvas').getContext('2d');
        context.font=hint.fontWeight+' '+hint.fontSize+' '+hint.fontFamily;
        const contentWidth=input.clientWidth-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight);
        return {alignment:Math.max(...buttons)-Math.min(...buttons),space:contentWidth,hint:context.measureText(input.placeholder).width};
      });
      // Native search fields also reserve room for their clear button.
      assert.ok(geometry.space>=geometry.hint+24,JSON.stringify({width,...geometry}));
      if(phone) {
        const bounds=await rows.first().boundingBox();
        assert.ok(bounds.height>=44 && bounds.height<=80,JSON.stringify({width,bounds}));
      } else {
        assert.ok(geometry.alignment<=2,JSON.stringify(geometry));
      }
    }
    await expect(rows.first().getByRole('checkbox')).toHaveCount(0);
    await content.getByRole('button',{name:'Select',exact:true}).click();
    const all=content.getByLabel('Select visible');
    await rows.first().getByRole('checkbox').check();await expect(all).toHaveJSProperty('indeterminate',true);
    await all.check();await expect(content.locator('[data-ledger-count]')).toHaveText('2 selected');
    await content.getByRole('button',{name:'Categorize selected'}).click();
    await expect(modal).toBeVisible();
    await modal.locator('select[name="category"]').selectOption('giving');
    await modal.getByRole('button',{name:'Confirm category',exact:true}).click();
    const undo=content.getByRole('button',{name:'Undo',exact:true});
    // A split or category edit keeps the same row count. Wait for the undo
    // receipt to clear and the refreshed ledger to finish before opening details.
    const undoAndRefresh=async()=>{
      await undo.click();
      await expect(undo).toHaveCount(0);
      await expect(content).toHaveAttribute('aria-busy','false');
      await expect(rows).toHaveCount(2);
      // Suggestions patch the active detail sheet after the ledger response.
      await expect.poll(()=>suggestions.size).toBe(0);
      await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
    };
    await expect(undo).toBeVisible();await undoAndRefresh();
    await content.getByRole('button',{name:'Needs review',exact:true}).click();await searchForRows();
    const row=rows.first(), details=page.locator('dialog.tr-transaction-detail-dialog');
    if(phone) {
      const bounds=await row.boundingBox();
      assert.ok(bounds.height<=104,JSON.stringify(bounds));
      const action=await row.locator('.tr-review-actions button').first().boundingBox();
      assert.ok(action.height>=44,JSON.stringify(action));
    }
    if(!await row.getByRole('checkbox').count()) await content.getByRole('button',{name:'Select',exact:true}).click();
    await row.getByRole('checkbox').check();
    await row.locator('[data-action="transaction-list-detail"]').click();
    await expect(details).toBeVisible();
    await details.getByRole('button',{name:'Split',exact:true}).click({trial:true});
    await details.getByRole('button',{name:'Assign or split',exact:true}).click();
    const split=page.getByRole('dialog',{name:'Split transaction'});
    const workspace=split.getByRole('combobox',{name:'Workspace',exact:true});
    await expect(workspace).toBeVisible();
    const company=await workspace.locator('option').evaluateAll(options=>options.find(option=>!option.selected)?.value);
    assert.ok(company,'The linked company can receive a purchase from the source card.');
    await workspace.selectOption(company);
    await expect(split.locator('select[name="category"]')).toBeEnabled();
    await split.getByRole('button',{name:'Save allocation'}).click();
    await expect(undo).toBeVisible();
    await undoAndRefresh();
    await rows.first().locator('[data-action="transaction-list-detail"]').click();
    await expect(details.getByRole('button',{name:'Delete transaction',exact:true})).toBeHidden();
    await details.locator('.tr-detail-more > summary').click();
    await details.getByRole('button',{name:'Delete transaction',exact:true}).click();
    await modal.getByRole('button',{name:'Delete transaction',exact:true}).click();
    await expect(undo).toBeVisible();await expect(rows).toHaveCount(1);
    await undoAndRefresh();
    await rows.first().locator('[data-action="transaction-list-detail"]').click();
    await details.locator('[data-action="classify"]').click();
    await modal.locator('select[name="category"]').selectOption('giving');
    await modal.locator('#tr-save').click();await expect(undo).toBeVisible();await undoAndRefresh();
    await page.goto(origin+'/trajectory?tab=home-review');
    const review=page.locator('article.tr-review-queue-row').filter({hasText:filter}).first();
    await review.getByRole('checkbox').check();await expect(content.getByRole('button',{name:'Categorize selected'})).toBeVisible();
    await expect(page.locator('dialog.tr-review-queue-detail[open]')).toHaveCount(0);
  } finally {await page.close();}
}
