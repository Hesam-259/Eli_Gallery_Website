import { expect, Page, RequestContext } from '@playwright/test';

export function collectProblems(page: Page) {
    const problems: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') {
            problems.push(`console: ${msg.text()}`);
        }
    });
    page.on('pageerror', (err) => {
        problems.push(`pageerror: ${err.message}`);
    });
    page.on('requestfailed', (req) => {
        const failure = req.failure();
        if (failure && !/ERR_ABORTED/.test(failure.errorText)) {
            problems.push(`requestfailed: ${req.method()} ${req.url()} ${failure.errorText}`);
        }
    });

    return {
        problems,
        async installCspCollector() {
            await page.addInitScript(() => {
                (window as any).__cspViolations = [];
                document.addEventListener('securitypolicyviolation', (event: any) => {
                    (window as any).__cspViolations.push(`${event.violatedDirective} ${event.blockedURI}`);
                });
            });
        },
        async finish() {
            const csp = await page.evaluate(() => (window as any).__cspViolations || []).catch(() => []);
            for (const violation of csp) {
                problems.push(`csp: ${violation}`);
            }
            const failedResponses: string[] = (page as any).__failedResponses || [];
            problems.push(...failedResponses);
            return [...new Set(problems)];
        },
    };
}

export function watchFailedResponses(page: Page) {
    const failed: string[] = [];
    page.on('response', (res) => {
        if (res.status() >= 400) {
            failed.push(`http ${res.status()}: ${res.url()}`);
        }
    });
    return failed;
}

export async function loginCustomer(page: Page, mobile: string) {
    await page.goto('/login');
    await page.fill('#login-mobile', mobile);
    await page.getByRole('button', { name: 'دریافت کد تایید' }).click();
    await expect(page.locator('#login-code')).toBeVisible();
    // Test-only OTP code configured through OTP_TEST_CODE; no real SMS is sent.
    await expect(page.getByText(/حالت آزمایشی: کد/)).toBeVisible();
    await page.fill('#login-code', '123456');
    await page.getByRole('button', { name: 'تایید و ورود' }).click();
    await page.waitForURL('**/account');
}

export async function loginAdmin(page: Page) {
    await page.goto('/admin/login');
    await page.fill('#email', 'admin@eli.test');
    await page.fill('#password', 'Admin@12345');
    await page.getByRole('button', { name: /ورود/ }).click();
    await page.waitForURL('**/admin');
}

export async function assertNoHorizontalOverflow(page: Page) {
    const result = await page.evaluate(() => {
        const overflow = document.documentElement.scrollWidth - window.innerWidth;
        const offenders: string[] = [];
        if (overflow > 2) {
            for (const el of Array.from(document.querySelectorAll('body *'))) {
                const rect = el.getBoundingClientRect();
                if (rect.width > 0 && (rect.right > window.innerWidth + 2 || rect.left < -2)) {
                    const style = getComputedStyle(el);
                    if (style.position === 'fixed') continue;
                    offenders.push(`${el.tagName.toLowerCase()}.${(el.className || '').toString().slice(0, 60)} [${Math.round(rect.left)}..${Math.round(rect.right)}]`);
                    if (offenders.length >= 8) break;
                }
            }
        }
        return { overflow, offenders };
    });
    expect(result.overflow, `overflowing elements: ${result.offenders.join(' | ')}`).toBeLessThanOrEqual(2);
}
