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
    await searchForRows();
    if(!phone) {
      const geometry=await page.locator('.tr-transaction-tools').evaluate(tools=>{
        const buttons=[...tools.querySelectorAll('button')].map(b=>b.getBoundingClientRect().bottom);
        const input=tools.querySelector('input'),canvas=document.createElement('canvas'),c=canvas.getContext('2d');c.font=getComputedStyle(input).font;
        return {align:Math.max(...buttons)-Math.min(...buttons),width:input.clientWidth,prompt:c.measureText(input.placeholder).width};
      });
      assert.ok(geometry.align<=2 && geometry.width>=geometry.prompt+25,JSON.stringify(geometry));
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
    await row.getByRole('checkbox').check();
    await row.locator('[data-action="transaction-list-detail"]').click();
    await expect(details).toBeVisible();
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
