import assert from 'node:assert/strict';
import {expect} from '@playwright/test';

export async function checkTransferMatch({context,origin,engine}) {
  const page=await context.newPage();
  await page.setViewportSize({width:engine==='webkit'?390:1440,height:860});
  const label='Fictional internal transfer '+engine;
  const dialog=page.locator('#tr-dialog'), content=page.locator('#tr-content');
  let writes=0;
  page.on('request',req=>{if(req.method()==='POST' && /reconciliation$/.test(req.url()))writes++;});
  try {
    await page.goto(origin+'/trajectory?tab=home-transactions');
    await content.getByRole('button',{name:'All transactions',exact:true}).click();
    await expect(content.locator('tr[data-list-key]').first()).toBeVisible();
    const row=content.locator('tr[data-list-key]').filter({hasText:label}).first();
    if(engine==='webkit')await row.locator('[data-action="transaction-list-detail"]').click();
    const actions=engine==='webkit'?page.locator('.tr-transaction-detail-dialog'):row;
    await expect(actions.locator('[data-action="classify"],[data-action="home-review-promote"]')).toHaveCount(0);
    const lookup = '**/transactions/*/match';
    let release, intercepted;
    const gate = new Promise(resolve => {release=resolve;});
    const received = new Promise(resolve => {intercepted=resolve;});
    await page.route(lookup, async route => {
      const response = await route.fetch();
      intercepted();
      await gate;
      try {await route.fulfill({response});} catch { /* Closing the dialog cancels its request. */ }
    },{times:1});
    try {
      await actions.getByRole('button',{name:'Match',exact:true}).click();
      await received;
      await expect(dialog.getByRole('status')).toHaveText('Looking for matching transactions…');
      await dialog.getByRole('button',{name:'Cancel'}).click();
    } finally {release();}
    await expect(dialog).toBeHidden();
    assert.equal(writes,0);
    if(engine==='webkit' && !await actions.isVisible()) await row.locator('[data-action="transaction-list-detail"]').click();
    await actions.getByRole('button',{name:'Match',exact:true}).click();
    await expect(dialog.getByRole('heading',{name:'Match transfer'})).toBeVisible();
    await expect(dialog.getByRole('button',{name:'Review match'})).toHaveCount(1);
    await dialog.getByRole('button',{name:'Review match'}).click();
    await expect(dialog.getByText('Purpose · Transfer')).toBeVisible();
    assert.equal(writes,0);
    await dialog.getByRole('button',{name:'Confirm match'}).click();
    await expect(dialog).not.toBeVisible();
    await expect(row.locator('[data-action="transfer-match"]')).toHaveText('Matched');
    assert.equal(writes,1);
    if(engine==='webkit')await row.locator('[data-action="transaction-list-detail"]').click();
    await actions.getByRole('button',{name:'Matched',exact:true}).click();
    await dialog.getByRole('button',{name:'Undo match'}).click();
    await expect(dialog).not.toBeVisible();
    await expect(row.locator('[data-action="transfer-match"]')).toHaveText('Match');
    await page.goto(origin+'/trajectory?tab=home-review');
    const review=content.locator('article').filter({hasText:label}).first();
    await expect(review.getByRole('button',{name:'Match',exact:true})).toBeVisible();
    await expect(review.locator('[data-action="home-review-edit"],[data-action^="home-review-category-"]')).toHaveCount(0);
  }finally{await page.close();}
}
