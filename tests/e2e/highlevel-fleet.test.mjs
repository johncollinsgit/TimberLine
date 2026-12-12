import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFileSync, mkdirSync } from 'node:fs';
import { chromium, webkit } from '@playwright/test';

const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
const entry = manifest['resources/js/highlevel/fleet.js'];
const styleFiles = node => [...(node.css||[]), ...(node.imports||[]).flatMap(key=>styleFiles(manifest[key]))];
const styles = [...new Set(styleFiles(entry))];
const fleetLogo = '/brand/everbranch-lockup.svg';
function serveLogo(res) {
  res.setHeader('Content-Type','image/svg+xml');
  return res.end(readFileSync('public'+fleetLogo));
}
async function checkLogo(view) {
  const logo = view.locator('.brand').getByRole('img',{name:'Everbranch',exact:true});
  assert.equal(await logo.getAttribute('src'),fleetLogo);
  await logo.evaluate(image=>image.decode());
  assert.equal(await view.locator('.brand span').textContent(),'Fleet');
}
const fixture = {
  workspace:{name:'Pilot fleet'}, vehicles:Array.from({length:100}, (_,i)=>({id:i+1,device_id:`imei-${i+1}`,name:`Van ${i+1}`,location:{latitude:34.5+i/1000,longitude:-82,reported_at:new Date(Date.now()-3600000).toISOString(),older_reading:true}})),
  connection:{status:'connected',label:'Pilot Bouncie',health:{status:'connected'}},
  settings:{retention_days:30,policy_approved:true,policy_version:'v1',policy_sha256:'a'.repeat(64),tracking_enabled:true,vehicle_limit:100},
  subscription:{status:'FAILED',required:false,setup_allowed:true,has_access:true,collection_active:false,billing_authority:'highlevel'},
  map_key:null,support_email:'support@example.test',
};
for (const browserType of [chromium, webkit]) {
  test(`${browserType.name()} embeds 100 free vehicles without cookies, searches and caps selection at responsive sizes`, async()=>{
    let origin, parentOrigin, exchanges=0, apiCalls=0, bodyData;
    const server=createServer(async(req,res)=>{
      if(req.url===fleetLogo)return serveLogo(res);
      res.setHeader('Content-Type','application/json');
      if(req.url==='/parent'){
        res.setHeader('Content-Type','text/html');
        return res.end(`<iframe title="Everbranch" src="${origin}/launch" style="width:100%;height:100vh;border:0"></iframe><script>addEventListener('message',e=>{if(e.origin==='${origin}'&&e.data.message==='REQUEST_USER_DATA')e.source.postMessage({message:'REQUEST_USER_DATA_RESPONSE',payload:'fixture-encrypted-context'},e.origin)})</script>`);
      }
      if(req.url==='/launch'){
        res.setHeader('Content-Type','text/html');
        return res.end(`<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><div id="fleet-app"></div><script id="fleet-config" type="application/json">${JSON.stringify({challenge:'c'.repeat(64),parentOrigins:[parentOrigin]})}</script>${styles.map(css=>`<link rel="stylesheet" href="/build/${css}">`).join('')}<script type="module" src="/build/${entry.file}"></script>`);
      }
      if(req.url.startsWith('/build/')){
        res.setHeader('Content-Type',req.url.endsWith('.css')?'text/css':'application/javascript');
        return res.end(readFileSync(`public${req.url}`));
      }
      if(req.url==='/crm/fleet/session/challenge')return res.end(JSON.stringify({challenge:'c'.repeat(64)}));
      if(req.url==='/crm/fleet/session/exchange'){
        let body='';for await(const chunk of req)body+=chunk;
        assert.equal(JSON.parse(body).parentOrigin,parentOrigin);
        exchanges++;return res.end(JSON.stringify({token:'t'.repeat(80),expires_at:new Date(Date.now()+900000).toISOString()}));
      }
      if(req.url.startsWith('/crm/fleet/api/')){
        assert.equal(req.headers.cookie,undefined);
        assert.equal(req.headers.authorization,`Bearer ${'t'.repeat(80)}`);
        assert.equal(req.headers['x-everbranch-parent-origin'],parentOrigin);apiCalls++;
        if(req.url.endsWith('/bootstrap'))return res.end(JSON.stringify(fixture));
        if(req.url.endsWith('/devices')&&req.method==='GET')return res.end(JSON.stringify({devices:Array.from({length:101},(_,i)=>({id:`imei-${i+1}`,name:`Van ${i+1}`,selected:i<100})),limit:100}));
        let body='';for await(const chunk of req)body+=chunk;
        bodyData=JSON.parse(body);return res.end(JSON.stringify({saved:true}));
      }
      res.statusCode=404;res.end('{}');
    });
    await new Promise(resolve=>server.listen(0,'0.0.0.0',resolve));
    const port=server.address().port;origin=`http://127.0.0.1:${port}`;parentOrigin=`http://localhost:${port}`;
    const browser=await browserType.launch();
    try{
      const context=await browser.newContext({viewport:{width:1200,height:900}});
      await context.addInitScript(()=>{document.cookie='blocked-test=unused';});
      const page=await context.newPage();await page.goto(`${parentOrigin}/parent`);
      const frame=page.frameLocator('iframe');
      await frame.getByRole('heading',{name:'Your fleet, in view'}).waitFor();
      await checkLogo(frame);
      if(process.env.HIGHLEVEL_SCREENSHOT_DIR && browserType.name()==='chromium'){
        mkdirSync(process.env.HIGHLEVEL_SCREENSHOT_DIR,{recursive:true});
        await page.setViewportSize({width:1280,height:720});
        await page.screenshot({path:`${process.env.HIGHLEVEL_SCREENSHOT_DIR}/fleet.png`});
        await frame.getByRole('button',{name:'Connection',exact:true}).click();
        await page.screenshot({path:`${process.env.HIGHLEVEL_SCREENSHOT_DIR}/connection.png`});
        await frame.getByRole('button',{name:'Settings',exact:true}).click();
        await page.screenshot({path:`${process.env.HIGHLEVEL_SCREENSHOT_DIR}/settings.png`});
        await frame.getByRole('button',{name:'Fleet',exact:true}).click();
        await page.setViewportSize({width:1200,height:900});
      }
      assert.equal(await frame.locator('.vehicle-row').count(),100);
      assert.equal(await frame.locator('#vehicle-total').innerText(),'100 / 100 vehicles');
      assert.doesNotMatch(await frame.locator('#status-banner').innerText(),/Subscription requires attention|Payment requires attention/);
      await frame.getByRole('button',{name:'Settings',exact:true}).click();
      assert.equal(await frame.getByRole('button',{name:'Save settings'}).isEnabled(),true);
      assert.match(await frame.locator('#content').innerText(),/Everbranch Fleet is free for now/);
      await frame.getByRole('button',{name:'Fleet',exact:true}).click();
      await frame.getByRole('searchbox').fill('Van 100');
      assert.equal(await frame.locator('.vehicle-row').count(),1);
      await frame.locator('.vehicle-row').click();
      assert.match(await frame.locator('#vehicle-details').innerText(),/older reading can mean the vehicle is parked/);
      await frame.getByRole('button',{name:'Connection',exact:true}).click();
      await frame.getByText('Manage Bouncie connection',{exact:true}).click();
      assert.equal(await frame.getByRole('button',{name:'Reconnect Bouncie'}).isEnabled(),true);
      await frame.getByRole('button',{name:'Choose vehicles'}).click();
      await frame.locator('#device-form').waitFor();
      await frame.locator('input[value="imei-101"]').check();
      assert.equal(await frame.getByRole('button',{name:'Save vehicle selection'}).isDisabled(),true);
      await frame.locator('input[value="imei-1"]').uncheck();
      await frame.getByRole('button',{name:'Save vehicle selection'}).click();
      await frame.getByRole('heading',{name:'Your fleet, in view'}).waitFor();
      assert.equal(bodyData.devices.length,100);
      assert.equal(bodyData.devices.includes('imei-1'),false);
      assert.equal(bodyData.devices.includes('imei-101'),true);
      await page.setViewportSize({width:390,height:844});
      assert.equal(await frame.locator('.shell').evaluate(el=>el.scrollWidth<=el.clientWidth),true);
      assert.equal(exchanges,1);assert.ok(apiCalls>=4);
      const storage=await page.frames()[1].evaluate(()=>({local:localStorage.length,session:sessionStorage.length}));
      assert.deepEqual(storage,{local:0,session:0});
      await context.close();
    }finally{await browser.close();await new Promise(resolve=>server.close(resolve));}
  });
}

for (const browserType of [chromium, webkit]) {
  test(`${browserType.name()} shows the complete isolated demo and keeps changes off real APIs`, async()=>{
    let calls=0;const server=createServer((req,res)=>{
      if(req.url===fleetLogo)return serveLogo(res);
      if(req.url==='/demo'){
        res.setHeader('Content-Type','text/html');return res.end(`<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><div id="fleet-app"></div><script id="fleet-config" type="application/json">{"demo":true,"parentOrigins":[]}</script>${styles.map(css=>`<link rel="stylesheet" href="/build/${css}">`).join('')}<script type="module" src="/build/${entry.file}"></script>`);
      }
      if(req.url.startsWith('/build/')){res.setHeader('Content-Type',req.url.endsWith('.css')?'text/css':'application/javascript');return res.end(readFileSync(`public${req.url}`));}
      calls++;res.statusCode=404;res.end('{}');
    });await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
    const browser=await browserType.launch();
    try{
      const page=await browser.newPage({viewport:{width:1440,height:1000}});const errors=[],writes=[];page.on('pageerror',e=>errors.push(e.message));page.on('request',r=>{if(!['GET','HEAD','OPTIONS'].includes(r.method()))writes.push(r.url());});
      await page.goto(`http://127.0.0.1:${server.address().port}/demo`);
      await page.getByText('DEMO · Fictional fleet data',{exact:true}).waitFor();
      await checkLogo(page);
      assert.equal(await page.locator('.vehicle-row').count(),6);
      await page.getByRole('heading',{name:'See the whole fleet',exact:true}).waitFor();
      if(process.env.HIGHLEVEL_SCREENSHOT_DIR && browserType.name()==='chromium'){mkdirSync(process.env.HIGHLEVEL_SCREENSHOT_DIR,{recursive:true});await page.screenshot({path:`${process.env.HIGHLEVEL_SCREENSHOT_DIR}/demo-guided-tour.png`,fullPage:true});}
      await page.getByText('2 example trips',{exact:true}).first().waitFor();
      assert.equal(await page.locator('.leaflet-overlay-pane path').count(),10);
      await page.getByRole('button',{name:'Uncheck all vehicles'}).click();
      assert.equal(await page.locator('.leaflet-overlay-pane path').count(),0);
      await page.getByRole('searchbox',{name:'Search vehicles'}).fill('Van 02');
      await page.getByRole('button',{name:'Show search results on map'}).click();
      assert.equal(await page.locator('.leaflet-overlay-pane path').count(),2);
      assert.equal(await page.getByRole('checkbox',{name:'Show Van 02 · Downtown crew on map'}).isChecked(),true);
      await page.getByRole('searchbox',{name:'Search vehicles'}).fill('');
      await page.getByRole('button',{name:'Show search results on map'}).click();
      assert.equal(await page.locator('.leaflet-overlay-pane path').count(),10);
      for(let i=0;i<4;i++)await page.locator('#tour-next').click();
      await page.getByRole('heading',{name:'Plan maintenance and costs',exact:true}).waitFor();
      assert.equal(await page.getByRole('heading',{name:'Upcoming maintenance',exact:true}).count(),1);
      assert.equal(await page.getByRole('heading',{name:'Recently completed service',exact:true}).count(),1);
      assert.match(await page.locator('#content').innerText(),/Fictional maintenance and costs|Transmission service/);
      assert.equal(await page.locator('[data-service]').count(),7);
      await page.getByRole('button',{name:'Back',exact:true}).click();
      await page.getByRole('heading',{name:'Review a trip route',exact:true}).waitFor();
      await page.getByRole('button',{name:'Skip this step',exact:true}).click();
      await page.getByRole('heading',{name:'Plan maintenance and costs',exact:true}).waitFor();
      await page.getByRole('button',{name:'Explore on my own'}).click();
      await page.getByRole('button',{name:'Restart guided tour'}).click();
      await page.getByRole('heading',{name:'See the whole fleet',exact:true}).waitFor();
      await page.getByRole('button',{name:'Explore on my own'}).click();
      assert.equal(await page.locator('#demo-tour').count(),0);
      await page.getByRole('button',{name:'Calendar',exact:true}).click();
      assert.equal(await page.locator('[data-calendar-event]').count(),3);
      const eventSearch=page.getByRole('searchbox',{name:'Search demo events, customers or addresses'});
      await eventSearch.fill('no matching example');
      await page.getByText('No demo events match your search.',{exact:true}).waitFor();
      assert.equal(await page.locator('[data-calendar-event]:visible').count(),0);
      await eventSearch.fill('');

      const event=page.locator('[data-calendar-event="DEMO-event-207"]');
      assert.match(await event.innerText(),/DEMO — termite callback|100 Demo Lane/);
      assert.match(await event.innerText(),/bait stations/);
      assert.equal(await event.locator('tbody tr td').nth(1).innerText(),'6 each');
      assert.equal(await event.locator('tbody tr td').nth(2).innerText(),'12');
      await event.getByRole('button',{name:'Open linked job'}).click();
      const linked=page.locator('[data-job-id="207"]');
      assert.equal(await linked.getAttribute('open'),'');
      assert.match(await linked.innerText(),/DEMO — termite callback|Demo Customer A/);
      assert.equal(await linked.locator('[name="device_id"]').inputValue(),'1');
      await linked.getByRole('button',{name:'Back to calendar event'}).click();
      assert.equal(await event.evaluate(el=>document.activeElement===el),true);
      await page.setViewportSize({width:390,height:844});
      assert.equal(await page.locator('.shell').evaluate(el=>el.scrollWidth<=el.clientWidth),true);
      await event.getByRole('button',{name:'Open linked job'}).click();
      assert.equal(await page.locator('.shell').evaluate(el=>el.scrollWidth<=el.clientWidth),true);
      await linked.getByRole('button',{name:'Add material',exact:true}).click();
      const duplicate=linked.locator('.material-row').last();
      await duplicate.getByLabel('Material',{exact:true}).fill('bait stations');
      await linked.getByRole('button',{name:'Save assignment',exact:true}).click();
      await page.getByText('Combine the two bait stations rows into one quantity.',{exact:true}).waitFor();
      await duplicate.getByRole('button',{name:'Remove material'}).click();
      await linked.locator('[data-material-qty]').fill('15');
      await linked.getByRole('button',{name:'Save assignment',exact:true}).click();
      await page.getByText('Saved.',{exact:true}).waitFor();
      await page.locator('[data-job-id="207"] summary').click();
      await linked.getByRole('button',{name:'Back to calendar event'}).click();
      assert.match(await event.innerText(),/Need 3 more/);
      // Stock remains display-only: saving job demand does not decrement it.
      assert.equal(await event.locator('tbody tr td').nth(2).innerText(),'12');
      if(process.env.HIGHLEVEL_SCREENSHOT_DIR&&browserType.name()==='chromium')await page.screenshot({path:`${process.env.HIGHLEVEL_SCREENSHOT_DIR}/calendar-phone.png`,fullPage:true});
      await page.setViewportSize({width:1440,height:1000});
      await page.locator('[data-calendar-event="DEMO-event-209"]').getByRole('button',{name:'Open linked job'}).click();
      assert.equal(await page.locator('[data-job="209"] [name="device_id"]').inputValue(),'2');
      await page.getByRole('button',{name:'Calendar',exact:true}).click();
      if(process.env.HIGHLEVEL_SCREENSHOT_DIR&&browserType.name()==='chromium')await page.screenshot({path:`${process.env.HIGHLEVEL_SCREENSHOT_DIR}/calendar-desktop.png`,fullPage:true});

      await page.getByRole('button',{name:'Fleet',exact:true}).click();

      assert.equal(await page.locator('.leaflet-container').count(),1);
      assert.match(await page.locator('#vehicle-details').innerText(),/Alex \+ Jordan|North Main/);
      await page.getByRole('button',{name:'Vans',exact:true}).click();
      assert.match(await page.locator('#content').innerText(),/Available|Unavailable/);
      await page.getByRole('button',{name:'Trips & routes',exact:true}).click();
      assert.match(await page.locator('#content').innerText(),/31\.8 miles|Route review|Several scheduled jobs could match/);
      await page.locator('.ops-item summary').first().click();
      await page.getByRole('button',{name:'View route'}).first().click();
      assert.equal(await page.locator('.trip-map.leaflet-container').count(),1);
      await page.getByRole('button',{name:'Maintenance',exact:true}).click();
      assert.match(await page.locator('#content').innerText(),/Mileage threshold reached|Oil and filter change|Completed service/);
      await page.getByRole('button',{name:'Alerts',exact:true}).click();
      await page.locator('.ops-item summary').first().click();
      await page.getByLabel('Assigned to').first().fill('Demo manager');
      await page.getByRole('button',{name:'Save alert'}).first().click();
      await page.getByText('Saved.',{exact:true}).waitFor();
      await page.getByRole('button',{name:'Jobs',exact:true}).click();
      await page.getByRole('button',{name:'Refresh jobs',exact:true}).click();
      await page.getByText('Demo jobs are up to date.',{exact:true}).waitFor();
      await page.locator('.ops-item summary').filter({hasText:'Lighting repair'}).click();
      const job=page.locator('details').filter({hasText:'Lighting repair'});
      await job.getByRole('button',{name:'Save & find nearby vans'}).click();
      await job.getByRole('button',{name:'Assign van'}).first().click();
      await page.getByText('Van assigned.',{exact:true}).waitFor();
      await page.locator('[data-job-id="203"] summary').click();
      assert.equal(await page.locator('[data-job="203"] [name="device_id"]').inputValue(),'6');
      const assignment=page.locator('[data-job="203"]');
      assert.equal(await assignment.locator('[name="latitude"],[name="longitude"]').count(),0);
      assert.doesNotMatch(await page.locator('#content').innerText(),/comma separated|name=quantity|fleet context|Stop latitude|CRM reference/);
      const site=assignment.getByRole('combobox',{name:'Job address',exact:true});
      await site.fill('Oak Street');
      await assignment.getByRole('option').filter({hasText:'100 E North St'}).click();
      const van=assignment.getByRole('combobox',{name:'Van',exact:true});
      await van.fill('Morgan');
      await assignment.getByRole('option').filter({hasText:'Van 02'}).waitFor();
      await van.press('ArrowDown');await van.press('Enter');
      assert.equal(await assignment.locator('[name="device_id"]').inputValue(),'2');
      await assignment.getByRole('button',{name:'Add material',exact:true}).click();
      const row=assignment.locator('.material-row').last();
      await row.getByLabel('Material',{exact:true}).fill('fixtures');
      await row.getByLabel('Quantity',{exact:true}).fill('3');
      await assignment.getByRole('button',{name:'Save assignment',exact:true}).click();
      await page.getByText('Saved.',{exact:true}).waitFor();
      await page.locator('[data-job-id="203"] summary').click();
      assert.equal(await assignment.getByLabel('Job address',{exact:true}).inputValue(),'100 E North St, Greenville, SC');
      assert.equal(await assignment.locator('[name="device_id"]').inputValue(),'2');
      assert.equal(await assignment.locator('.material-row').last().getByLabel('Quantity',{exact:true}).inputValue(),'3');
      if(process.env.HIGHLEVEL_SCREENSHOT_DIR&&browserType.name()==='chromium')await page.screenshot({path:`${process.env.HIGHLEVEL_SCREENSHOT_DIR}/job-form.png`,fullPage:true});
      // Saving one job keeps another job's unfinished input.
      await page.locator('[data-job-id="201"] summary').click();
      await page.locator('[data-job="201"]').getByLabel('Job address',{exact:true}).fill('Draft address for later');
      await assignment.getByLabel('Quantity',{exact:true}).first().fill('22');
      await assignment.getByRole('button',{name:'Save assignment',exact:true}).click();
      await page.getByText('Saved.',{exact:true}).waitFor();
      assert.equal(await page.locator('[data-job="201"]').getByLabel('Job address',{exact:true}).inputValue(),'Draft address for later');
      page.once('dialog',dialog=>dialog.dismiss());
      await page.getByRole('button',{name:'Vans',exact:true}).click();
      assert.equal(await page.getByRole('heading',{name:'Jobs',exact:true}).count(),1);
      page.once('dialog',dialog=>dialog.accept());
      await page.getByRole('button',{name:'Vans',exact:true}).click();
      await page.getByRole('searchbox',{name:'Search vans, crews or materials'}).fill('Alex');
      assert.equal(await page.locator('[data-list-item="vans"]:visible').count(),1);
      await page.locator('[data-list-item="vans"]:visible > summary').click();
      const stock=page.locator('[data-profile="1"]');
      await stock.getByRole('button',{name:'Add material',exact:true}).click();
      await stock.locator('.material-row').last().getByLabel('Material',{exact:true}).fill('breakers');
      await stock.locator('.material-row').last().getByLabel('Quantity',{exact:true}).fill('8');
      await stock.getByRole('button',{name:'Save van'}).click();
      await page.getByText('Saved.',{exact:true}).waitFor();
      await page.locator('[data-list-item="vans"]').first().locator('summary').first().click();
      assert.equal(await page.locator('[data-profile="1"] .material-row').last().getByLabel('Quantity',{exact:true}).inputValue(),'8');
      await page.setViewportSize({width:390,height:844});
      assert.equal(await page.locator('.shell').evaluate(el=>el.scrollWidth<=el.clientWidth),true);
      if(process.env.HIGHLEVEL_SCREENSHOT_DIR&&browserType.name()==='chromium')await page.screenshot({path:`${process.env.HIGHLEVEL_SCREENSHOT_DIR}/van-mobile-form.png`,fullPage:true});
      await page.setViewportSize({width:1440,height:1000});
      if(process.env.HIGHLEVEL_SCREENSHOT_DIR && browserType.name()==='chromium'){
        mkdirSync(process.env.HIGHLEVEL_SCREENSHOT_DIR,{recursive:true});
        for(const [label,file] of [['Fleet','demo-fleet'],['Trips & routes','demo-routes'],['Maintenance','demo-maintenance'],['Alerts','demo-alerts'],['Jobs','demo-dispatch']]){
          await page.getByRole('button',{name:label,exact:true}).click();
          if(label==='Trips & routes')await page.locator('.ops-item summary').first().click();
          await page.screenshot({path:`${process.env.HIGHLEVEL_SCREENSHOT_DIR}/${file}.png`,fullPage:true});
        }
      }
      await page.setViewportSize({width:390,height:844});
      assert.equal(await page.locator('.shell').evaluate(el=>el.scrollWidth<=el.clientWidth),true);
      await page.getByRole('button',{name:'Fleet',exact:true}).click();
      assert.equal(await page.locator('.shell').evaluate(el=>el.scrollWidth<=el.clientWidth),true);
      assert.ok((await page.locator('#route-range input[name="start"]').boundingBox()).width>=130);
      assert.ok((await page.locator('#route-range input[name="end"]').boundingBox()).width>=130);
      if(process.env.HIGHLEVEL_SCREENSHOT_DIR && browserType.name()==='chromium')await page.screenshot({path:`${process.env.HIGHLEVEL_SCREENSHOT_DIR}/demo-mobile-map.png`,fullPage:true});
      await page.goto(`http://127.0.0.1:${server.address().port}/demo#calendar`);
      await page.getByRole('heading',{name:'Calendar',exact:true}).waitFor();
      assert.equal(await page.locator('[data-calendar-event]').count(),3);
      assert.equal(await page.locator('#demo-tour').count(),0);
      assert.deepEqual(errors,[]);assert.deepEqual(writes,[]);assert.equal(calls,0);
    }finally{await browser.close();await new Promise(resolve=>server.close(resolve));}
  });
}
