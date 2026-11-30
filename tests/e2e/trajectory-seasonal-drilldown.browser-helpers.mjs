import assert from 'node:assert/strict';
import {expect} from '@playwright/test';
import {selectReportAccount} from './trajectory-controls.browser-helpers.mjs';

export async function checkSeasonalDrilldown(page, fixture) {
  const panel=page.locator('#tr-content');
  const ready=()=>expect(panel).toHaveAttribute('aria-busy','false');
  const card=panel.locator('[data-action="season-detail"][data-category="christmas"]');
  const modal=page.getByRole('dialog',{name:'Christmas spending · 2026'});
  const all=modal.locator('[data-season-all]'), rows=modal.locator('[data-season-rows] tr');
  const book=modal.locator('[data-season-group]').filter({hasText:/North Books/i});
  const toy=modal.locator('[data-season-group]').filter({hasText:/Grove Toys/i});
  async function open() {
    await card.focus();
    await card.press('Enter');
    await expect(modal).toBeVisible();
    await expect(modal.locator('#tr-season-chart')).toBeVisible();
  }
  async function close(){
    await page.keyboard.press('Escape');
    await expect(modal).toBeHidden();
    await expect(card).toBeFocused();
  }
  const chooseMonth=async value=>{
    await page.getByRole('button',{name:/Choose reporting month/}).click();
    const picker=page.getByRole('dialog',{name:'Choose reporting month'});
    await picker.getByLabel('Month',{exact:true}).selectOption(value);
    await picker.getByRole('button',{name:'Show month'}).click();
    await ready();
  };

  assert.equal(fixture.today,'2026-11-30','Seed and HTTP requests share the frozen household clock');
  const unconfigured=panel.locator('[data-action="season-detail"][data-category="edisto"]');
  await expect(unconfigured).toContainText('Unavailable');
  await unconfigured.focus();await unconfigured.press('Enter');
  const empty=page.getByRole('dialog',{name:'Edisto spending · 2026'});
  await expect(empty).toContainText('no active Edisto spending category');
  await expect(empty.locator('canvas')).toHaveCount(0);
  await page.keyboard.press('Escape');await expect(empty).toBeHidden();
  await expect(card).toContainText('$105.00');
  await open();await expect(rows).toHaveCount(4);
  if(process.env.TRAJECTORY_HOME_PREVIEW && page.viewportSize().width===390){
    await modal.locator('.tr-season-intro img').evaluate(node=>node.decode());
    await page.screenshot({path:process.env.TRAJECTORY_HOME_PREVIEW+'/season-390.png'});
  }
  await expect(modal.locator('.tr-season-totals')).toContainText('Purchases$120.00Refunds$15.00Net spending$105.00');
  await book.focus();await book.press('Enter');
  await expect(book).toHaveAttribute('aria-pressed','true');await expect(rows).toHaveCount(2);
  await expect(rows.filter({hasText:'2026-10-01'})).toHaveCount(1);
  const chart=modal.locator('#tr-season-chart'), rect=await chart.boundingBox();
  // The positive slices start at twelve o'clock. Their proportions come from the fixture purchases.
  const choices=await modal.locator('[data-season-group]').allTextContents();
  const amounts=choices.map(label=>label.includes('Grove')?65:55);
  const toyIndex=choices.findIndex(label=>label.includes('Grove'));
  assert.ok(toyIndex>=0);
  const target=(amounts.slice(0,toyIndex).reduce((total,v)=>total+v,0)+amounts[toyIndex]/2)/120*Math.PI*2-Math.PI/2;
  const radius=Math.min(rect.width,rect.height)*.29;
  await chart.click({position:{x:rect.width/2+radius*Math.cos(target),y:rect.height/2+radius*Math.sin(target)}});
  await expect(toy).toHaveAttribute('aria-pressed','true');await expect(rows).toHaveCount(2);
  await expect(rows.filter({hasText:'Refund'})).toContainText('Fictional Grove Toys');
  await all.click();await expect(rows).toHaveCount(4);await close();

  await selectReportAccount(page,fixture.cash_id);await ready();
  await expect(card).toContainText('$55.00');await open();await expect(rows).toHaveCount(2);
  await expect(toy).toHaveCount(0);await expect(rows.filter({hasText:'North Books'})).toHaveCount(2);await close();
  await selectReportAccount(page,'');await ready();
  await chooseMonth('12');await expect(card).toContainText('$105.00');await open();
  await expect(modal.locator('.tr-season-intro')).toContainText('Nov 30');
  await expect(rows).toHaveCount(4);await close();
  await chooseMonth('03');await expect(panel.locator('[data-action="season-detail"]')).toHaveCount(0);
  await chooseMonth('11');
}
