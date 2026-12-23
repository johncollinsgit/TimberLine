// Build assets, then run BringShopTest with MAKER_PHOTO_FIXTURES=1 and PRODUCT_SAVE_CAPTURE=retry.
import {chromium, expect, webkit} from '@playwright/test';
import {readFileSync} from 'node:fs';
import {resolve,sep} from 'node:path';
import assert from 'node:assert/strict';

const origin = 'https://marketsandmakers.test';
const output = process.env.MAKER_PHOTO_OUTPUT;
const root = resolve('public');
const pageBody = name => readFileSync('storage/framework/testing/marketplace-bring/'+name+'.html','utf8');
const photo = 'public/images/marketplace/categories/ceramics.jpg';
const withPhoto = readFileSync(photo);
const privatePhotoPath = new URL(pageBody('save-retry-draft-result').match(/<img src="([^"]+)" alt="Saved product photo"/)[1]).pathname;
for (const engine of [chromium,webkit]) {
    const browser=await engine.launch();
    try {
        for (const width of [390,1440,320,768]) {
            const page=await browser.newPage({viewport:{width,height:width>800?900:844},serviceWorkers:'block'});
            page.setDefaultTimeout(4800);
            const errors=[];
            const writes=[];
            const draftWrites=[];
            let pickupChecks=0;
            let sessionChecks=0;
            let testingDraft=false;
            const saved = '/maker/1?tab=products&detail=product-1#product-1';
            const savedDraft = '/maker/1?tab=products&detail=product-1#edit-product-1';
            const draftPreview = '/maker/1/listings/1/preview';
            page.on('pageerror',e=>errors.push(e.message));
            await page.route('**/*',async route=>{
                const req=route.request(),url=new URL(req.url());
                if (url.origin !== origin) return route.abort();
                if (req.method()!=='GET') {
                    if (testingDraft) {
                        draftWrites.push(req);
                        if (draftWrites.length===1) return route.fulfill({status:422,json:{errors:{photos:['Check the draft photo.']}}});
                        if (draftWrites.length===2) return route.abort('connectionreset');
                        return route.fulfill({json:{url:savedDraft}});
                    }
                    writes.push(req);
                    if (writes.length===1) return route.fulfill({status:422,json:{errors:{pickup_location_ids:['Choose an approved pickup location.']}}});
                    if (writes.length===2) return route.abort('connectionreset');
                    if (writes.length===3) return route.fulfill({status:419,json:{message:'Page expired.'}});
                    return route.fulfill({json:{url:saved}});
                }
                if (url.pathname==='/maker/1' && req.resourceType()==='fetch') {
                    if (writes.length===3) {
                        sessionChecks++;
                        return route.fulfill({contentType:'text/html',body:pageBody('empty').replaceAll(
                            /name="_token" value="[^"]*"/g, 'name="_token" value="renewed-test-token"')});
                    }
                    pickupChecks++;
                    if (pickupChecks===1) return route.fulfill({status:503,body:''});
                    return route.fulfill({contentType:'text/html',body:pageBody(pickupChecks===2?'empty':'pickup')});
                }
                if (url.searchParams.has('native-failure')) return route.fulfill({
                    contentType:'text/html',body:pageBody('save-retry-invalid')
                });
                if (url.searchParams.has('detail')) return route.fulfill({
                    contentType:'text/html',body:pageBody(testingDraft && draftWrites.length < 4?'save-retry-draft-result':'save-retry-result')
                });
                if (url.pathname==='/maker/1/bring'||url.pathname==='/maker/1') return route.fulfill({
                    contentType:'text/html',body:pageBody(url.pathname.endsWith('/bring')?'intake':'empty')
                });
                if (testingDraft && url.pathname===draftPreview) return route.fulfill({
                    contentType:'text/html',body:pageBody('save-retry-draft-preview')
                });
                if (testingDraft && url.pathname===privatePhotoPath) return route.fulfill({path:photo});
                if (url.pathname.startsWith('/storage/marketplace/')) return route.fulfill({path:photo});
                const path=resolve('public','.'+url.pathname);
                if (!path.startsWith(root+sep)) return route.abort();
                try {return await route.fulfill({path});} catch {return route.abort();}
            });
            const capture=async (name,fullPage=false)=>{
                await page.evaluate(()=>document.fonts.ready);
                await page.waitForTimeout(280);
                if(output && engine===chromium) await page.screenshot({path:output+'-'+name+'-'+width+'.png',animations:'disabled',fullPage});
            };
            await page.goto(origin+'/maker/1?tab=products&native-failure=1#new-product');
            await page.getByText('Reselect any new photos.').waitFor();
            await capture('before',true);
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
            const webp = readFileSync('public/images/marketplace/tr/ginger-root-pottery.webp').toString('base64');
            const chooseUntyped = name => library.evaluate((input, {name, webp}) => {
                const bytes = Uint8Array.from(atob(webp), char => char.charCodeAt(0));
                const transfer = new DataTransfer();
                transfer.items.add(new File([bytes], name));
                input.files = transfer.files;
                input.dispatchEvent(new Event('change', {bubbles:true}));
            }, {name, webp});
            await chooseUntyped('new.avif');
            assert.match(await form.locator('[data-file-error]').innerText(), /Choose JPG, PNG or WebP photos/);
            await chooseUntyped('new.webp');
            assert.equal(await form.locator('[data-file-error]').textContent(),'');
            assert.equal(await form.locator('.listing-thumbs img').count(),2);
            await form.getByLabel('Remove photo 2').click();
            const unsupported = {name:'phone-photo.heic',mimeType:'image/heic',buffer:Buffer.from('unsupported test file')};
            await library.setInputFiles([
                unsupported,
                {name:'large.jpg',mimeType:'image/jpeg',buffer:Buffer.alloc(8 * 1024 * 1024 + 1)},
            ]);
            const warning = form.locator('[data-file-error]');
            assert.match(await warning.innerText(),/2 files.*8 MB/);
            assert.deepEqual(await library.evaluate(input=>Array.from(input.files,f=>f.name)),['camera.jpg']);
            await library.setInputFiles([
                unsupported,
                {name:'new.webp',mimeType:'image/webp',buffer:readFileSync('public/images/marketplace/tr/ginger-root-pottery.webp')},
            ]);
            await capture('mixed-photos',true);
            assert.deepEqual(await library.evaluate(input=>Array.from(input.files,f=>f.name)),['camera.jpg','new.webp']);
            assert.match(await warning.innerText(),/phone-photo\.heic.*JPG, PNG or WebP/);
            await fits();
            await form.locator('[name=title]').fill('Ash mug');
            await form.locator('[name=price]').fill('29.50');
            await form.locator('[name=category]').fill('Pottery');
            await form.locator('[name=description]').fill('Wheel thrown');
            assert.ok(await form.evaluate(f=>f.checkValidity()));
            await expect(form.getByRole('button',{name:'Save product',exact:true})).toBeVisible();
            await form.getByText('Delivery (optional for now)', {exact:true}).click();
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
            assert.ok(await form.evaluate(f=>f.checkValidity()));
            await pickup.check();
            assert.ok(await form.evaluate(f=>f.checkValidity()));
            assert.equal(await form.locator('[name=title]').inputValue(),'Ash mug');
            assert.equal(await form.locator('[name=price]').inputValue(),'29.50');
            assert.deepEqual(await library.evaluate(input=>Array.from(input.files,f=>f.name)),['camera.jpg','new.webp']);
            assert.equal(writes.length,0);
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
            await cta.click();
            await form.getByText('Check your product. Your photos are still here.').waitFor();
            assert.deepEqual(await library.evaluate(input=>Array.from(input.files,f=>f.name)),['camera.jpg','new.webp']);
            assert.equal(await form.locator('[name=title]').inputValue(),'Ash mug');
            await capture('kept-photos',true);
            await pickup.uncheck();
            await form.locator('[name=shipping]').check();
            await cta.click();
            const retry=form.getByRole('button',{name:'Retry save'});
            await form.getByText('Couldn’t confirm the save.').waitFor();
            assert.ok(await form.locator('[name=title]').isDisabled());
            assert.equal(await form.locator('.listing-thumbs img').count(),2);
            await retry.click();
            await form.getByText('Sign in to continue.').waitFor();
            assert.equal(await form.getByRole('link',{name:'Sign in',exact:true}).getAttribute('target'),'_blank');
            assert.equal(sessionChecks,0);
            await retry.click();
            await page.waitForURL(origin+saved);
            await page.getByText('Ash mug',{exact:true}).first().waitFor();
            await page.getByText('In review · Hidden from the shop',{exact:true}).waitFor();
            assert.equal(writes.length,4);
            assert.equal(sessionChecks,1);
            const submissions = await Promise.all(writes.map(async request => {
                assert.equal(new URL(request.url()).pathname,'/maker/1/listings');
                const fields = await new Response(request.postDataBuffer(), {
                    headers:{'content-type':request.headers()['content-type']},
                }).formData();
                assert.deepEqual(fields.getAll('photos[]').map(file=>file.name),['camera.jpg','new.webp']);
                assert.equal(fields.get('title'),'Ash mug');
                assert.equal(fields.get('price'),'29.50');
                assert.equal(fields.get('variant_label'),'Oat');
                assert.equal(fields.get('listing_action'),'submit');
                return fields;
            }));
            assert.equal(new Set(submissions.map(fields=>fields.get('submission_id'))).size,1);
            assert.equal(submissions[0].get('pickup_location_ids[]') !== null,true);
            assert.ok(submissions.slice(1).every(fields=>fields.get('shipping')==='1' && !fields.has('pickup_location_ids[]')));
            assert.equal(submissions[3].get('_token'),'renewed-test-token');
            await capture('result');
            await fits();
            testingDraft=true;
            await page.goto(origin+'/maker/1?tab=products');
            await page.getByRole('link',{name:'Add a product',exact:true}).click();
            await form.locator('[name=title]').fill('Blue glaze cup');
            await library.setInputFiles(shot('private-draft.jpg'));
            const privateSave=form.getByRole('button',{name:'Save private draft',exact:true});
            await privateSave.click();
            await form.getByText('Check your product. Your photos are still here.').waitFor();
            assert.deepEqual(await library.evaluate(input=>Array.from(input.files,f=>f.name)),['private-draft.jpg']);
            await privateSave.click();
            const retryDraft=form.getByRole('button',{name:'Retry private draft'});
            await retryDraft.waitFor();
            assert.ok(await form.locator('[data-listing-save]').isDisabled());
            await retryDraft.click();
            await page.waitForURL(origin+savedDraft);
            await page.getByText('Only your shop can see this draft.').waitFor();
            const savedPhoto=page.getByRole('img',{name:'Saved product photo'});
            await expect(savedPhoto).toBeVisible();
            await expect.poll(() => savedPhoto.evaluate(image => image.naturalWidth)).toBeGreaterThan(0);
            assert.equal(draftWrites.length,3);
            const privateRequests=await Promise.all(draftWrites.map(request=>new Response(request.postDataBuffer(), {
                headers:{'content-type':request.headers()['content-type']},
            }).formData()));
            assert.equal(new Set(privateRequests.map(fields=>fields.get('draft_request'))).size,1);
            for (const fields of privateRequests) {
                assert.equal(fields.get('listing_action'),'draft');
                assert.equal(fields.get('submission_id'),null);
                assert.deepEqual(fields.getAll('photos[]').map(file=>file.name),['private-draft.jpg']);
            }
            await capture('private-draft');
            const addDelivery=page.getByRole('link',{name:'Add pickup or shipping'});
            await expect(addDelivery).toBeInViewport({ratio:1});
            await addDelivery.click();
            const delivery=page.locator('#listing-delivery-1');
            await expect(delivery).toBeFocused();
            await delivery.getByLabel('US shipping').check();
            await expect(page.getByRole('button',{name:'Submit listing for review',exact:true})).toBeVisible();
            await capture('draft-delivery');
            await page.getByRole('link',{name:'Preview product',exact:true}).click();
            await page.waitForURL(origin+draftPreview);
            await expect(page.getByRole('heading',{name:'Blue glaze cup'})).toBeVisible();
            await expect(page.getByText('Price not set',{exact:true})).toBeVisible();
            await expect(page.getByRole('button',{name:'Add to bag'})).toHaveCount(0);
            const previewPhoto=page.getByRole('button',{name:'Blue glaze cup',exact:true});
            await expect.poll(() => previewPhoto.evaluate(image => image.naturalWidth)).toBeGreaterThan(0);
            await capture('draft-preview');
            await previewPhoto.press('Enter');
            const gallery=page.getByRole('dialog');
            await expect(gallery.getByRole('button',{name:'Share photo'})).toHaveCount(0);
            await gallery.getByRole('button',{name:'Close photos'}).click();
            await expect(previewPhoto).toBeFocused();
            await page.getByRole('link',{name:'Back to product',exact:true}).click();
            await page.waitForURL(origin+savedDraft.split('#')[0]);
            await expect(page.getByRole('img',{name:'Saved product photo'})).toBeVisible();
            // A saved draft returns to the same detail URL after submission.
            await addDelivery.click();
            const edit = page.locator('form:has(#listing-delivery-1)');
            await edit.locator('[name=price]').fill('25');
            await edit.locator('[name=category]').fill('Ceramics');
            await edit.locator('[name=description]').fill('Glazed stoneware');
            await delivery.getByLabel('US shipping').check();
            await edit.getByRole('button',{name:'Submit listing for review',exact:true}).click();
            await expect(page.getByText('In review · Hidden from the shop',{exact:true})).toBeVisible();
            await expect(addDelivery).toHaveCount(0);
            assert.equal(draftWrites.length, 4);
            await fits();
            assert.deepEqual(errors,[]);
            await page.close();
            console.log(engine.name(),width,'passed');
        }
    } finally {await browser.close();}
}
