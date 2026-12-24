import { test, expect, request as playwrightRequest } from '@playwright/test';
import { collectProblems, loginCustomer } from './helpers';

test('customer login UI (test OTP), profile, support chat with private attachment, checkout and test payment', async ({ page, browser, baseURL }) => {
    const collector = collectProblems(page);
    await collector.installCspCollector();

    // Uses a fresh mobile so the test is independent from other runs.
    await loginCustomer(page, '09121110002');
    await expect(page).toHaveURL(/\/account/);
    await expect(page.locator('main')).toContainText('حساب کاربری');

    // Customer profile form save.
    await page.goto('/account/profile');
    await expect(page.locator('h1')).toContainText('پروفایل من');
    await page.fill('#pf-name', 'مشتری تست مرورگر');
    await page.fill('#pf-email', 'pw@eli.test');
    await page.getByRole('button', { name: 'ذخیره تغییرات' }).click();
    await expect(page.locator('#eli-toasts')).toContainText('اطلاعات حساب ذخیره شد');
    await page.reload();
    await expect(page.locator('#pf-name')).toHaveValue('مشتری تست مرورگر');

    // Support chat with a private customer attachment.
    await page.goto('/account/support');
    await expect(page.locator('h1')).toContainText('پشتیبانی');
    await page.fill('#chat-body', 'سلام، درباره سایزبندی این محصول سوال دارم.');
    // A real browser-captured PNG keeps the upload on the production image pipeline.
    const uploadImage = await page.screenshot();
    await page.locator('input[type="file"]').setInputFiles({
        name: 'private-note.png',
        mimeType: 'image/png',
        buffer: uploadImage,
    });
    await expect(page.getByText('فایل انتخاب شد')).toBeVisible();
    await page.getByRole('button', { name: 'ارسال پیام' }).click();
    await expect(page.locator('#chat-thread')).toContainText('سلام، درباره سایزبندی این محصول سوال دارم.');
    const attachment = page.locator('#chat-thread img[alt^="پیوست"]').last();
    await expect(attachment).toBeVisible();
    const attachmentUrl = await attachment.getAttribute('src');
    expect(attachmentUrl).toContain('/account/support/attachments/');
    const attachmentResponse = await page.request.get(attachmentUrl!);
    expect(attachmentResponse.status()).toBe(200);
    expect((await attachmentResponse.body()).length).toBeGreaterThan(10);

    // The same private attachment must not be available without the customer session.
    const anonymous = await playwrightRequest.newContext({ baseURL });
    const anonymousResponse = await anonymous.get(attachmentUrl!, { maxRedirects: 0 });
    expect(anonymousResponse.status()).toBe(302);
    expect(anonymousResponse.headers()['location']).toContain('/login');
    await anonymous.dispose();

    // A different customer must not be able to read this private attachment.
    const otherContext = await browser.newContext();
    const otherPage = await otherContext.newPage();
    await loginCustomer(otherPage, '09120000000');
    const otherResponse = await otherPage.request.get(attachmentUrl!, { maxRedirects: 0 });
    expect(otherResponse.status()).toBe(403);
    await otherContext.close();

    // Add an in-stock seeded product to the cart.
    await page.goto('/product/pyrahn-mydy-plysh-borgondy');
    await page.getByRole('button', { name: /افزودن به سبد خرید/ }).click();
    await expect(page.locator('#eli-toasts')).toContainText('محصول به سبد خرید اضافه شد');

    // Checkout steps.
    await page.goto('/checkout');
    await expect(page.locator('h1')).toContainText('تسویه حساب');
    await page.fill('#co-name', 'مشتری تست مرورگر');
    await page.getByRole('button', { name: 'مرحله بعد: نشانی ارسال' }).click();
    await expect(page.getByText('نشانی ارسال', { exact: true })).toBeVisible();
    await page.fill('#addr-title', 'خانه');
    await page.fill('#addr-name', 'مشتری تست مرورگر');
    await page.fill('#addr-mobile', '09121110002');
    await page.fill('#addr-city', 'تهران');
    await page.fill('#addr-address', 'خیابان تست مرورگر، کوچه اول، پلاک ۱۲، واحد ۳');
    await page.getByRole('button', { name: 'مرحله بعد: روش ارسال' }).click();
    await expect(page.getByText('روش ارسال', { exact: true }).first()).toBeVisible();
    await page.locator('input[name="shipping"]').first().check();
    await page.getByRole('button', { name: 'مرحله بعد: بازبینی و پرداخت' }).click();
    await expect(page.locator('h2', { hasText: 'پرداخت آزمایشی' })).toBeVisible();
    await page.getByRole('button', { name: 'ثبت سفارش و رفتن به پرداخت آزمایشی' }).click();
    await page.waitForURL(/\/payment\/test\//);
    await expect(page.locator('main')).toContainText('درگاه آزمایشی الی گالری');

    // Simulated test payment success.
    await page.getByRole('button', { name: 'پرداخت موفق (آزمایشی)' }).click();
    await page.waitForURL(/\/payment\/result\//);
    await expect(page.locator('main')).toContainText('پرداخت');
    const orderResultUrl = page.url();

    // Order is visible in the customer account.
    await page.goto('/account/orders');
    await expect(page.locator('main')).toContainText('سفارش');
    await page.goto(orderResultUrl);
    await expect(page.locator('main')).toContainText('آزمایشی');

    const problems = await collector.finish();
    expect(problems).toEqual([]);
});
