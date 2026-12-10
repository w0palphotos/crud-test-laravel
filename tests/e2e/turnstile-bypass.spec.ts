import process from 'node:process';
import { expect, test } from '@playwright/test';

const EMAIL = process.env.E2E_EMAIL ?? '';
const PASSWORD = process.env.E2E_PASSWORD ?? '';

test.describe('Turnstile bypass attempts', () => {
  test('a forged token is rejected by the server', async ({ page }) => {
    test.skip(!EMAIL || !PASSWORD, 'Set E2E_EMAIL and E2E_PASSWORD before running');

    await page.goto('/login');

    await page.locator('#email').fill(EMAIL);
    await page.locator('#password').fill(PASSWORD);

    const token = page.locator('input[name="cf-turnstile-response"]');
    await expect(token).toHaveCount(1);
    await token.evaluate((element: HTMLInputElement, value) => {
      element.value = value;
    }, 'bogus-token-for-e2e');

    await page.getByRole('button', { name: 'Masuk' }).click();

    await expect(page.getByText('Verifikasi manusia gagal')).toBeVisible();
    await expect(page).toHaveURL(/\/login/);
  });

  test('an empty token is rejected', async ({ page }) => {
    test.skip(!EMAIL || !PASSWORD, 'Set E2E_EMAIL and E2E_PASSWORD before running');

    await page.goto('/login');

    await page.locator('#email').fill(EMAIL);
    await page.locator('#password').fill(PASSWORD);

    const token = page.locator('input[name="cf-turnstile-response"]');
    await expect(token).toHaveCount(1);
    await token.evaluate((element: HTMLInputElement) => {
      element.value = '';
    });

    await page.getByRole('button', { name: 'Masuk' }).click();

    await expect(page.getByText('Verifikasi manusia gagal')).toBeVisible();
    await expect(page).toHaveURL(/\/login/);
  });

  test('direct HTTP login without a token is rejected', async ({ page, context }) => {
    test.skip(!EMAIL || !PASSWORD, 'Set E2E_EMAIL and E2E_PASSWORD before running');

    await page.goto('/login');
    const csrf = await page.locator('input[name="_token"]').inputValue();

    const response = await context.request.post('/login', {
      form: {
        _token: csrf,
        email: EMAIL,
        password: PASSWORD,
        'cf-turnstile-response': 'bogus-token-direct-http',
      },
    });

    expect([200, 302]).toContain(response.status());

    // A rejected login must not leave an authenticated session behind. If the
    // app ever accepted this, /dashboard would no longer bounce to /login.
    const dashboard = await context.request.get('/dashboard');
    expect(dashboard.url()).toMatch(/\/login/);
  });

  test('api documentation requires the turnstile gate', async ({ page }) => {
    const response = await page.goto('/api/documentation');

    expect(response?.status()).toBeLessThan(400);
    await page.waitForURL('/api/documentation/entry');
    await expect(page.getByRole('heading', { name: 'Dokumentasi API' })).toBeVisible();

    const spec = await page.goto('/docs');
    await page.waitForURL('/api/documentation/entry');
    expect(spec?.status()).toBeLessThan(400);
  });
});
