import { expect, test } from "@playwright/test";

test.beforeEach(async ({ page }) => {
    await page.route("**/", async route => {
        const response = await route.fetch({
            headers: { ...route.request().headers(), host: "theeverbranch.com" },
        });
        await route.fulfill({ response });
    });
    await page.emulateMedia({ reducedMotion: "reduce" });
});

test("visitors can preview a business or start setup, then exit to the original choice", async ({ page }) => {
    await page.goto("/");
    const opening = page.locator("#banner-everbranch");
    const preview = page.getByRole("navigation", { name: "Preview controls" });
    const signup = "Get Started with Everbranch";
    await expect(preview).toBeHidden();
    await expect(opening.getByRole("link", { name: signup })).toHaveAttribute("href", "/platform/start");
    await opening.getByRole("link", { name: "Explore preview" }).click();
    await expect(page.locator("#explore")).toBeInViewport();
    await expect(preview).toBeInViewport();
    await page.getByRole("link", { name: /Try a sample candle sale/ }).click();
    await expect(page).toHaveURL(/#demo-makers\/sale$/);
    await expect(preview.getByRole("link", { name: signup })).toBeInViewport();
    await preview.getByRole("link", { name: "Exit preview" }).click();
    await expect(opening).toBeInViewport();
    await expect(preview).toBeHidden();

    await page.locator(".banner-dots button").nth(1).click();
    await page.locator("#banner-field .home-explore").click();
    await expect(page).toHaveURL(/#demo-field$/);
    await preview.getByRole("link", { name: "Exit preview" }).click();
    await expect(opening).toBeInViewport();
    await expect(page.locator("#identity img")).toBeVisible();
});

test("small screens keep the maker signup and demo navigation clear of preview controls", async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 568 });
    await page.goto("/#audiences-shops");
    const signup = "Get Started with Everbranch";
    await expect(page.locator(".maker-actions").getByRole("link", { name: signup })).toHaveAttribute("href", "/platform/start");
    await page.getByRole("link", { name: "Open the Modern Forestry demo" }).click();
    const controls = page.getByRole("navigation", { name: "Preview controls" });
    await page.getByRole("button", { name: "Open workspace navigation" }).click();
    const menu = page.getByRole("complementary", { name: "Workspace navigation" });
    await expect(menu).toBeInViewport();
    const bar = await controls.boundingBox();
    expect((await menu.boundingBox())!.y).toBeGreaterThanOrEqual(bar!.y + bar!.height - 1);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
    await controls.getByRole("link", { name: signup }).click();
    await expect(page).toHaveURL(/\/platform\/start$/);
});
