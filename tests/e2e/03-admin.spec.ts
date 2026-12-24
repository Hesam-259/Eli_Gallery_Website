import { test, expect } from '@playwright/test';
import { collectProblems, loginAdmin } from './helpers';

test.describe.configure({ mode: 'serial' });

test('admin login, dashboard, all sections, CRUD, inventory, order status, marketing and forms', async ({ page }) => {
    page.on('dialog', (dialog) => dialog.accept());
    const collector = collectProblems(page);
    await collector.installCspCollector();

    await loginAdmin(page);
    await expect(page.locator('main')).toContainText('درآمد واقعی این ماه');
    await expect(page.locator('main')).toContainText('آزمایشی');

    // Every admin section must load without errors.
    const sections = [
        '/admin/products', '/admin/categories', '/admin/inventory', '/admin/orders',
        '/admin/customers', '/admin/marketing', '/admin/support', '/admin/reviews',
        '/admin/content', '/admin/appearance', '/admin/reports', '/admin/staff',
        '/admin/logs', '/admin/settings',
    ];
    for (const section of sections) {
        const response = await page.goto(section);
        expect(response?.status(), section).toBe(200);
        await expect(page.locator('main')).toBeVisible();
    }

    // Product CRUD.
    await page.goto('/admin/products');
    await page.getByRole('button', { name: 'محصول جدید' }).click();
    await page.fill('#p-name', 'محصول تست مرورگر');
    await page.fill('#p-slug', 'pw-test-product');
    await page.fill('#p-price', '1230000');
    const variant = page.locator('[wire\\:key^="var-"]').first();
    await variant.locator('input[aria-label="کد کالا"]').fill('PW-SKU-001');
    await variant.locator('input[aria-label="رنگ"]').fill('مشکی');
    await variant.locator('input[aria-label="سایز"]').fill('M');
    await variant.locator('input[aria-label="موجودی"]').fill('10');
    await page.getByRole('button', { name: 'ذخیره محصول' }).click();
    let productRow = page.locator('tr', { hasText: 'محصول تست مرورگر' });
    await expect(productRow).toBeVisible();

    await productRow.getByRole('button', { name: 'ویرایش' }).click();
    await page.fill('#p-name', 'محصول تست مرورگر ویرایش‌شده');
    await page.getByRole('button', { name: 'ذخیره محصول' }).click();
    productRow = page.locator('tr', { hasText: 'محصول تست مرورگر ویرایش‌شده' });
    await expect(productRow).toBeVisible();

    await productRow.getByRole('button', { name: 'حذف' }).click();
    await expect(page.locator('tr', { hasText: 'محصول تست مرورگر ویرایش‌شده' })).toHaveCount(0);

    // Category CRUD.
    await page.goto('/admin/categories');
    await page.getByRole('button', { name: 'افزودن جدید' }).click();
    await page.fill('#c-name', 'دسته تست مرورگر');
    await page.fill('#c-slug', 'pw-test-category');
    await page.getByRole('button', { name: 'ذخیره', exact: true }).click();
    const categoryRow = page.locator('tr', { hasText: 'دسته تست مرورگر' });
    await expect(categoryRow).toBeVisible();
    await categoryRow.getByRole('button', { name: 'حذف' }).click();
    await expect(page.locator('tr', { hasText: 'دسته تست مرورگر' })).toHaveCount(0);

    // Inventory adjustment.
    await page.goto('/admin/inventory');
    await page.getByRole('button', { name: 'تعدیل' }).first().click();
    await page.fill('#inv-qty', '77');
    await page.fill('#inv-note', 'تست مرورگر');
    await page.getByRole('button', { name: 'ثبت تغییر' }).click();
    await expect(page.locator('#eli-toasts')).toContainText('موجودی');

    // Order status change on the order created by the customer browser test.
    await page.goto('/admin/orders');
    await page.locator('tbody tr').first().getByRole('button', { name: 'مدیریت' }).click();
    await expect(page.locator('select[aria-label="وضعیت جدید"]')).toBeVisible();
    await page.selectOption('select[aria-label="وضعیت جدید"]', 'processing');
    await page.getByRole('button', { name: 'اعمال وضعیت جدید' }).click();
    await expect(page.locator('#eli-toasts')).toContainText('وضعیت سفارش');
    await expect(page.locator('main')).toContainText('در حال پردازش');

    // Marketing form: create coupon.
    await page.goto('/admin/marketing');
    await page.getByRole('button', { name: 'افزودن جدید' }).click();
    await page.fill('#cp-code', 'PW10');
    await page.fill('#cp-val', '10');
    await page.getByRole('button', { name: 'ذخیره', exact: true }).click();
    await expect(page.locator('main')).toContainText('PW10');

    // Settings validation error must be shown without saving.
    await page.goto('/admin/settings');
    await page.fill('#set-name', '');
    await page.getByRole('button', { name: 'ذخیره تنظیمات' }).click();
    await expect(page.locator('.error-text').first()).toBeVisible();
    await page.fill('#set-name', 'الی گالری');
    await page.fill('#set-email', 'hello@eligallery.ir');
    await page.getByRole('button', { name: 'ذخیره تنظیمات' }).click();
    await expect(page.locator('#eli-toasts')).toContainText('تنظیمات');

    // Appearance form save (it redirects back to the appearance page after saving).
    await page.goto('/admin/appearance');
    await page.fill('#ap-tag', 'شعار تست مرورگر');
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'load' }),
        page.getByRole('button', { name: 'ذخیره تنظیمات ظاهری' }).click(),
    ]);
    await expect(page.locator('#ap-tag')).toHaveValue('شعار تست مرورگر');

    const problems = await collector.finish();
    expect(problems).toEqual([]);
});
