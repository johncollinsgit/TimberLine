import { expect, test } from "@playwright/test";

test.describe("Everbranch public studio", () => {
    test("guides visitors through capabilities and demo use cases with the keyboard", async ({ page }) => {
        await page.goto("/platform/promo");
        const customers = page.getByRole("tab", { name: "Customers", exact: true });
        await expect(customers).toHaveAttribute("aria-selected", "true");
        await customers.focus();
        await page.keyboard.press("End");
        const websites = page.getByRole("tab", { name: "Websites", exact: true });
        await expect(websites).toBeFocused();
        await expect(websites).toHaveAttribute("aria-selected", "true");
        const panel = page.getByRole("tabpanel", { name: "Websites", exact: true });
        await expect(panel).toBeVisible();
        await expect(page.locator("#guide-panel-customers")).toBeHidden();
        const start = panel.getByRole("link", { name: "Start an online store", exact: true });
        const managedWebsite = panel.getByRole("link", { name: /Managed Website/ });
        await expect(start).toBeVisible();
        await expect(start).toHaveAttribute("href", new URL("/platform/start?intent=store", page.url()).href);
        await expect(managedWebsite).toBeVisible();
        await expect(managedWebsite).toHaveAttribute("href", new URL("/explore/modules/managed_website", page.url()).href);

        const property = page.getByRole("tab", { name: "Properties", exact: true });
        await property.focus();
        await page.keyboard.press("ArrowRight");
        await expect(page.locator("#demo-panel-trades")).toBeVisible();
        await expect(page.locator("#demo-panel-trades").getByRole("link").first()).toHaveAttribute("href", "https://teams-demo.theeverbranch.com/#trades");
    });

    test("retains the light brand and readable hero under a dark system preference", async ({ page }) => {
        await page.emulateMedia({ colorScheme: "dark", reducedMotion: "reduce" });
        await page.goto("/platform/promo");
        await expect(page.locator("body")).toHaveCSS("background-color", "rgb(255, 255, 255)");
        await expect(page.locator(".eb-studio-hero__note")).toHaveCSS("color", "rgb(73, 97, 84)");
        await expect(page.locator(".eb-motion-preview video")).not.toHaveAttribute("autoplay");
        await expect(page.locator(".eb-motion-preview video")).toHaveAttribute("preload", "none");
    });

    test("keeps the current offer path and primary navigation available", async ({ page }) => {
        await page.goto("/platform/promo");
        await expect(page.locator("[data-studio-hero-slide].is-active")).toBeVisible();
        await expect(page.locator(".eb-studio-nav__actions").getByRole("link", { name: "Pricing", exact: true })).toHaveAttribute("href", /platform\/plans/);
        await expect(page.getByText("A little more room to grow", { exact: true })).toHaveCount(0);
        await expect(page.getByRole("link", { name: "Start free trial", exact: true }).first()).toHaveAttribute("href", /start/);
        await expect(page.getByRole("link", { name: "Plans" }).first()).toBeVisible();
        await expect(page.getByRole("link", { name: "Customer Loop", exact: true, includeHidden: true })).toHaveAttribute("href", "#customer-loop");
        await expect(page.getByRole("link", { name: /plan your customer loop/i })).toHaveAttribute("href", /start/);
        await expect(page.locator("[data-studio-story]")).toBeVisible();
    });

    test("supports keyboard workflow and story-dialog controls", async ({ page }) => {
        await page.goto("/platform/promo");
        await expect(page.locator("[data-studio-story]")).toHaveAttribute("data-studio-mounted", "true");
        const workStep = page.getByRole("button", { name: /your team moves/i });
        await workStep.focus();
        await page.keyboard.press("Enter");
        await expect(workStep).toHaveAttribute("aria-pressed", "true");
        await expect(page.locator("[data-studio-frame-headline]")).toContainText("Monroe Avenue");

        const storyButton = page.getByRole("button", { name: /see the everbranch story/i });
        await storyButton.focus();
        await page.keyboard.press("Enter");
        const storyDialog = page.getByRole("dialog");
        await expect(storyDialog).toBeVisible();
        const dialogBox = await storyDialog.boundingBox();
        const viewport = page.viewportSize();
        expect(dialogBox).not.toBeNull();
        expect(viewport).not.toBeNull();
        expect(Math.abs((dialogBox!.x + dialogBox!.width / 2) - viewport!.width / 2)).toBeLessThan(3);
        expect(Math.abs((dialogBox!.y + dialogBox!.height / 2) - viewport!.height / 2)).toBeLessThan(3);
        await page.keyboard.press("Escape");
        await expect(storyDialog).not.toBeVisible();
        await expect(storyButton).toBeFocused();
    });

    test("honors reduced motion", async ({ page }) => {
        await page.emulateMedia({ reducedMotion: "reduce" });
        await page.goto("/platform/promo");
        await expect(page.locator("[data-studio-story]")).toHaveAttribute("data-studio-mounted", "true");
        await expect(page.locator("[data-studio-hero]")).toHaveAttribute("data-studio-hero-rotation", "reduced");
        await expect(page.locator("[data-studio-hero-slide]")).toHaveCount(3);
        await expect(page.locator("[data-studio-hero-slide].is-active")).toHaveCount(1);
    });

    test("rotates the field-service and owner hero scenes", async ({ page }) => {
        await page.goto("/platform/promo");
        await expect(page.locator("[data-studio-hero]")).toHaveAttribute("data-studio-hero-rotation", "active");
        await expect(page.locator("[data-studio-hero-slide]")).toHaveCount(3);
        await expect(page.locator("[data-studio-hero-slide]").nth(2)).toHaveAttribute("src", /everbranch-field-owner-office\.jpg/);
    });

    test("links every industry card to a dedicated example page", async ({ page }) => {
        await page.goto("/platform/promo");
        const examples = ["retail", "field", "projects", "studio", "practice", "community"];
        await expect(page.locator("[data-industry-option]")).toHaveCount(6);
        for (const discipline of examples) {
            await expect(page.locator(`[data-industry-option="${discipline}"]`)).toHaveAttribute("href", new RegExp(`/platform/examples/${discipline}`));
        }
    });

    test("opens a clearly fictional linkable example with immediate view controls", async ({ page }, testInfo) => {
        const activate = (button: ReturnType<typeof page.getByRole>) =>
            testInfo.project.use.hasTouch ? button.tap() : button.click();
        await page.goto("/platform/examples/projects");
        const demo = page.locator("[data-industry-page]");
        await expect(demo).toHaveAttribute("data-industry-mounted", "true");
        await expect(page.getByRole("link", { name: /back to everbranch/i })).toHaveAttribute("href", /promo#industries/);
        await expect(page.getByRole("link", { name: "Project work" })).toHaveAttribute("aria-current", "page");
        await expect(page.getByRole("tab", { name: "Website" })).toHaveAttribute("aria-selected", "true");
        await expect(page.getByText("Northline Build", { exact: true })).toBeVisible();
        await expect(page.getByText(/not a live customer website or workspace/i)).toBeVisible();
        await expect(page.getByRole("link", { name: /get started/i }).first()).toHaveAttribute("href", /start/);

        await activate(page.getByRole("button", { name: /start a project conversation/i }));
        await expect(page.getByText(/request received/i)).toBeVisible();
        await activate(page.getByRole("button", { name: /open operations workspace/i }));
        await expect(page.getByRole("tab", { name: /operations workspace/i })).toHaveAttribute("aria-selected", "true");

        await activate(page.getByRole("button", { name: "Messages" }));
        await expect(page.getByRole("button", { name: "Messages" })).toHaveAttribute("aria-pressed", "true");
        await expect(page.getByRole("heading", { name: /project update gives/i })).toBeVisible();
        await activate(page.getByRole("button", { name: /send project update/i }));
        await expect(page.getByRole("button", { name: "Reply prepared" })).toBeVisible();
        await activate(page.getByRole("button", { name: "Marketing" }));
        await expect(page.getByRole("button", { name: "Marketing" })).toHaveAttribute("aria-pressed", "true");
        await expect(page.getByText(/before-and-after project journal/i)).toBeVisible();
    });

    test("keeps example controls immediate for reduced-motion visitors and exposes all disciplines", async ({ page }) => {
        await page.emulateMedia({ reducedMotion: "reduce" });
        for (const discipline of ["retail", "field", "projects", "studio", "practice", "community"]) {
            await page.goto(`/platform/examples/${discipline}`);
            await expect(page.locator("[data-industry-page]")).toHaveAttribute("data-industry-mounted", "true");
            await expect(page.getByRole("tab", { name: "Website" })).toHaveAttribute("aria-selected", "true");
        }
        await page.getByRole("button", { name: /open operations workspace/i }).click();
        await expect(page.getByRole("tab", { name: /operations workspace/i })).toHaveAttribute("aria-selected", "true");
    });

    test("has a stable public landing visual", async ({ page }) => {
        await page.emulateMedia({ reducedMotion: "reduce" });
        await page.route("https://fonts.bunny.net/**", (route) => route.abort());
        await page.goto("/platform/promo");
        await page.evaluate(async () => {
            await document.fonts.ready;
            await Promise.all(Array.from(document.images).map((image) => {
                image.loading = "eager";
                return image.decode().catch(() => {});
            }));
        });
        await page.locator(".eb-guide__panel:not([hidden]) .eb-guide__photo").scrollIntoViewIfNeeded();
        await expect(page.locator(".eb-guide__panel:not([hidden]) .eb-guide__photo img")).toBeVisible();
        await expect(page).toHaveScreenshot("studio-landing.png", { fullPage: true, animations: "disabled" });
    });

    test("has a stable public industry-system visual", async ({ page }) => {
        await page.emulateMedia({ reducedMotion: "reduce" });
        await page.route("https://fonts.bunny.net/**", (route) => route.abort());
        await page.goto("/platform/examples/field");
        await page.evaluate(async () => { await document.fonts.ready; });
        await expect(page.locator("[data-industry-page-frame]")).toBeVisible();
        await expect(page).toHaveScreenshot("industry-system.png", { fullPage: true, animations: "disabled" });
    });
});
