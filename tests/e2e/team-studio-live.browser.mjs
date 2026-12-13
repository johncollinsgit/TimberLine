import { mkdtemp, writeFile, rm } from "node:fs/promises";
import { tmpdir } from "node:os";
import { join, resolve } from "node:path";
import { spawn, execFile } from "node:child_process";
import { promisify } from "node:util";
import { chromium } from "playwright";
import assert from "node:assert/strict";
import { createServer } from "node:net";
const exec = promisify(execFile);
const base = resolve();
const probe = createServer();
await new Promise((done) => probe.listen(0, "127.0.0.1", done));
const port = probe.address().port;
await new Promise((done) => probe.close(done));
const dir = await mkdtemp(join(tmpdir(), "codex-teams-studio-"));
await writeFile(join(dir, "db.sqlite"), "");
const env = {
    ...process.env,
    APP_ENV: "testing",
    APP_URL: `http://127.0.0.1:${port}`,
    APP_KEY: "base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI=",
    APP_CONFIG_CACHE: join(dir, "config.php"),
    DB_CONNECTION: "sqlite",
    DB_DATABASE: join(dir, "db.sqlite"),
    DB_URL: "",
    DATABASE_URL: "",
    CACHE_STORE: "array",
    SESSION_DRIVER: "database",
    SESSION_SECURE_COOKIE: "false",
    SESSION_DOMAIN: "",
    MAIL_MAILER: "array",
    QUEUE_CONNECTION: "sync",
    EVERBRANCH_AI_STANDARD_ENABLED: "false",
    TEAM_WORK_ENABLED: "true",
    TEAM_WORK_PREMIUM_ENABLED: "true",
    TEAM_OPERATIONS_ENABLED: "true",
    BCRYPT_ROUNDS: "4",
    NIGHTWATCH_ENABLED: "false",
    TELESCOPE_ENABLED: "false",
    PULSE_ENABLED: "false",
};
let server, browser, page;
try {
    await exec("php", ["artisan", "migrate", "--force", "--no-interaction"], {
        cwd: base,
        env,
        maxBuffer: 2e6,
    });
    const fixture = JSON.parse(
        (
            await exec(
                "php",
                [resolve("scripts/everbranch-team/studio-browser-fixture.php")],
                { cwd: base, env },
            )
        ).stdout,
    );
    env.TEAM_WORK_TENANT_ALLOWLIST = fixture.tenant_id;
    server = spawn(
        "php",
        [
            "artisan",
            "serve",
            "--host=127.0.0.1",
            `--port=${port}`,
            "--no-reload",
        ],
        { cwd: base, env, stdio: "ignore" },
    );
    const origin = env.APP_URL;
    for (let i = 0; i < 100; i++) {
        try {
            await fetch(origin + "/up");
            break;
        } catch {
            await new Promise((done) => setTimeout(done, 100));
        }
    }
    browser = await chromium.launch();
    const context = await browser.newContext();
    await context.route("**/*", (route) =>
        new URL(route.request().url()).hostname === "127.0.0.1"
            ? route.continue()
            : route.abort(),
    );
    const login = await context.request.get(origin + "/login");
    const html = await login.text();
    const csrf = html.match(/<meta name="csrf-token" content="([^"]+)"/)?.[1];
    assert.ok(csrf, "Login CSRF token");
    const signed = await context.request.post(origin + "/login", {
        form: {
            email: "owner@fixture.invalid",
            password: "Fictional-local-only-2026!",
            _token: csrf,
        },
        headers: { Accept: "application/json" },
    });
    assert.ok(
        signed.ok(),
        `Login status ${signed.status()}: ${await signed.text()}`,
    );
    page = await context.newPage();
    page.setDefaultTimeout(10000);
    const errors = [];
    page.on("pageerror", (error) => errors.push(error.message));
    await page.goto(origin + "/teams/studio?tenant=" + fixture.tenant);
    await page
        .getByRole("heading", { name: "Event calendar" })
        .waitFor();
    const manifestHref = await page.locator('link[rel="manifest"]').getAttribute("href");
    assert.ok(manifestHref, "Authenticated studio has a tenant-bound manifest");
    const manifestResponse = await context.request.get(manifestHref);
    assert.ok(manifestResponse.ok());
    const manifest = await manifestResponse.json();
    assert.equal(manifest.id, `/teams/studio?tenant=${fixture.tenant}`);
    assert.equal(manifest.start_url, `/teams/studio?tenant=${fixture.tenant}`);
    assert.equal(manifest.scope, "/teams/");
    assert.equal(manifest.name, "Everbranch Teams");
    assert.deepEqual(new Set(manifest.icons.map((icon) => icon.purpose)), new Set(["any", "maskable"]));
    for (const icon of manifest.icons) {
        const response = await context.request.get(origin + icon.src);
        assert.ok(response.ok(), `Teams icon ${icon.src} loads`);
        const png = await response.body();
        const [width, height] = icon.sizes.split("x").map(Number);
        assert.equal(png.readUInt32BE(16), width);
        assert.equal(png.readUInt32BE(20), height);
    }
    for (const selector of ['link[rel="icon"]', 'link[rel="apple-touch-icon"]']) {
        assert.ok(await page.locator(selector).count(), `Teams provides ${selector}`);
        for (const href of await page.locator(selector).evaluateAll((links) => links.map((link) => link.href))) {
            assert.ok((await context.request.get(href)).ok(), `Teams browser icon ${href} loads`);
        }
    }
    await page.getByRole("button", { name: "New event" }).click();
    await page
        .getByLabel("Event name", { exact: true })
        .fill("Fictional HTTP browser event");
    await page.getByRole("button", { name: "2. Schedule & venue" }).click();
    await page.getByLabel("First show date").fill("2026-11-06");
    await page.getByLabel("Last show date").fill("2026-11-08");
    await page.getByLabel("Venue timezone").fill("America/New_York");
    await page.getByRole("button", { name: "4. Budget", exact: true }).click();
    await page.getByRole("button", { name: "Add fee", exact: true }).click();
    await page.getByLabel("Fee", { exact: true }).fill("Fictional venue");
    await page.getByLabel("Total fee", { exact: true }).fill("100");
    await page.getByRole("button", { name: "5. Review & create" }).click();
    await page
        .getByRole("button", { name: "Calculate authoritative budget" })
        .click();
    await page.getByText("$100.00", { exact: true }).first().waitFor();
    await page
        .getByLabel(
            "I reviewed the assumptions and missing inputs. Freeze this budget revision.",
        )
        .check();
    let interrupted = false;
    await page.route("**/team/studio/create?*", async (route) => {
        if (!interrupted) {
            interrupted = true;
            const response = await route.fetch();
            assert.ok(response.ok(), await response.text());
            await route.abort("failed");
        } else await route.continue();
    });
    await page
        .getByRole("button", { name: "Create event", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Recover original creation" })
        .click();
    await page.getByRole("region", { name: "Event day", exact: true }).waitFor();
    const records = await context.request.get(
        `${origin}/team/operations/records?tenant=${fixture.tenant}&area=${fixture.area_id}&kind=event`,
        { headers: { Accept: "application/json" } },
    );
    const items = (await records.json()).items;
    assert.equal(items.length, 1);
    const eventURL = origin + "/teams/studio?" + new URLSearchParams({
        tenant: fixture.tenant, area: fixture.area_id, view: "event", event: items[0].id,
    });
    const check = page.getByText("Booth checklist", {exact:true});
    await check.click();
    await page.getByText("Edit booth details",{exact:true}).click();
    await page.getByLabel("Booth number",{exact:true}).fill("B-17");
    await page.getByLabel("Pickup address",{exact:true}).fill("11 Fictional Hill");
    await page.getByRole("button",{name:"Save booth details"}).click();
    await page.getByText("B-17",{exact:true}).waitFor();
    await check.click();
    await page.getByRole("button",{name:"Mark Booth set up",exact:true}).click();
    await page.getByRole("button",{name:"Undo Booth set up",exact:true}).waitFor();
    await page.getByText("Event feedback",{exact:true}).click();
    await page.getByLabel("What worked? What would you change?",{exact:true}).fill("Fictional extra banner");
    await page.getByRole("button",{name:"Save feedback"}).click();
    await page.locator(".day-comment").filter({hasText:"Fictional extra banner"}).waitFor({state:"attached"});
    await page.goto(eventURL);
    await page.getByText("B-17",{exact:true}).waitFor();
    await check.click();
    await page.getByRole("button",{name:"Undo Booth set up",exact:true}).waitFor();
    await page.getByText("Event feedback",{exact:true}).click();
    await page.locator(".day-comment").filter({hasText:"Fictional extra banner"}).waitFor();
    await page.getByRole("button",{name:"Back",exact:true}).click();
    await page.getByRole("button",{name:"Booth sales",exact:true}).click();
    await page.getByRole("button",{name:"All events",exact:true}).click();
    const booth = page.locator(".day-sale").filter({hasText:items[0].title});
    await booth.getByText("Link Pay",{exact:true}).waitFor();
    assert.equal(await booth.getByText("$0.00").count(),0);
    await booth.click();
    await check.waitFor();
    await page.getByRole("button",{name:"Back",exact:true}).click();
    await booth.waitFor();
    assert.equal(await page.getByRole("button",{name:"All events",exact:true}).getAttribute("aria-pressed"),"true");

    await page
        .getByRole("navigation", { name: "Phone navigation" })
        .getByRole("button", { name: "My Work", exact: true })
        .click();
    await page.getByRole("button", { name: "New task", exact: true }).click();
    await page.getByRole("dialog").getByRole("button", { name: "Today", exact: true }).click();
    await page
        .getByLabel("New task", { exact: true })
        .fill("Fictional HTTP native task");
    await page
        .getByRole("button", { name: "Create task", exact: true })
        .click();
    await page
        .getByRole("button")
        .filter({ hasText: "Fictional HTTP native task" })
        .click();
    await page
        .getByLabel("New comment", { exact: true })
        .fill("Fictional canonical comment");
    await page
        .getByRole("button", { name: "Post comment", exact: true })
        .click();
    await page
        .locator("pre")
        .filter({ hasText: "Fictional canonical comment" })
        .waitFor();
    const home = page.getByRole("navigation", { name: "Phone navigation" }).getByRole("button", { name: "Home", exact: true });
    await home.click();
    const today = page.locator(".work-totals button").filter({ hasText: "Today" });
    await today.getByText("1", { exact: true }).waitFor();
    await today.click();
    await page.getByRole("button", { name: "Complete Fictional HTTP native task", exact: true }).waitFor();
    await page.goto(origin + "/teams?tenant=" + fixture.tenant);
    const daily = page.locator('#tw-daily [data-deadline="today"]');
    await daily.getByText("1", { exact: true }).waitFor();
    await page.locator(".eb-teams-product-lockup.has-carved").waitFor();
    const boothLink = page.locator("#tw-event-actions [data-booth-sales]");
    await boothLink.waitFor();
    assert.equal(new URL(await boothLink.getAttribute("href"),origin).searchParams.get("area"),fixture.area_id);
    await boothLink.click();
    await page.getByRole("heading",{name:"Booth sales",exact:true}).waitFor();
    await page.goto(origin + "/teams?tenant=" + fixture.tenant);
    await daily.click();
    assert.equal(new URL(page.url()).searchParams.get("tenant"), fixture.tenant);
    await page.locator('.work-dates button[aria-pressed="true"]').filter({ hasText: "Today" }).waitFor();
    await page.getByRole("button", { name: "Complete Fictional HTTP native task", exact: true }).click();
    await page.getByText("Task completed.", { exact: true }).waitFor();
    await home.click();
    await today.getByText("0", { exact: true }).waitFor();
    const fence = await context.request.get(
        `${origin}/team/studio?tenant=${fixture.tenant}&area=${fixture.area_id}`,
        {
            headers: {
                Accept: "application/json",
                "X-Team-Viewer": "99999999",
            },
        },
    );
    assert.equal(fence.status(), 403);
    assert.deepEqual(errors, []);
    console.log(
        JSON.stringify(
            {
                transport: "real Laravel HTTP and private SQLite",
                checks: [
                    "Fortify login and authenticated boot",
                    "tenant-bound studio manifest and actual favicon, touch, any and maskable icon assets",
                    "server cost preview and wizard creation",
                    "lost creation response creates one canonical event",
                    "native task and comment persist through shared commands",
                    "Home count opens due work and reflects completion",
                    "Shared booth plan, setup and feedback survive reopening an event",
                    "The admin sales view keeps unlinked events and list position",
                    "stale viewer fence refuses access",
                    "no runtime errors",
                ],
                provider_writes: false,
            },
            null,
            2,
        ),
    );
} catch (error) {
    if (page)
        console.error(
            "PAGE",
            (await page.locator("main").innerText()).slice(0, 2000),
        );
    throw error;
} finally {
    if (browser) await browser.close();
    if (server && server.exitCode === null) {
        server.kill("SIGTERM");
        await new Promise((done) => server.once("exit", done));
    }
    await rm(dir, { recursive: true, force: true });
}
