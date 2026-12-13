import { expect, test } from "@playwright/test";

test.beforeEach(async ({ page }) => {
    await page.route("**/*", route =>
        new URL(route.request().url()).hostname === "127.0.0.1" ? route.continue() : route.abort()
    );
});

test("people can find a website, see its setup and return to the same search", async ({ page }) => {
    await page.goto("/explore/modules");
    const search = page.getByRole("searchbox", { name: "Search branches" });
    const first = page.locator("[data-module-row]:visible").first();
    await expect(search).toBeInViewport();
    await expect(first).toBeInViewport();
    await expect(page.getByLabel("Business area")).toBeHidden();
    await expect(page.getByRole("button", { name: "Ask Everbranch" })).toHaveCount(0);

    for (const query of ["shop", "products", "inventory", "checkout", "E-commerce", "online store"]) {
        await search.fill(query);
        await expect.poll(() => new URL(page.url()).searchParams.get("q")).toBe(query);
        await expect(first.getByRole("heading")).toHaveText("Everbranch Managed Website");
        if (query === "shop") await expect(page.locator("[data-explorer-count]")).toHaveText("1 branch");
    }

    await first.getByRole("link").click();
    await expect(page.getByRole("heading", { level: 1 })).toHaveText("Everbranch Managed Website");
    await expect(page.getByText(/Selling online/)).toBeInViewport();
    await expect(page.getByRole("link", { name: "Get Started with Everbranch" })).toHaveAttribute("href", /\/platform\/start$/);
    await page.getByRole("link", { name: /All branches/ }).click();
    await expect(search).toHaveValue("online store");
    await expect(first.getByRole("heading")).toHaveText("Everbranch Managed Website");
});

test("a phone visitor can clear a conflicting filter and start with a template", async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 568 });
    await page.goto("/explore/modules?q=inventory");
    await expect(page.locator("[data-explorer-count]")).toHaveText("1 branch");
    await page.locator("summary").filter({ hasText: "Filters & sort" }).click();
    const setup = page.getByRole("combobox", { name: "Setup effort", exact: true });
    expect(await setup.evaluate(el => el.offsetHeight)).toBeGreaterThanOrEqual(44);
    await setup.selectOption("light");
    await expect(page.getByText("No branches match those filters.")).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
    await page.getByRole("button", { name: "Show all branches" }).click();
    await expect(page.getByRole("searchbox")).toHaveValue("");
    await expect(page.getByRole("combobox", { name: "Setup effort", exact: true })).toHaveValue("");
    await expect(page).toHaveURL(/\/explore\/modules$/);
    await page.getByRole("link", { name: "Get Started with Everbranch" }).click();
    await expect(page).toHaveURL(/\/platform\/start$/);
    await expect(page.getByRole("heading", { name: "What kind of business do you run?" })).toBeVisible();
    await expect(page.locator("input[name=template]:checked")).toHaveCount(0);
    await expect(page.getByRole("button", { name: "Ask Everbranch" })).toHaveCount(0);
});
