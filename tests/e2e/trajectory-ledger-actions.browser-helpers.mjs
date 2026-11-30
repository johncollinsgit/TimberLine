import assert from 'node:assert/strict';
import {expect} from '@playwright/test';

export async function checkLedgerActions({context,origin,engine}) {
  const page=await context.newPage(), phone=engine==='webkit';
  try {
    await page.setViewportSize({width:phone?390:1440,height:880});
    await page.goto(origin+'/trajectory?tab=home-transactions');
    const content=page.locator('#tr-content'), modal=page.locator('#tr-dialog');
    const search=content.getByRole('searchbox'), filter='Fictional category review';
    const rows=content.locator('tr[data-list-key]').filter({hasText:filter});
    const searchForRows=async()=>{await search.fill(filter);await content.getByRole('button',{name:'Search',exact:true}).click();await expect(rows).toHaveCount(2);};
    const filters=content.getByRole('group',{name:'Transaction filter'});
    await expect(filters.getByRole('button').first()).toHaveText('Needs review');
    await expect(filters.getByRole('button').first()).toHaveAttribute('aria-pressed','true');
    await searchForRows();
    const cell=rows.first().locator('td[data-label="Category"] select');
    await expect(cell).toBeVisible();
    await cell.focus();await cell.selectOption('giving');
    const sheetUndo=content.getByRole('button',{name:'Undo',exact:true});
    await expect(sheetUndo).toBeVisible();await expect(rows).toHaveCount(1);
    await filters.getByRole('button',{name:'All transactions'}).click();
    await searchForRows();
    await expect(rows.locator('select.tr-cell-category option:checked[value="giving"]')).toHaveCount(1);
    await sheetUndo.click();await expect(rows.locator('select.tr-cell-category option:checked[value="giving"]')).toHaveCount(0);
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
        const buttons=[...tools.querySelectorAll('button')].map(button=>button.getBoundingClientRect().bottom);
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
    const all=content.getByLabel('Select visible');
    await rows.first().getByRole('checkbox').check();await expect(all).toHaveJSProperty('indeterminate',true);
    await all.check();await expect(content.locator('[data-ledger-count]')).toHaveText('2 selected');
    await content.getByRole('button',{name:'Categorize selected'}).click();
    await expect(modal).toBeVisible();
    await modal.locator('select[name="category"]').selectOption('giving');
    await modal.getByRole('button',{name:'Confirm category',exact:true}).click();
    const undo=content.getByRole('button',{name:'Undo',exact:true});
    await expect(undo).toBeVisible();await undo.click();await expect(undo).toHaveCount(0);
    await content.getByRole('button',{name:'Needs review',exact:true}).click();await searchForRows();
    const row=rows.first(), details=page.locator('dialog.tr-transaction-detail-dialog');
    if(phone) {
      const bounds=await row.boundingBox();
      assert.ok(bounds.height<=104,JSON.stringify(bounds));
      const action=await row.locator('.tr-review-actions button').first().boundingBox();
      assert.ok(action.height>=44,JSON.stringify(action));
    }
    await row.getByRole('checkbox').check();
    await row.locator('[data-action="transaction-list-detail"]').click();
    await expect(details).toBeVisible();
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
    await undo.click();await expect(rows).toHaveCount(2);
    await rows.first().locator('[data-action="transaction-list-detail"]').click();
    await details.getByRole('button',{name:'Delete transaction',exact:true}).click();
    await modal.getByRole('button',{name:'Delete transaction',exact:true}).click();
    await expect(undo).toBeVisible();await expect(rows).toHaveCount(1);
    await undo.click();await expect(rows).toHaveCount(2);
    await rows.first().locator('[data-action="transaction-list-detail"]').click();
    await details.locator('[data-action="classify"]').click();
    await modal.locator('select[name="category"]').selectOption('giving');
    await modal.locator('#tr-save').click();await expect(undo).toBeVisible();await undo.click();await expect(rows).toHaveCount(2);
    await page.goto(origin+'/trajectory?tab=home-review');
    const review=page.locator('article.tr-review-queue-row').filter({hasText:filter}).first();
    await review.getByRole('checkbox').check();await expect(content.getByRole('button',{name:'Categorize selected'})).toBeVisible();
    await expect(page.locator('dialog.tr-review-queue-detail[open]')).toHaveCount(0);
  } finally {await page.close();}
}
