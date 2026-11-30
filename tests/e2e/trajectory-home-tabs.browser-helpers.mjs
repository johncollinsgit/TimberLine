import {checkSeasonalDrilldown} from './trajectory-seasonal-drilldown.browser-helpers.mjs';
import {checkSteadyPies} from './trajectory-steady-pies.browser-helpers.mjs';
import assert from 'node:assert/strict';
import {expect} from '@playwright/test';
import {openReportControls,closeReportControls,selectReportScope,selectReportAccount,selectReportRange} from './trajectory-controls.browser-helpers.mjs';

export async function checkHomeTabs({context, origin, width, populatedHouse, seasonalFixture}) {
  const page=await context.newPage(), errors=[], reads=[];
  page.on('pageerror',error=>errors.push(error.message));
  page.on('request',request=>{if(request.method()==='GET')reads.push(new URL(request.url()));});
  await page.setViewportSize({width,height:900});
  await page.goto(origin+'/trajectory');
  const tabs=page.getByRole('tablist',{name:'Home views'});
  const viewPicker=page.getByRole('combobox',{name:'Home view',exact:true}), phone=width<=900;
  const selectHome=async label=>phone?viewPicker.selectOption({label}):tabs.getByRole('tab',{name:label,exact:true}).click();
  const selectedHome=async (label,id)=>phone?expect(viewPicker).toHaveValue(id):expect(tabs.getByRole('tab',{name:label,exact:true})).toHaveAttribute('aria-selected','true');
  const content=page.locator('#tr-content'), month=page.getByRole('button',{name:/Choose reporting month/});
  const ready=async()=>{await expect(content).toHaveAttribute('aria-busy','false');await expect(content.locator('[role="alert"]')).toHaveCount(0);};
  await ready();
  await expect(page.locator('#tr-add')).toBeEnabled();
  const landscape=page.locator('.tr-home-landscape');
  await expect(landscape).toBeVisible();
  await landscape.evaluate(async node=>{const url=getComputedStyle(node).backgroundImage.slice(5,-2);const picture=new Image();picture.src=url;await picture.decode();});
  const image=content.locator('.vf-season-card img').first();
  if(await image.count()){await expect(image).toBeVisible();await expect.poll(()=>image.evaluate(node=>node.complete && node.naturalWidth>0)).toBe(true);}
  if(process.env.TRAJECTORY_HOME_PREVIEW) await page.screenshot({path:process.env.TRAJECTORY_HOME_PREVIEW+'/home-'+width+'.png'});
  await expect(phone?viewPicker.locator('option'):tabs.getByRole('tab')).toHaveText(['Summary','Transactions','Pie Graphs','Upcoming Bills','Transaction Review']);
  await selectedHome('Summary','overview');
  await selectReportRange(page,'week');await ready();await expect(page.locator('#tr-month-name')).toHaveText('Week');
  await expect(page.locator('#tr-month-year')).toContainText(/\d{4}/);
  await selectReportRange(page,'month');await ready();
  if(phone) await closeReportControls(page);
  else if(await page.locator('#tr-options-toggle').getAttribute('aria-expanded')==='true') await page.keyboard.press('Escape');
  if(seasonalFixture) await checkSeasonalDrilldown(page,seasonalFixture);
  const initial=await month.getAttribute('value');assert.match(initial,/^\d{4}-\d{2}$/);
  if(phone){
    const centers=await page.locator('#tr-page-title,#tr-home-view-picker').evaluateAll(nodes=>nodes.map(node=>{const box=node.getBoundingClientRect();return box.top+box.height/2;}));
    assert.ok(Math.abs(centers[0]-centers[1])<12,'Phone Home and view chooser share a row');
    await expect(page.getByRole('button',{name:'Open expense notifications'})).toBeVisible();
    await expect(page.locator('.tr-assistant-launch')).toBeHidden();
  }
  await month.click();const chooser=page.getByRole('dialog',{name:'Choose reporting month'});
  await expect(chooser.getByLabel('Month',{exact:true})).toBeFocused();
  await chooser.getByLabel('Year',{exact:true}).fill(initial.slice(0,4));
  await page.keyboard.press('Escape');await expect(chooser).toBeHidden();await expect(month).toBeFocused();
  if(width>900){
    for(const viewport of [1280,1440]){
      await page.setViewportSize({width:viewport,height:900});
      const centers=await page.locator('#tr-month-picker,#tr-account-filter,#tr-options-toggle,#tr-home-scope,[data-action="vf-inbox"]').evaluateAll(nodes=>nodes.map(node=>{const rect=node.getBoundingClientRect();return rect.top+rect.height/2;}));
      assert.ok(Math.max(...centers)-Math.min(...centers)<12,'Header controls stay on one row at '+viewport+': '+centers);
    }
    await expect(page.locator('.tr-header #tr-account-filter')).toBeVisible();
    await expect(page.getByRole('button',{name:'Open expense notifications'})).toBeVisible();
    await page.locator('.tr-header #tr-options-toggle').click();
    await expect(page.getByLabel('Reporting period',{exact:true})).toBeVisible();
    await expect(page.getByRole('button',{name:'Add to your plan'})).toBeVisible();
    await page.keyboard.press('Escape');await expect(page.locator('#tr-options-toggle')).toBeFocused();
  }
  if(phone){
    await expect(tabs).toBeHidden();await viewPicker.focus();await selectHome('Transactions');await ready();await expect(viewPicker).toBeFocused();
  } else {
    await tabs.getByRole('tab',{name:'Summary'}).focus();await page.keyboard.press('ArrowRight');await ready();
    await expect(tabs.getByRole('tab',{name:'Transactions',exact:true})).toBeFocused();
  }
  await expect(content.getByRole('group',{name:'Transaction filter'})).toBeVisible();
  if(process.env.TRAJECTORY_HOME_PREVIEW) await page.screenshot({path:process.env.TRAJECTORY_HOME_PREVIEW+'/transactions-'+width+'.png'});
  await content.getByRole('searchbox').fill('No such fixture purchase');
  await content.getByRole('button',{name:'Search',exact:true}).click();
  await expect(content).toContainText('No transactions match this view.');
  await selectHome('Upcoming Bills');await ready();
  await expect(content).toContainText('Calendar-month obligations');
  const beforePie = reads.length;
  await content.evaluate(node => {
    window.pieScreenMounts = 0;
    const observer = new MutationObserver(records => {
      window.pieScreenMounts += records.flatMap(record => [...record.addedNodes])
        .filter(child => child.nodeType === 1 && (child.matches('.vf-finance') || child.querySelector('.vf-finance'))).length;
    });
    observer.observe(node,{childList:true});
    window.stopCountingPies = () => observer.disconnect();
  });
  await selectHome('Pie Graphs');await ready();
  await expect(content.locator('.vf-finance')).toBeVisible();
  assert.equal(await page.evaluate(() => {window.stopCountingPies();return window.pieScreenMounts;}),1,'Warm screen mounts once');
  assert.ok(!reads.slice(beforePie).some(url => /\/(dashboard|analysis|budgets|visual-context)$/.test(url.pathname)),'Warm screen reuses its authorized data');
  await checkSteadyPies(page);
  await selectHome('Transaction Review');await ready();
  await expect(content).toContainText(/review/i);
  await page.goBack();await selectedHome('Pie Graphs','home-pies');
  await selectHome('Summary');await ready();
  const futureStart=reads.length;
  await page.getByRole('button',{name:'Next month'}).click();await ready();
  assert.ok((await month.getAttribute('value'))>initial);
  await expect(content.locator('.tr-budget-comparisons summary')).toBeVisible();
  await selectHome('Transactions');
  await expect(content).toContainText('Recorded activity for this future month is unavailable.');
  await selectHome('Upcoming Bills');await ready();
  await expect(content).toContainText('Calendar-month obligations');
  assert.ok(!reads.slice(futureStart).some(url=>/\/(analysis|dashboard|combined)$/.test(url.pathname)));
  await month.click();
  await chooser.getByLabel('Month',{exact:true}).selectOption('01');
  await chooser.getByLabel('Year',{exact:true}).fill(String(Number(initial.slice(0,4))+2));
  await chooser.getByRole('button',{name:'Show month'}).click();await ready();
  assert.equal(await month.getAttribute('value'), (Number(initial.slice(0,4))+2)+'-01');
  await month.click();
  await chooser.getByLabel('Month',{exact:true}).selectOption(initial.slice(5,7));
  await chooser.getByLabel('Year',{exact:true}).fill(initial.slice(0,4));
  await chooser.getByRole('button',{name:'Show month'}).click();await ready();
  await page.getByRole('button',{name:'Previous month'}).click();await ready();
  assert.ok((await month.getAttribute('value'))<initial);
  await expect(content).toContainText('Calendar-month obligations');
  await page.getByRole('button',{name:'Next month'}).click();await ready();
  assert.equal(await month.getAttribute('value'),initial);
  await selectReportScope(page,'both');await ready();
  await expect(content.locator('[data-home-space]')).toHaveCount(2);
  const futureBoth=reads.length;
  await page.getByRole('button',{name:'Next month'}).click();await ready();
  await selectHome('Summary');await ready();
  await expect(content.locator('[data-home-space] .tr-budget-comparisons')).toHaveCount(2);
  for(const label of ['Transactions','Transaction Review','Pie Graphs']){
    await selectHome(label);await ready();await expect(content).toContainText('Recorded activity for this future month is unavailable.');
  }
  await selectHome('Upcoming Bills');await ready();await expect(content.locator('[data-home-space]')).toHaveCount(2);
  assert.ok(!reads.slice(futureBoth).some(url=>/\/(analysis|dashboard|combined)$/.test(url.pathname)));
  await page.getByRole('button',{name:'Previous month'}).click();await ready();
  await selectHome('Pie Graphs');await ready();
  await expect(content.locator('[data-home-space]')).toHaveCount(2);
  for(const label of ['Transactions','Transaction Review']){await selectHome(label);await ready();}
  await selectHome('Summary');await ready();
  await expect(content).toContainText('External spending');
  await openReportControls(page);
  const accounts=page.locator('#tr-account-filter');
  const baseAccountOption=seasonalFixture ? accounts.locator(`optgroup option[value="${seasonalFixture.space_id}:${seasonalFixture.cash_id}"]`) : accounts.locator('optgroup option').first();
  const selected=await baseAccountOption.getAttribute('value');
  await closeReportControls(page);
  await selectReportAccount(page,selected);await ready();
  await expect(accounts).toHaveValue(selected.split(':')[1]);
  await expect(content.locator('[data-home-space]')).toHaveCount(0);
  await content.locator('.tr-budget-comparisons summary').click();
  await expect(content).toContainText('Actuals show only the selected account.');
  await page.getByRole('button',{name:'Previous month'}).click();await ready();
  const ledgerMonth=await month.getAttribute('value');
  const scopes=page.locator('#tr-space-tabs [aria-selected="true"]'), ledgerScope=await scopes.getAttribute('data-scope');
  const menu=page.locator('#tr-mobile-menu'), sidebar=page.locator('.tr-primary-navigation');
  const homeLink=sidebar.getByRole('button',{name:'Home',exact:true});
  const transactionLink=sidebar.getByRole('button',{name:'Transactions',exact:true});
  const footer=page.locator('.vf-mobile-nav');
  if(phone){await menu.click();await expect(menu).toHaveAttribute('aria-expanded','true');}
  await expect(homeLink).toHaveAttribute('aria-current','page');
  await expect(sidebar.getByRole('button').nth(0)).toHaveAccessibleName('Home');
  await expect(sidebar.getByRole('button').nth(1)).toHaveAccessibleName('Transactions');
  await transactionLink.click();await ready();await selectedHome('Transactions','home-transactions');
  await expect(content.getByRole('group',{name:'Transaction filter'})).toBeVisible();
  await expect(content.getByRole('button',{name:'Needs review',exact:true})).toHaveAttribute('aria-pressed','true');
  if(seasonalFixture) {
    const reviewed=content.getByRole('row').filter({hasText:'Fictional North Books'});
    await expect(reviewed).toHaveCount(0);
    await content.getByRole('button',{name:'All transactions',exact:true}).click();
    await expect(reviewed).toHaveCount(1);
  }
  await expect(month).toHaveAttribute('value',ledgerMonth);
  await expect(scopes).toHaveAttribute('data-scope',ledgerScope);
  await expect(accounts).toHaveValue(selected.split(':')[1]);
  await expect(sidebar.locator('[aria-current="page"]')).toHaveCount(1);
  await expect(sidebar.locator('[data-tab="home-transactions"]')).toHaveAttribute('aria-current','page');
  if(phone){
    await expect(menu).toHaveAttribute('aria-expanded','false');
    await expect(footer.getByRole('button',{name:'Home',exact:true})).toHaveAttribute('aria-current','page');
    await expect(footer.getByRole('button',{name:'Transactions',exact:true})).toHaveCount(0);
    await menu.click();await expect(transactionLink).toHaveAttribute('aria-current','page');
  }
  if(process.env.TRAJECTORY_HOME_PREVIEW) await page.screenshot({path:process.env.TRAJECTORY_HOME_PREVIEW+'/transactions-sidebar-'+width+'.png'});
  if(phone){await page.keyboard.press('Escape');await expect(menu).toHaveAttribute('aria-expanded','false');}
  await page.getByRole('button',{name:'Next month'}).click();await ready();
  for(const label of ['Transactions','Transaction Review','Pie Graphs','Upcoming Bills']){
    await selectHome(label);await ready();await expect(accounts).toHaveValue(selected.split(':')[1]);
  }
  await selectHome('Summary');await ready();await content.locator('.tr-budget-comparisons summary').click();
  const overflow=await page.evaluate(width=>[...document.querySelectorAll('body *')].filter(node=>{const rect=node.getBoundingClientRect();return rect.width>0 && rect.right>width+1 && !node.closest('aside')}).map(node=>[node.tagName,node.className,node.id,Math.round(node.getBoundingClientRect().right)]).slice(0,25),width);
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth)<=width+1,JSON.stringify(overflow));
  await page.goto(origin+'/trajectory?tab=house');await ready();
  await expect(content.locator('.tr-house')).toBeVisible();
  await expect(page.getByRole('heading',{name:'House',exact:true})).toBeVisible();
  if(populatedHouse) {
    await expect(content).toContainText('Fictional Oak Street house');
    await expect(content).toContainText('$180,000.00');
    await content.locator('article').last().locator('summary').click();
    await expect(content).toContainText('$50,000.00');
    await content.getByRole('button',{name:'Add a property valuation'}).click();
    await expect(page.locator('#tr-dialog')).toBeVisible();await expect(page.locator('[name="asset_type"]')).toHaveValue('property');
    await page.locator('#tr-cancel').click();
    await content.getByRole('button',{name:'Edit loan details'}).last().click();
    await expect(page.locator('#tr-dialog [name="home_lien_type"]')).toHaveValue('heloc');await page.locator('#tr-cancel').click();
    if(process.env.TRAJECTORY_HOME_PREVIEW) {
      await page.evaluate(()=>window.scrollTo(0,0));
      await page.screenshot({path:process.env.TRAJECTORY_HOME_PREVIEW+'/house-'+width+'.png'});
    }
  }
  await selectReportScope(page,'business');await ready();
  await expect(content.locator('.tr-house')).toHaveCount(0);
  await selectedHome('Summary','overview');
  for(const label of ['Transactions','Transaction Review','Pie Graphs','Upcoming Bills']){
    await selectHome(label);await ready();
    await expect(page.locator('#tr-space-tabs [data-scope="business"]')).toHaveAttribute('aria-selected','true');
  }
  assert.deepEqual(errors,[]);
  await page.close();
}
