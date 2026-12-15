
import { test, expect } from '@playwright/test';

// TC-E2E-001: Membuka halaman login
test('TC-E2E-001 | Halaman login dapat dibuka', async ({ page }) => {
  const response = await page.goto('/login');

  expect(response?.status()).toBe(200);
  await expect(page).toHaveURL(/login/);
  await expect(page.locator('#identifier')).toBeVisible();
  await expect(page.locator('#password')).toBeVisible();
});

// TC-E2E-003: Login dengan kredensial tidak valid
test('TC-E2E-003 | Login ditolak dengan kredensial tidak valid', async ({ page }) => {
  test.setTimeout(60000);

  await page.goto('/login');

  await page.locator('#identifier').fill('username_dummy_tidak_valid');
  await page.locator('#password').fill('PasswordSalah123');
  await page.locator('.login-submit').click();

  await expect(page.locator('[role="alert"]'))
    .toContainText('Email/username atau password salah.');
});
// TC-E2E-004: Login dengan kolom kosong
test('TC-E2E-004 | Login ditolak ketika kolom kosong', async ({ page }) => {
  await page.goto('/login');

  await page.locator('.login-submit').click();

  await expect(page.locator('[role="alert"]'))
    .toContainText('Email atau username wajib diisi.');
});
