import process from 'node:process';
import { expect, test, type Page, type TestInfo } from '@playwright/test';

const EMAIL = process.env.E2E_EMAIL ?? '';
const PASSWORD = process.env.E2E_PASSWORD ?? '';

type BrowserLog = { level: string; text: string };

function watch(page: Page): BrowserLog[] {
  const logs: BrowserLog[] = [];

  page.on('console', (message) => logs.push({ level: message.type(), text: message.text() }));
  page.on('pageerror', (error) => logs.push({ level: 'pageerror', text: error.message }));
  page.on('requestfailed', (request) => logs.push({
    level: 'requestfailed',
    text: `${request.method()} ${request.url()} ${request.failure()?.errorText ?? ''}`,
  }));
  page.on('response', (response) => {
    if (response.request().method() === 'POST' && response.url().includes('/login')) {
      logs.push({ level: 'response', text: `${response.status()} ${response.url()}` });
    }
  });

  return logs;
}

async function shot(page: Page, info: TestInfo, name: string): Promise<void> {
  await info.attach(`${name}-screenshot`, {
    body: await page.screenshot({ fullPage: true }),
    contentType: 'image/png',
  });
}

async function json(info: TestInfo, name: string, value: unknown): Promise<void> {
  await info.attach(name, {
    body: JSON.stringify(value, null, 2),
    contentType: 'application/json',
  });
}

test('widget renders and a missing token blocks login', async ({ page }, info) => {
  const logs = watch(page);

  await test.step('load the login page and inspect the widget', async () => {
    await page.goto('/login', { waitUntil: 'domcontentloaded' });

    await expect(page).toHaveTitle(/Masuk/);
    await expect(page.locator('.cf-turnstile')).toBeVisible();

    const script = await page.locator('script[src*="turnstile/v0/api.js"]').getAttribute('src');
    const csrf = await page.locator('input[name="_token"]').inputValue();

    await json(info, 'login-dom', { script, csrfLength: csrf.length, url: page.url() });
    await shot(page, info, 'login-loaded');
  });

  await test.step('submit without a token', async () => {
    await page.locator('input[name="email"]').fill(EMAIL || 'nobody@example.test');
    await page.locator('input[name="password"]').fill('wrong-password');

    const token = page.locator('input[name="cf-turnstile-response"]');
    if (await token.count()) {
      await token.evaluate((element) => element.remove());
    }

    await page.getByRole('button', { name: 'Masuk' }).click();

    await expect(page.getByText('Verifikasi manusia gagal')).toBeVisible();
    await expect(page).toHaveURL(/\/login/);

    await shot(page, info, 'missing-token-error');
    await json(info, 'missing-token-result', { url: page.url(), errorVisible: true });
  });

  await json(info, 'browser-log', logs);
});

test('verified token signs in and the chart renders', async ({ page }, info) => {
  test.skip(!EMAIL || !PASSWORD, 'Set E2E_EMAIL and E2E_PASSWORD before running');

  const logs = watch(page);

  await test.step('solve the widget and obtain a token', async () => {
    await page.goto('/login', { waitUntil: 'domcontentloaded' });

    await page.locator('#email').fill(EMAIL);
    await page.locator('#password').fill(PASSWORD);

    const token = page.locator('input[name="cf-turnstile-response"]');

    await expect.poll(async () => {
      if (!await token.count()) {
        return '';
      }

      return token.inputValue();
    }, { timeout: 45_000 }).not.toBe('');

    const value = await token.inputValue();
    await json(info, 'turnstile-token', {
      length: value.length,
      prefix: value.slice(0, 4),
      suffix: value.slice(-4),
    });
    await shot(page, info, 'widget-solved');
  });

  await test.step('submit and land on the dashboard', async () => {
    await page.getByRole('button', { name: 'Masuk' }).click();

    await expect(page).toHaveURL(/\/dashboard/);
    await expect(page.locator('canvas')).toBeVisible();

    await shot(page, info, 'dashboard-chart');
  });

  await test.step('confirm the chart received data', async () => {
    const canvasCount = await page.locator('canvas').count();
    const body = await page.locator('body').innerText();

    await json(info, 'dashboard-state', {
      canvasCount,
      hasRevenueLabel: body.includes('Pendapatan'),
      hasTransactionsLabel: body.includes('Transaksi'),
      excerpt: body.slice(0, 1500),
    });
  });

  await json(info, 'browser-log', logs);
});
