import { test, expect } from '@playwright/test';
import { assertNoHorizontalOverflow, collectProblems } from './helpers';

const viewports = [
    { name: 'mobile-360', width: 360, height: 800 },
    { name: 'mobile-390', width: 390, height: 844 },
    { name: 'tablet-768', width: 768, height: 1024 },
    { name: 'desktop-1024', width: 1024, height: 768 },
    { name: 'desktop-1440', width: 1440, height: 900 },
];

for (const vp of viewports) {
    test(`storefront layout, RTL, themes and product flow at ${vp.name}`, async ({ page }) => {
        await page.setViewportSize({ width: vp.width, height: vp.height });
        const collector = collectProblems(page);
        await collector.installCspCollector();

        const home = await page.goto('/');
        expect(home?.status()).toBe(200);
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        await expect(page.locator('html')).toHaveAttribute('lang', 'fa');
        await expect(page).toHaveTitle(/الی گالری/);
        await expect(page.locator('h1').first()).toBeVisible();

        // Light, dark and custom (signature) theme switching via the real theme API.
        for (const theme of ['light', 'dark', 'signature']) {
            await page.evaluate((t) => (window as any).eliTheme.set(t), theme);
            await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
        }
        await page.evaluate(() => (window as any).eliTheme.set('light'));
        await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');

        // Image loading: hero/editorial images must decode successfully.
        const firstImage = page.locator('main img').first();
        await firstImage.scrollIntoViewIfNeeded();
        const imageOk = await firstImage.evaluate((img: HTMLImageElement) => img.complete && img.naturalWidth > 0);
        expect(imageOk).toBeTruthy();

        // Mobile navigation drawer at phone widths.
        if (vp.width < 1024) {
            const drawer = page.locator('aside[aria-label="منوی موبایل"]');
            await page.getByRole('button', { name: 'باز کردن منو' }).click();
            await expect(drawer).toHaveClass(/open/);
            await expect(drawer.getByRole('link', { name: 'همه محصولات', exact: true })).toBeVisible();
            await page.getByRole('button', { name: 'بستن منو' }).click();
            await expect(drawer).not.toHaveClass(/open/);
        } else {
            await expect(page.getByRole('navigation', { name: 'منوی اصلی' })).toBeVisible();
        }

        await assertNoHorizontalOverflow(page);

        // Product listing.
        const listing = await page.goto('/products');
        expect(listing?.status()).toBe(200);
        await expect(page.locator('main h1').first()).toContainText('محصولات');
        await assertNoHorizontalOverflow(page);

        // Product details + variant selection (seeded in-stock product).
        const productResponse = await page.goto('/product/pyrahn-mydy-plysh-borgondy');
        expect(productResponse?.status()).toBe(200);
        await expect(page.locator('h1')).toBeVisible();
        const variantChip = page.locator('button.chip[aria-pressed]').first();
        if (await variantChip.count()) {
            await variantChip.click();
        }
        const addToCart = page.getByRole('button', { name: /افزودن به سبد خرید/ });
        await expect(addToCart).toBeEnabled();
        await addToCart.click();
        await expect(page.locator('#eli-toasts')).toContainText('محصول به سبد خرید اضافه شد');
        await assertNoHorizontalOverflow(page);

        // Cart page shows the added item.
        const cart = await page.goto('/cart');
        expect(cart?.status()).toBe(200);
        await expect(page.locator('main')).toContainText('سبد خرید');
        await expect(page.locator('main')).not.toContainText('سبد خرید شما خالی است');

        const problems = await collector.finish();
        expect(problems).toEqual([]);
    });
}

test('homepage internal links and static assets resolve without 404', async ({ page, request }) => {
    const collector = collectProblems(page);
    await collector.installCspCollector();
    const response = await page.goto('/');
    expect(response?.status()).toBe(200);

    const hrefs: string[] = await page.$$eval('a[href]', (links, origin) =>
        Array.from(
            new Set(
                links
                    .map((a) => {
                        const url = new URL(a.getAttribute('href') || '', origin);
                        return url.origin === origin ? url.pathname + url.search : '';
                    })
                    .filter(Boolean),
            ),
        ),
        new URL(page.url()).origin,
    );
    expect(hrefs.length).toBeGreaterThan(5);
    for (const href of hrefs) {
        if (href.startsWith('/logout')) {
            continue;
        }
        const res = await request.get(href, { maxRedirects: 5 });
        expect(res.status(), `link ${href}`).toBeLessThan(400);
    }

    const favicon = await request.get('/favicon.ico');
    expect(favicon.status()).toBe(200);
    expect((await favicon.body()).length).toBeGreaterThan(100);

    const problems = await collector.finish();
    expect(problems).toEqual([]);
});
