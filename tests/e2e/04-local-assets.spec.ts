import { test, expect, Page, BrowserContext } from '@playwright/test';
import { loginCustomer, loginAdmin } from './helpers';

/**
 * Strict local-only asset test. Every non-origin request is aborted and
 * collected; the core storefront/admin pages must still render and work.
 */
const VIEWPORTS = [
    { name: 'mobile-360', width: 360, height: 780 },
    { name: 'mobile-390', width: 390, height: 844 },
    { name: 'tablet-768', width: 768, height: 1024 },
    { name: 'laptop-1024', width: 1024, height: 768 },
    { name: 'desktop-1440', width: 1440, height: 900 },
];

async function installExternalBlocker(context: BrowserContext, page: Page): Promise<string[]> {
    const external: string[] = [];
    await context.route('**/*', async (route) => {
        const url = route.request().url();
        if (!url.startsWith('http://') && !url.startsWith('https://')) {
            await route.continue();
            return;
        }
        const parsed = new URL(url);
        if (parsed.hostname === '127.0.0.1' || parsed.hostname === 'localhost') {
            await route.continue();
        } else {
            external.push(url);
            await route.abort();
        }
    });
    return external;
}

async function assertImagesAndFonts(page: Page): Promise<void> {
    await page.evaluate(() => document.fonts.ready);
    const broken = await page.evaluate(async () => {
        const imgs = Array.from(document.images);
        for (const img of imgs) {
            img.scrollIntoView({ block: 'center' });
        }
        await Promise.all(imgs.map((img) => (img.complete ? Promise.resolve() : new Promise<void>((resolve) => {
            img.addEventListener('load', () => resolve(), { once: true });
            img.addEventListener('error', () => resolve(), { once: true });
            setTimeout(() => resolve(), 3000);
        }))));
        window.scrollTo(0, 0);
        return imgs
            .filter((img) => img.src && !img.src.endsWith('/images/placeholder.svg') && ((img.complete && img.naturalWidth === 0) || (img.currentSrc !== '' && img.naturalWidth === 0)))
            .map((img) => img.src);
    });
    expect(broken, `broken local images on ${page.url()}`).toEqual([]);
    const localFont = await page.evaluate(() => document.fonts.check('16px Vazirmatn'));
    expect(localFont, 'Vazirmatn local font must load').toBeTruthy();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow, `horizontal overflow on ${page.url()}`).toBeLessThanOrEqual(1);
}

test('all five viewports, three themes and core pages work with all third-party requests blocked', async ({ browser }) => {
    test.setTimeout(180_000);
    const externalAll: string[] = [];
    const consoleErrors: string[] = [];

    for (const vp of VIEWPORTS) {
        const context = await browser.newContext({ viewport: { width: vp.width, height: vp.height }, locale: 'fa-IR' });
        const page = await context.newPage();
        const external = await installExternalBlocker(context, page);
        page.on('console', (msg) => { if (msg.type() === 'error') consoleErrors.push(`${vp.name}: ${msg.text()}`); });
        page.on('pageerror', (err) => consoleErrors.push(`${vp.name}: ${err.message}`));

        const home = await page.goto('/');
        expect(home?.status()).toBe(200);
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        for (const theme of ['light', 'dark', 'signature']) {
            await page.evaluate((t) => (window as any).eliTheme.set(t), theme);
            await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
            await assertImagesAndFonts(page);
        }
        await page.evaluate(() => (window as any).eliTheme.set('light'));

        for (const path of ['/products', '/product/pyrahn-mydy-plysh-borgondy', '/cart', '/login']) {
            const res = await page.goto(path);
            expect(res?.status(), `${vp.name} ${path}`).toBeLessThan(400);
            await assertImagesAndFonts(page);
        }
        externalAll.push(...external.map((u) => `${vp.name}: ${u}`));
        await context.close();
    }

    expect(externalAll, 'No page may request a non-origin asset or service').toEqual([]);
    expect(consoleErrors, 'No browser console errors').toEqual([]);
});

test('offline page, local manifest and service worker cache upgrade are honest and local', async ({ page, context }) => {
    test.setTimeout(120_000);
    const external = await installExternalBlocker(context, page);
    const response = await page.goto('/');
    expect(response?.status()).toBe(200);

    await page.evaluate(async () => {
        await navigator.serviceWorker.ready;
    });
    const swState = await page.evaluate(async () => {
        const reg = await navigator.serviceWorker.getRegistration();
        const keys = await caches.keys();
        return { scope: reg?.scope || '', keys };
    });
    expect(swState.keys.some((k) => k.startsWith('eli-v2'))).toBeTruthy();
    expect(swState.keys.some((k) => k.startsWith('eli-v1'))).toBeFalsy();

    // Seed an obsolete cache, unregister and reload so the new worker activation removes it.
    await page.evaluate(async () => {
        const c = await caches.open('eli-v1-static');
        await c.put('/old', new Response('old'));
        const reg = await navigator.serviceWorker.getRegistration();
        if (reg) await reg.unregister();
    });
    await page.reload();
    await page.evaluate(async () => { await navigator.serviceWorker.ready; });
    const keysAfterUpgrade = await page.evaluate(() => caches.keys());
    expect(keysAfterUpgrade.some((k) => k.startsWith('eli-v1'))).toBeFalsy();
    expect(keysAfterUpgrade.some((k) => k.startsWith('eli-v2'))).toBeTruthy();

    // Offline navigation returns the local offline page (system fonts, inline CSS only).
    await context.setOffline(true);
    const offlineResp = await page.goto('/some-offline-page');
    expect(offlineResp?.status()).toBe(200);
    await expect(page.locator('h1')).toContainText('الی گالری');
    await expect(page.locator('a[href="/"]')).toBeVisible();
    const html = await page.content();
    expect(html).not.toMatch(/https?:\/\/(?!www\.w3\.org)/);
    await context.setOffline(false);

    // Authenticated/private routes are never cached by the service worker.
    await page.goto('/cart');
    const cachedUrls = await page.evaluate(async () => {
        const out: string[] = [];
        for (const key of await caches.keys()) {
            const cache = await caches.open(key);
            for (const req of await cache.keys()) out.push(new URL(req.url).pathname);
        }
        return out;
    });
    for (const privatePrefix of ['/cart', '/checkout', '/account', '/admin', '/payment', '/login']) {
        expect(cachedUrls.some((u) => u === privatePrefix || u.startsWith(privatePrefix + '/'))).toBeFalsy();
    }
    expect(external).toEqual([]);
});

test('customer checkout/profile/support and admin pages work with third-party requests blocked', async ({ browser }) => {
    test.setTimeout(180_000);
    const externalAll: string[] = [];
    const problems: string[] = [];

    const customerCtx = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'fa-IR' });
    const customer = await customerCtx.newPage();
    const customerExternal = await installExternalBlocker(customerCtx, customer);
    customer.on('console', (m) => { if (m.type() === 'error') problems.push(`customer console: ${m.text()}`); });
    customer.on('pageerror', (e) => problems.push(`customer pageerror: ${e.message}`));
    await loginCustomer(customer, '09121110009');
    for (const path of ['/account', '/account/profile', '/account/support', '/account/loyalty', '/account/orders']) {
        const res = await customer.goto(path);
        expect(res?.status(), path).toBeLessThan(400);
        await assertImagesAndFonts(customer);
    }
    const prod = await customer.goto('/product/pyrahn-mydy-plysh-borgondy');
    expect(prod?.status()).toBe(200);
    const chip = customer.locator('button.chip[aria-pressed]').first();
    if (await chip.count()) await chip.click();
    await customer.getByRole('button', { name: /افزودن به سبد خرید/ }).click();
    await expect(customer.locator('#eli-toasts')).toContainText('محصول به سبد خرید اضافه شد');
    const checkout = await customer.goto('/checkout');
    expect(checkout?.status()).toBeLessThan(400);
    await expect(customer.locator('main')).toContainText('تسویه');
    await assertImagesAndFonts(customer);
    externalAll.push(...customerExternal.map((u) => `customer: ${u}`));
    await customerCtx.close();

    const adminCtx = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'fa-IR' });
    const admin = await adminCtx.newPage();
    const adminExternal = await installExternalBlocker(adminCtx, admin);
    admin.on('console', (m) => { if (m.type() === 'error') problems.push(`admin console: ${m.text()}`); });
    admin.on('pageerror', (e) => problems.push(`admin pageerror: ${e.message}`));
    await loginAdmin(admin);
    for (const path of ['/admin', '/admin/orders', '/admin/customers', '/admin/support', '/admin/content', '/admin/marketing', '/admin/appearance', '/admin/settings']) {
        const res = await admin.goto(path);
        expect(res?.status(), path).toBeLessThan(400);
        await assertImagesAndFonts(admin);
    }
    externalAll.push(...adminExternal.map((u) => `admin: ${u}`));
    await adminCtx.close();

    expect(externalAll, 'No customer/admin page may request a non-origin asset or service').toEqual([]);
    expect(problems, 'No customer/admin console errors').toEqual([]);
});
