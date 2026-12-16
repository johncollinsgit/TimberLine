import { expect, test, type Locator } from "@playwright/test";

const offer = "$499 one-time setup + $299/month. Additional text, email, and AI usage fees may apply.";

test("visitors can choose a slideshow scene and return to the mountain opening", async ({ page }) => {
    await page.route("**/", async (route) => {
        const response = await route.fetch({
            headers: { ...route.request().headers(), host: "theeverbranch.com" },
        });
        await route.fulfill({ response });
    });
    await page.emulateMedia({ reducedMotion: "reduce" });
    await page.goto("/");
    const controls = page.getByRole("group", { name: "Choose a slide" });
    const scene = page.locator('#opening [aria-roledescription="slide"]:visible');
    const buttons = controls.getByRole("button");
    await expect(buttons).toHaveCount(6);

    for (const [index, id] of [[2, "banner-properties"], [5, "banner-camp"], [0, "banner-everbranch"]] as const) {
        const dot = buttons.nth(index);
        await dot.click();
        await expect(dot).toHaveAttribute("aria-current", "true");
        await expect(controls.locator("[aria-current]")).toHaveCount(1);
        await expect(scene).toHaveCount(1);
        await expect(scene).toHaveAttribute("id", id);
    }
});

// Resolve translucent ancestor backgrounds, then compare text luminance (WCAG).
async function contrast(locator: Locator): Promise<number> {
    return locator.evaluate((element) => {
        const rgba = (value: string) => (value.match(/[\d.]+/g) || []).map(Number);
        const layers: number[][] = [];
        for (let node: Element | null = element; node; node = node.parentElement) {
            layers.unshift(rgba(getComputedStyle(node).backgroundColor));
        }
        let background = [255, 255, 255];
        for (const layer of layers) {
            const alpha = layer[3] ?? 1;
            background = background.map((channel, i) => layer[i] * alpha + channel * (1 - alpha));
        }
        const foreground = rgba(getComputedStyle(element).color);
        const alpha = foreground[3] ?? 1;
        const text = background.map((channel, i) => foreground[i] * alpha + channel * (1 - alpha));
        const luminance = (rgb: number[]) => rgb.map((channel) => {
            const v = channel / 255;
            return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
        }).reduce((sum, v, i) => sum + v * [0.2126, 0.7152, 0.0722][i], 0);
        const values = [luminance(text), luminance(background)].sort((a, b) => a - b);
        return (values[1] + 0.05) / (values[0] + 0.05);
    });
}

test("public header and workflow steps retain readable default, hover and focus states", async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.emulateMedia({ reducedMotion: "reduce" });
    await page.goto("/platform/promo");
    const results: Record<string, number> = {};
    for (const [name, locator] of [
        ["plans", page.locator(".eb-studio-nav__links").getByRole("link", { name: "Plans", exact: true })],
        ["example", page.locator(".eb-studio-demo__grid:not([hidden]) .eb-studio-button")],
        ["module", page.locator(".eb-guide__panel:not([hidden]) .eb-guide__card").first()],
        ["module-description", page.locator(".eb-guide__panel:not([hidden]) .eb-guide__card p").first()],
        ["step", page.getByRole("button", { name: /your team moves/i })],
    ] as const) {
        await expect(locator).toBeVisible();
        results[`${name}-default`] = await contrast(locator);
        expect(results[`${name}-default`]).toBeGreaterThanOrEqual(4.5);
        await locator.hover();
        await expect.poll(() => locator.evaluate((element) => element.matches(":hover"))).toBe(true);
        await locator.evaluate(async (element) => {
            getComputedStyle(element).color;
            await Promise.all(element.getAnimations().map((animation) => animation.finished.catch(() => {})));
        });
        results[`${name}-hover`] = await contrast(locator);
        expect(results[`${name}-hover`]).toBeGreaterThanOrEqual(4.5);
        await page.mouse.move(0, 0);
        if (await locator.evaluate((element) => element.matches("a, button"))) {
            await page.keyboard.press("Tab");
            await locator.focus();
            await expect(locator).toBeFocused();
            await expect(locator).toHaveCSS("outline-style", "solid");
            await expect(locator).toHaveCSS("outline-width", "3px");
        }
    }
    await testInfo.attach("contrast-ratios", { body: JSON.stringify(results), contentType: "application/json" });
});

for (const width of [390, 820, 1440]) {
    test(`core public pages fit ${width}px and retain their primary action`, async ({ page }, testInfo) => {
        await page.setViewportSize({ width, height: 1000 });
        await page.emulateMedia({ reducedMotion: "reduce" });
        const results = [];
        for (const path of ["/platform/promo", "/platform/plans", "/platform/start", "/platform/demo", "/platform/contact", "/explore/modules", "/platform/examples/field"]) {
            const response = await page.goto(path);
            expect(response?.status()).toBe(200);
            const dimensions = await page.evaluate(() => ({ viewport: innerWidth, content: document.documentElement.scrollWidth }));
            expect(dimensions.content, `${path} horizontal overflow`).toBeLessThanOrEqual(dimensions.viewport + 1);
            if (["/platform/promo", "/platform/plans", "/platform/start"].includes(path)) {
                const screenshot = testInfo.outputPath(`${path.split("/").pop()}-${width}.png`);
                await page.screenshot({ path: screenshot });
                await testInfo.attach(`${path}-${width}`, { path: screenshot, contentType: "image/png" });
            }
            const action = path === "/platform/start"
                ? page.getByRole("button", { name: "Start free trial", exact: true })
                : ["/platform/demo", "/platform/contact"].includes(path)
                    ? page.locator('main button[type="submit"]').first()
                    : path === "/platform/promo"
                        ? page.getByRole("link", { name: "Start free trial", exact: true }).first()
                        : page.getByRole("link", { name: /start an online store|get started|create a workspace|choose a template/i }).first();
            await action.scrollIntoViewIfNeeded();
            await expect(action).toBeVisible();
            const box = await action.boundingBox();
            expect(box!.x).toBeGreaterThanOrEqual(0);
            expect(box!.x + box!.width).toBeLessThanOrEqual(width + 1);
            results.push({ path, ...dimensions, primaryAction: await action.innerText() });
        }
        await testInfo.attach("responsive-pages", { body: JSON.stringify(results), contentType: "application/json" });
    });
}

test("public forms expose accessible labels including optional fields", async ({ page }) => {
    for (const path of ["/platform/start", "/platform/demo", "/platform/contact"]) {
        await page.goto(path);
        for (const details of await page.locator("details").all()) {
            await details.locator("summary").click();
        }
        for (const field of await page.locator('form input:not([type="hidden"]), form select, form textarea').all()) {
            if (await field.isVisible()) await expect(field).toHaveAccessibleName(/\S/);
        }
    }
});

test("the current offer and conditional fees are visible before requesting access", async ({ page }) => {
    await page.emulateMedia({ reducedMotion: "reduce" });
    for (const path of ["/platform/promo", "/platform/plans", "/platform/start", "/explore/modules"]) {
        await page.goto(path);
        const disclosure = page.getByText(path === "/platform/plans" ? "Additional text, email, and AI usage fees may apply." : offer);
        await expect(disclosure.filter({ visible: true }).first()).toBeVisible();
        if (path === "/platform/plans") {
            const store = page.getByRole("article", { name: "Everbranch Store" });
            const rate = await page.locator("[data-store-promotion]").count() ? "$24" : "$39";
            await expect(store).toContainText(`${rate}/month per business`);
            await expect(store).toContainText("No setup fee");
            await expect(store.getByRole("link", { name: "Start an online store" })).toHaveAttribute("href", "/platform/start?intent=store");
            const solo = page.getByRole("article", { name: "Solo Trades" });
            await expect(solo).toContainText("$100/month for one person");
            await expect(solo).toContainText("$150 one-time setup");
            await expect(solo).toContainText("For plumbers, electricians, HVAC technicians");
            await expect(solo).toContainText("Up to 30 minutes with John");
            await expect(solo.getByRole("link")).toHaveAttribute("href", "/platform/contact?intent=walkthrough&offer=solo");
            const guided = page.getByRole("article", { name: "Everbranch Signature" });
            await expect(guided).toContainText("Up to two hours of private development with John each month");
            for (const card of [solo, guided]) await expect(card).toContainText("A website and your own customized web app");
            await expect(guided.getByRole("link", { name: "Work with a developer" })).toHaveAttribute("href", "/platform/contact?intent=walkthrough&offer=signature");
        }
    }
    await page.goto("/platform/start");
    const summary = page.getByRole("complementary", { name: "Your setup" });
    await expect(summary).toContainText("$299");
    await expect(summary).toContainText("$499");
    await expect(summary).toContainText("$798");
    const choice = page.locator('input[name="template"][value="generic"]');
    await choice.check();
    await page.getByRole("button", { name: "Save template", exact: true }).click();
    await expect(page).toHaveURL(/\/platform\/build$/);
    await expect(page.getByRole("status").filter({ hasText: "Your template is saved." })).toBeVisible();
    await page.reload();
    await expect(choice).toBeChecked();
});

test("the parent site presents the same offer at phone, tablet and desktop widths", async ({ page }, testInfo) => {
    // Resolve this public host through the disposable loopback server only.
    await page.route("**/*", async (route) => {
        const url = new URL(route.request().url());
        if (url.hostname !== "evergrovesoftware.com") return route.abort();
        const response = await route.fetch({
            url: `http://127.0.0.1:4177${url.pathname}${url.search}`,
            headers: { ...route.request().headers(), host: "evergrovesoftware.com" },
        });
        await route.fulfill({ response });
    });
    await page.emulateMedia({ reducedMotion: "reduce" });
    for (const width of [390, 820, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto("http://evergrovesoftware.com/");
        const pricing = page.locator("#pricing");
        await pricing.scrollIntoViewIfNeeded();
        await expect(pricing).toContainText(offer);
        await expect(pricing).toContainText("$499 one-time");
        await expect(pricing.locator(".eg-pricing-card")).toHaveCount(1);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
        const screenshot = testInfo.outputPath(`evergrove-pricing-${width}.png`);
        await page.screenshot({ path: screenshot });
        await testInfo.attach(`parent-pricing-${width}`, { path: screenshot, contentType: "image/png" });
    }
});


test("Store Branch discovery keeps the selected Branch and skips template selection", async ({ page }) => {
    await page.goto("/explore/modules/messaging");
    await expect(page.getByText("Included with Everbranch Store", { exact: true }).filter({ visible: true }).first()).toBeVisible();
    await expect(page.locator("main")).not.toContainText("$19.99");
    const action = page.locator('a[href*="intent=store"][href*="branch=messaging"]').first();
    await expect(action).toHaveAccessibleName("Start an online store");
    await action.click();
    await expect(page).toHaveURL(/\/platform\/signup$/);
    await expect(page.getByRole("heading", { name: "Create account" })).toBeVisible();
});

test("comparison shows all three plans together with readable monthly prices", async ({ page }, testInfo) => {
    await page.goto("/platform/plans");
    await page.emulateMedia({ reducedMotion: "reduce" });
    await expect(page.getByText("U.S. businesses only · Prices in USD")).toBeVisible();
    const table = page.getByRole("table", { name: "Compare plans" });
    for (const width of [320, 375, 390, 430, 768, 1280]) {
        await page.setViewportSize({ width, height: 900 });
        await page.evaluate(() => document.fonts.ready);
        await page.evaluate(() => window.scrollTo(0, 0));
        if (width === 390) await page.screenshot({path: testInfo.outputPath("offer-390.png"), scale: "css"});
        const enterprise = page.getByRole("article", { name: "Everbranch Enterprise" });
        await expect(enterprise).toContainText("Unlimited seats per department.");
        const button = (await enterprise.getByRole("link").boundingBox())!;
        expect(button.height).toBeGreaterThanOrEqual(48);
        expect(button.x + button.width).toBeLessThanOrEqual(width);
        await enterprise.screenshot({path: testInfo.outputPath(`enterprise-${width}.png`), scale: "css"});
        await page.getByRole("link", { name: "Compare plans" }).click();
        await expect(table).toBeInViewport();
        if (width <= 430) {
            expect((await page.locator("#compare-plans").boundingBox())!.height).toBeLessThan(555);
        }
        const row = table.getByRole("row", { name: /Developer time|Dev time/ });
        await expect(row.getByRole("cell")).toHaveText(["None", "30 min", "2 hours"]);
        const headers = await table.getByRole("columnheader").filter({ hasText: "/mo" }).all();
        expect(headers).toHaveLength(3);
        for (const [i, header] of headers.entries()) {
            const position = (await header.boundingBox())!;
            const cell = (await row.getByRole("cell").nth(i).boundingBox())!;
            expect(position.x).toBeGreaterThanOrEqual(0);
            expect(position.x + position.width).toBeLessThanOrEqual(width);
            expect(Math.abs(position.x - cell.x)).toBeLessThanOrEqual(1);
            expect(await header.evaluate(el => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(1);
        }
        await page.locator("#compare-plans").screenshot({path: testInfo.outputPath(`compare-${width}.png`), scale: "css"});
    }
});

test("the Store timer changes both displayed prices at expiry without a reload", async ({ page }) => {
    await page.clock.install({ time: new Date("2035-03-01T10:00:00Z") });
    await page.goto("/platform/plans");
    const promotion = page.locator("[data-store-promotion]");
    const store = page.getByRole("article", { name: "Everbranch Store" });
    if (await promotion.count()) {
        const timer = page.getByRole("timer");
        await expect(timer).toBeVisible();
        const remaining = await promotion.evaluate(el => Number(el.getAttribute("data-end")) - Number(el.getAttribute("data-now")));
        const before = await timer.textContent();
        await page.clock.fastForward(2000);
        await expect(timer).not.toHaveText(before!);
        // Playwright's clock uses a signed 32-bit millisecond step.
        const step = 14 * 86400 * 1000;
        for (let left = remaining; left > 0; left -= step) {
            await page.clock.fastForward(Math.min(left, step));
        }
        await expect(promotion).toBeHidden();
    }
    await expect(store).toContainText("$39/month per business");
    await expect(page.getByRole("columnheader", { name: "Store $39/mo" })).toBeVisible();
});

test("Enterprise pricing from help opens the same U.S. team inquiry", async ({ page }) => {
    const destination = "/platform/contact?intent=walkthrough&offer=enterprise";
    await page.route("**/*", route => route.request().method() === "POST"
        ? route.fulfill({ json: { reply: "Unlimited seats per department.", follow_up: destination } })
        : route.continue());
    await page.goto("/platform/plans");
    await page.locator("[data-ask-everbranch-open]:visible").first().click();
    const help = page.getByRole("dialog");
    await help.getByLabel("Your email").fill("team@example.test");
    await help.getByLabel("Your question").fill("How does Enterprise pricing work?");
    await help.getByRole("button", { name: "Ask Everbranch" }).click();
    const request = help.getByRole("link", { name: "Request Enterprise pricing" });
    await expect(request).toBeVisible();
    expect((await request.boundingBox())!.height).toBeGreaterThanOrEqual(44);
    await request.click();
    await expect(page.getByRole("heading", { name: "Tell us about your team" })).toBeVisible();
    await expect(page.locator("input[name=us_business]")).not.toBeChecked();
});

test("pricing and actions fit narrow mobile screens", async ({ page }, testInfo) => {
    await page.goto("/platform/plans");
    for (const width of [320, 375, 390, 430]) {
        await page.setViewportSize({ width, height: 880 });
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
        for (const name of ["Everbranch Store", "Solo Trades", "Everbranch Signature"]) {
            const card = page.getByRole("article", { name });
            const action = await card.getByRole("link").boundingBox();
            const price = await card.locator(".eb-price").boundingBox();
            expect(action!.height).toBeGreaterThanOrEqual(48);
            expect(action!.width).toBeGreaterThan(width * 0.70);
            expect(action!.x + action!.width).toBeLessThanOrEqual(width);
            expect(Math.abs(action!.x - price!.x)).toBeLessThanOrEqual(1);
        }
        if (width === 390) await page.screenshot({path: testInfo.outputPath("plans-390.png"), scale: "css", fullPage: true});
    }
    await page.setViewportSize({width: 1280, height: 900});
    await page.evaluate(() => document.fonts.ready);
    const actions = await page.locator(".eb-offer a").evaluateAll(links => links.map(a => a.getBoundingClientRect().y));
    expect(new Set(actions).size).toBe(1);
    await page.screenshot({path: testInfo.outputPath("plans-1280.png"), scale: "css"});
    const enterprise = page.getByRole("article", { name: "Everbranch Enterprise" });
    await expect(enterprise.getByRole("link", { name: "Request Enterprise pricing" })).toHaveAttribute("href", "/platform/contact?intent=walkthrough&offer=enterprise");
    await page.getByRole("link", {name: "Set up Solo Trades"}).click();
    await expect(page.getByRole("heading", { name: "Plan your setup with John" })).toBeVisible();
    await expect(page.getByText("For plumbers, electricians, HVAC technicians", {exact: false})).toBeVisible();
    await expect(page.getByText("No charge today.", {exact: false})).toBeVisible();
    await expect(page.locator("input[name=source_page]")).toHaveValue("everbranch_walkthrough_solo");
});

test("phones show two illustrated Branches per row with full-size actions", async ({ page }, testInfo) => {
    await page.goto("/explore/modules");
    for (const width of [320, 360, 375, 390, 430]) {
        await page.setViewportSize({ width, height: 820 });
        const tiles = page.locator("[data-module-row]:visible");
        await expect(tiles.first()).toBeVisible();
        expect(await tiles.count()).toBeGreaterThanOrEqual(23);
        const bounds = await tiles.evaluateAll(cards => cards.map(card => {
            const box = card.getBoundingClientRect();
            return { x: box.x, y: box.y, right: box.right, clipped: card.scrollWidth > card.clientWidth + 1 };
        }));
        expect(new Set(bounds.map(box => box.x)).size).toBe(2);
        expect(bounds[0].y).toBe(bounds[1].y);
        expect(bounds[0].right).toBeLessThan(bounds[1].x);
        expect(bounds.every(box => !box.clipped && box.right <= width + 1)).toBe(true);
        await expect.poll(() => tiles.first().locator("img").evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
        if (width === 390) {
            await page.screenshot({path: testInfo.outputPath("public-branches-390.png"), scale: "css"});
        }
    }
    await page.getByRole("heading", { name: "Customers", exact: true }).click();
    const back = page.getByRole("link", { name: "All branches", exact: true });
    await expect(back).toBeVisible();
    expect((await back.boundingBox())!.height).toBeGreaterThanOrEqual(44);
    const detail = page.getByRole("complementary", { name: "Branch details" });
    const start = detail.getByRole("link", { name: "Start an online store", exact: true });
    expect((await start.boundingBox())!.height).toBeGreaterThanOrEqual(44);
    await start.click();
    await expect(page.getByRole("heading", { name: "Create account" })).toBeVisible();
    await expect(page.getByText("Template", { exact: true })).toHaveCount(0);
    await expect(page.locator("form button[type=submit]").first()).toBeInViewport();
});
