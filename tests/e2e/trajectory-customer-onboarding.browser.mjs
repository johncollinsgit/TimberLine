import assert from 'node:assert/strict';
import {execFile, spawn} from 'node:child_process';
import {mkdir, mkdtemp, rm, writeFile} from 'node:fs/promises';
import {createServer} from 'node:net';
import {tmpdir} from 'node:os';
import {join, resolve} from 'node:path';
import {promisify} from 'node:util';
import {chromium, expect, webkit} from '@playwright/test';
import {openReportControls, selectReportScope} from './trajectory-controls.browser-helpers.mjs';

const exec = promisify(execFile);
const probe = createServer();
await new Promise(done => probe.listen(0, '127.0.0.1', done));
const port = probe.address().port;
await new Promise(done => probe.close(done));
const origin = 'http://127.0.0.1:' + port;
const dir = await mkdtemp(join(tmpdir(), 'trajectory-customer-onboarding-'));
const evidence = resolve(process.env.TRAJECTORY_CUSTOMER_EVIDENCE || 'test-results/trajectory-customer-onboarding');
// Keep the disposable SQLite path in the same form as the PHP safety check on Windows.
const database = join(dir, 'fixture.sqlite').replaceAll('\\', '/');
await writeFile(database, '');
await mkdir(evidence, {recursive: true});
const env = {...process.env, APP_ENV:'testing', APP_DEBUG:'false', APP_CONFIG_CACHE:join(dir,'config.php'),
  APP_URL:origin, APP_KEY:'base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI=', DB_URL:'', DATABASE_URL:'',
  DB_CONNECTION:'sqlite', DB_DATABASE:database, SESSION_DRIVER:'database', SESSION_DOMAIN:'', SESSION_SECURE_COOKIE:'false',
  CACHE_STORE:'database', MAIL_MAILER:'array', QUEUE_CONNECTION:'sync', BCRYPT_ROUNDS:'4', LOG_CHANNEL:'null',
  FORTIFY_ALLOW_REGISTRATION:'true', TRAJECTORY_ENABLED:'true', TRAJECTORY_AI_ENABLED:'false',
  NIGHTWATCH_ENABLED:'false', TELESCOPE_ENABLED:'false', PULSE_ENABLED:'false'};
const password = 'Fictional-onboarding-customer!';
const approveFixture = String.raw`
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'sqlite' || !str_contains(config('database.connections.sqlite.database'), '/trajectory-customer-onboarding-')) {
    throw new RuntimeException('Disposable customer test database required.');
}
$user = App\Models\User::where('email', $argv[1])->sole();
if (($argv[3] ?? '') === 'personal') {
    $tenant=$user->tenants()->where('slug','fixture-studio-'.$user->id)->sole();
    [$personal,$business]=app(App\Services\Trajectory\PilotService::class)->prepare($user,$tenant,true,'both');
    echo json_encode(['personal'=>$personal->id,'business'=>$business->id]);
    return;
}
if ($user->is_active || $user->isAdmin() || $user->role !== 'pouring') throw new RuntimeException('Expected a new pending, non-admin customer.');
$user->forceFill(['is_active'=>true, 'email_verified_at'=>now(), 'password'=>Illuminate\Support\Facades\Hash::make($argv[2])])->save();
$tenant = App\Models\Tenant::create(['name'=>'Fictional studio', 'slug'=>'fixture-studio-'.$user->id]);
App\Models\TenantAccessProfile::create(['tenant_id'=>$tenant->id,'plan_key'=>'base','operating_mode'=>'direct']);
$user->tenants()->attach($tenant->id,['role'=>'owner','membership_active'=>true]);
App\Models\TenantModuleEntitlement::create(['tenant_id'=>$tenant->id,'module_key'=>'trajectory','availability_status'=>'available','enabled_status'=>'enabled','billing_status'=>'included_in_plan','entitlement_source'=>'operator_setup','price_source'=>'catalog']);
App\Models\TenantModuleState::create(['tenant_id'=>$tenant->id,'module_key'=>'trajectory','enabled_override'=>true,'setup_status'=>'in_progress']);
`;
let server, browser;
try {
  await exec('php', ['artisan','migrate','--force','--no-interaction'], {env, maxBuffer:4e6});
  server = spawn('php', ['artisan','serve','--host=127.0.0.1','--port='+port,'--no-reload'], {env,stdio:'ignore'});
  await expect.poll(async () => { try { return (await fetch(origin+'/up')).ok; } catch { return false; } }, {timeout:15000}).toBe(true);
  for (const [name,engine,width] of [['desktop',chromium,1440], ['phone',webkit,390]]) {
    browser = await engine.launch();
    const context = await browser.newContext({viewport:{width,height:900}, reducedMotion:'reduce'});
    await context.route('**/*', route => new URL(route.request().url()).origin===origin ? route.continue() : route.abort());
    const page = await context.newPage();
    page.setDefaultTimeout(15000);
    const email = name+'@fixture.invalid';
    await page.goto(origin+'/trajectory/welcome');
    await page.getByRole('link',{name:'Request access',exact:true}).click();
    await page.getByLabel('Name',{exact:true}).fill('Fictional Customer');
    await page.getByLabel('Email address',{exact:true}).fill(email);
    await page.getByRole('button',{name:'Submit access request'}).click();
    await expect(page).toHaveURL(/\/login/);
    await expect(page.getByText(/Account request submitted/)).toBeVisible();
    // The operator approval, email verification and pilot entitlement are the fixture boundary.
    // Every subsequent account and report action goes through the normal signed-in browser.
    await exec('php',['-r',approveFixture,email,password],{env});
    await page.getByLabel('Email address',{exact:true}).fill(email);
    await page.getByLabel('Password',{exact:true}).fill(password);
    await page.locator('form[action$="/login"] button[type=submit]').click();
    await expect(page).not.toHaveURL(/\/login$/);
    await page.goto(origin+'/trajectory');
    if (await page.locator('#tr-splash-skip').isVisible()) await page.locator('#tr-splash-skip').click();
    await page.getByRole('button',{name:'Set up Fictional studio'}).click();
    await expect(page.getByRole('dialog',{name:'Add Account',exact:true})).toContainText('Business');
    const {personal,business} = JSON.parse((await exec('php',['-r',approveFixture,email,password,'personal'],{env})).stdout);
    await page.goto(origin+'/trajectory?space='+personal);
    if (await page.locator('#tr-splash-skip').isVisible()) await page.locator('#tr-splash-skip').click();
    const guide=page.getByRole('button',{name:'Open guided setup'});
    await expect(guide).toBeVisible();
    await guide.click();
    await expect(page.locator('#tr-welcome-title')).toBeVisible();
    await page.getByRole('button',{name:/^2\. Budget/}).click();
    await page.getByRole('button',{name:'Add a budget target',exact:true}).click();
    const budget=page.getByRole('dialog',{name:'Add Budget',exact:true});
    await budget.locator('[name=name]').fill('Fictional books budget');
    await budget.locator('[name=category]').selectOption('shopping');
    await budget.locator('[name=monthly_cents]').fill('80.25');
    await budget.locator('[name=purpose]').selectOption('spending');
    await budget.locator('[name=effective_on]').fill('2026-12-01');
    await budget.getByRole('button',{name:'Save',exact:true}).click();
    await expect(budget).not.toBeVisible();
    await expect(page.locator('#tr-content')).toContainText('1 targets recorded');
    console.log(name+' non-admin monthly budget $80.25 saved.');
    await page.getByRole('button',{name:/^4\. Bills/}).click();
    await expect(page.getByRole('button',{name:'Review detected bills and subscriptions'})).toBeVisible();
    await page.goto(origin+'/trajectory?space='+personal);
    await expect(page.getByRole('button',{name:'Add Account',exact:true})).toBeVisible();
    await page.getByRole('button',{name:'Add Account',exact:true}).click();
    let dialog = page.getByRole('dialog',{name:'Add Account',exact:true});
    await expect(dialog).toContainText('Personal');
    await expect(dialog).toContainText('Bank linking is unavailable');
    await dialog.getByRole('button',{name:'Add manual account'}).click();
    dialog = page.getByRole('dialog',{name:'Add a manual account'});
    await dialog.getByLabel('Account name').fill('Fictional savings');
    // Hold the real refresh so even a fast runner exercises the post-save gap.
    let release, requested=false;
    const gate = new Promise(resolve => { release=resolve; });
    await page.route('**/dashboard?projection=accounts*',async route=>{
      requested=true;
      await gate;
      await route.continue();
    },{times:1});
    try {
      await dialog.getByRole('button',{name:'Save',exact:true}).click();
      await expect.poll(()=>requested).toBe(true);
      await expect(dialog).toBeVisible();
      await expect(dialog.getByRole('button',{name:'Updating…'})).toBeDisabled();
    } finally { release(); }
    await expect(dialog).not.toBeVisible();
    await expect(page.locator('.tr-account-list-menu summary')).toContainText('Show accounts (1)');
    await page.locator('.tr-account-list-menu summary').click();
    let row = page.locator('.tr-row').filter({has:page.getByText('Fictional savings',{exact:true})});
    await expect(row).toContainText('Unavailable');
    await row.getByRole('button',{name:'Rename'}).click();
    dialog = page.getByRole('dialog',{name:'Rename account'});
    await dialog.getByLabel('Account name').fill('Fictional reserve');
    await dialog.getByRole('button',{name:'Save name'}).click();
    await expect(dialog).not.toBeVisible();
    await expect(page.locator('.tr-account-list-menu')).toContainText('Fictional reserve');
    await page.locator('.tr-account-list-menu summary').click();
    row = page.locator('.tr-row').filter({has:page.getByText('Fictional reserve',{exact:true})});
    await expect(row).toContainText('Personal');
    await row.getByRole('button',{name:'Update balance'}).click();
    dialog = page.getByRole('dialog',{name:'Update observed balance'});
    await dialog.locator('[name=balance]').fill('0');
    await dialog.getByRole('button',{name:'Save',exact:true}).click();
    await expect(row).toContainText('$0.00');
    const csv = 'id,date,merchant,amount,category\nfixture-history,2025-01-15,Fictional books,-12.34,shopping\n';
    for (const attempt of [1,2]) {
      await page.locator('.tr-account-menu').filter({hasText:'More account options'}).locator('summary').click();
      await page.getByRole('button',{name:'Import statement',exact:true}).click();
      const importer=page.getByRole('dialog',{name:'Import statement',exact:true});
      const file=importer.getByLabel('Statement file');
      if (attempt===1) {
        await file.setInputFiles({name:'bad.csv',mimeType:'text/csv',buffer:Buffer.from('id,date,merchant,amount,category\nbad,not-a-date,Bad,1,shopping')});
        await importer.getByRole('button',{name:'Preview'}).click();
        await expect(importer.getByRole('alert')).toBeVisible();
      }
      await file.setInputFiles({name:'historical.csv',mimeType:'text/csv',buffer:Buffer.from(csv)});
      await importer.getByRole('button',{name:'Preview'}).click();
      const review=page.getByRole('dialog',{name:'Review import',exact:true});
      await expect(review).toContainText('Fictional books');
      await review.getByRole('button',{name:'Confirm import'}).click();
      await expect(review).not.toBeVisible();
    }
    const history=await context.request.post(origin+'/trajectory/spaces/'+personal+'/evidence',{
      data:{date:'2025-01-15'},headers:{Accept:'application/json','X-CSRF-TOKEN':await page.locator('meta[name=csrf-token]').getAttribute('content')}
    });
    assert.equal(history.status(),200);
    const entries=await history.json();
    assert.equal(entries.filter(entry=>entry.merchant==='Fictional books' && entry.amount_cents===-1234).length,1);
    for(const [kind,accountName,balance] of [['credit','Fictional card','19.75'],['loan','Fictional auto loan','200.25']]) {
      await page.locator('.tr-account-menu').filter({hasText:'More account options'}).locator('summary').click();
      await page.getByRole('button',{name:'Add manual account',exact:true}).click();
      const manual=page.getByRole('dialog',{name:'Add a manual account'});
      await manual.getByLabel('Account name').fill(accountName);
      await manual.getByLabel('Account type').selectOption(kind);
      await manual.locator('[name=balance]').fill(balance);
      await manual.getByRole('button',{name:'Save',exact:true}).click();
      await expect(page.locator('.tr-row').filter({has:page.getByText(accountName,{exact:true})})).toContainText(balance);
    }
    console.log(name+' credit and loan balances recorded accurately.');
    await page.locator('.tr-account-list-menu summary').click();
    await row.scrollIntoViewIfNeeded();
    await page.screenshot({path:join(evidence,name+'-accounts.png')});
    await page.goto(origin+'/trajectory?space='+personal);
    await selectReportScope(page,'both');
    await openReportControls(page);
    await page.locator('#tr-account-filter').selectOption('add-account');
    dialog = page.getByRole('dialog',{name:'Which space owns this account?'});
    await expect(dialog).toContainText('Personal');
    await dialog.getByRole('link',{name:/Business/}).click();
    await expect(page).toHaveURL(new RegExp('space='+business+'(&|$)'));
    dialog = page.getByRole('dialog',{name:'Add Account',exact:true});
    await expect(dialog).toContainText('Fictional studio');
    await expect(page.locator('#tr-content')).not.toContainText('Fictional reserve');
    await page.screenshot({path:join(evidence,name+'-add-account.png')});
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth),true);
    await context.close();
    await browser.close();
    console.log(name+' passed registration, approved non-admin login, manual account, unknown/zero, rename, failed import recovery, statement replay and Both-space routing.');
  }
} finally {
  await browser?.close();
  server?.kill();
  await rm(dir,{recursive:true,force:true});
}
