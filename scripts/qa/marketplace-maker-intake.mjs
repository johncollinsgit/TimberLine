// Build assets, then run BringShopTest with MAKER_PHOTO_FIXTURES=1 before this check.
import {chromium, webkit} from '@playwright/test';
import {readFileSync} from 'node:fs';
import {resolve,sep} from 'node:path';
import assert from 'node:assert/strict';

const origin = 'https://marketsandmakers.test';
const output = process.env.MAKER_PHOTO_OUTPUT;
const root = resolve('public');
const pageBody = name => readFileSync('storage/framework/testing/marketplace-bring/'+name+'.html','utf8');
const photo = 'public/images/marketplace/categories/ceramics.jpg';
const withPhoto = readFileSync(photo);
for (const engine of [chromium,webkit]) {
    const browser=await engine.launch();
    try {
        for (const width of [390,1440,320,768]) {
            const page=await browser.newPage({viewport:{width,height:width>800?900:844},serviceWorkers:'block'});
            page.setDefaultTimeout(4800);
            const errors=[];
            const writes=[];
            let pickupChecks=0;
            page.on('pageerror',e=>errors.push(e.message));
            await page.route('**/*',async route=>{
                const req=route.request(),url=new URL(req.url());
                if (url.origin !== origin) return route.abort();
                if (req.method()!=='GET') {
                    writes.push(req);
                    return route.fulfill({contentType:'text/html',body:pageBody('saved')});
                }
                if (url.pathname==='/maker/1' && req.resourceType()==='fetch') {
                    pickupChecks++;
                    if (pickupChecks===1) return route.fulfill({status:503,body:''});
                    return route.fulfill({contentType:'text/html',body:pageBody(pickupChecks===2?'empty':'pickup')});
                }
                if (url.pathname==='/maker/1/bring'||url.pathname==='/maker/1') return route.fulfill({
                    contentType:'text/html',body:pageBody(url.pathname.endsWith('/bring')?'intake':'empty')
                });
                if (url.pathname.startsWith('/storage/marketplace/')) return route.fulfill({path:photo});
                const path=resolve('public','.'+url.pathname);
                if (!path.startsWith(root+sep)) return route.abort();
                try {return await route.fulfill({path});} catch {return route.abort();}
            });
            const capture=async name=>{
                await page.evaluate(()=>document.fonts.ready);
                await page.waitForTimeout(280);
                if(output && engine===chromium) await page.screenshot({path:output+'-'+name+'-'+width+'.png',animations:'disabled'});
            };
            await page.goto(origin+'/maker/1/bring');
            await capture('start');
            const fits = async () => assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
            await fits();
            const website=page.locator('.bring-sources form:has(input[name=website])');
            await website.locator('[name=website]').fill('https://ash-studio.example.test/collections/mugs');
            assert.equal(await website.evaluate(f=>f.checkValidity()),false);
            await website.locator('[name=permission]').check();
            assert.equal(await website.evaluate(f=>f.checkValidity()),true);
            const csv=page.locator('.bring-csv');
            assert.ok(!await csv.locator('input[type=file]').isVisible());
            await csv.locator(':scope > summary').click();
            await csv.locator('input[type=file]').waitFor();
            await fits();
            await csv.locator(':scope > summary').click();
            await page.getByRole('link',{name:'Add a product',exact:true}).click();
            await page.locator('#new-product[open]').waitFor();
            const form=page.locator('#new-product form');
            await form.locator('.listing-camera:not([hidden])').waitFor({state:'attached'});
            await fits();
            const media=await form.locator('.listing-media').boundingBox();
            const title=await form.locator('[name=title]').boundingBox();
            if(width<900) assert.ok(title.y >= media.y + media.height && title.width >= media.width - 2);
            else assert.ok(title.x >= media.x + media.width);
            await capture('form');
            await page.locator('#new-product > summary').click();
            await page.locator('a[href="#new-product"]').click();
            await page.locator('#new-product[open]').waitFor();
            const library=form.locator('input[name="photos[]"]');
            const camera=form.locator('[capture]');
            if (width<800) assert.ok(await camera.isVisible());
            const shot = name => ({name,mimeType:'image/jpeg',buffer:withPhoto});
            await camera.setInputFiles(shot('camera.jpg'));
            await library.setInputFiles(shot('library.jpg'));
            assert.equal(await form.locator('.listing-thumbs img').count(),2);
            await form.getByLabel('Remove photo 2').click();
            assert.deepEqual(await library.evaluate(input=>Array.from(input.files,f=>f.name)),['camera.jpg']);
            await library.setInputFiles(Array.from({length:6},(_,i)=>shot(i+'.jpg')));
            assert.match(await form.locator('[data-file-error]').innerText(),/six photos/);
            assert.equal(await form.locator('.listing-thumbs img').count(),1);
            await library.setInputFiles({name:'new.webp',mimeType:'image/webp',
                buffer:readFileSync('public/images/marketplace/tr/ginger-root-pottery.webp')});
            await form.locator('[name=title]').fill('Ash mug');
            await form.locator('[name=price]').fill('29.50');
            await form.locator('[name=category]').fill('Pottery');
            await form.locator('[name=description]').fill('Wheel thrown');
            assert.equal(await form.evaluate(f=>f.checkValidity()),false);
            const setup=form.locator('[data-pickup-setup]');
            assert.equal(await setup.locator('a[target="_blank"][rel="noopener"]').count(),2);
            const check=setup.getByRole('button',{name:'Check pickup locations'});
            await check.scrollIntoViewIfNeeded();
            await capture('pickup');
            await fits();
            await check.click();
            await setup.getByText(/Couldn’t check/).waitFor();
            await check.click();
            await setup.getByText(/open yet/).waitFor();
            await check.click();
            const pickup=form.getByLabel('Pickup at Saturday Market');
            await pickup.waitFor();
            assert.equal(await form.evaluate(f=>f.checkValidity()),false);
            await pickup.check();
            assert.ok(await form.evaluate(f=>f.checkValidity()));
            assert.equal(await form.locator('[name=title]').inputValue(),'Ash mug');
            assert.equal(await form.locator('[name=price]').inputValue(),'29.50');
            assert.deepEqual(await library.evaluate(input=>Array.from(input.files,f=>f.name)),['camera.jpg','new.webp']);
            assert.equal(writes.length,0);
            await pickup.uncheck();
            await form.locator('[name=shipping]').check();
            await form.locator('.listing-options summary').click();
            await form.locator('[name=variant_label]').fill('Oat');
            await form.locator('.listing-options summary').click();
            assert.equal(await form.evaluate(f=>f.checkValidity()),true);
            await page.locator('#new-product').evaluate(node=>node.scrollIntoView({block:'start',behavior:'instant'}));
            await capture('filled');
            const cta=form.getByRole('button',{name:'Submit listing for review'});
            await cta.scrollIntoViewIfNeeded();
            assert.ok(await cta.evaluate(el=>{
                const box=el.getBoundingClientRect();
                return el.contains(document.elementFromPoint(box.x+box.width/2,box.bottom-2));
            }));
            await form.getByRole('button',{name:'Submit listing for review'}).click();
            await page.getByText('Ash mug',{exact:true}).first().waitFor();
            assert.equal(writes.length,1);
            assert.equal(new URL(writes[0].url()).pathname,'/maker/1/listings');
            const fields=writes[0].postDataBuffer().toString('latin1');
            assert.ok(fields.includes('camera.jpg') && fields.includes('new.webp') && !fields.includes('library.jpg'));
            assert.equal((fields.match(/name="photos\[\]"/g)||[]).length,2);
            assert.ok(fields.includes('29.50') && fields.includes('Oat'));
            await fits();
            assert.deepEqual(errors,[]);
            await page.close();
            console.log(engine.name(),width,'passed');
        }
    } finally {await browser.close();}
}
