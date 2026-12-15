
import { test, expect } from '@playwright/test';

test('TC-E2E-005 | Kasir ditolak saat membuka halaman Admin', async ({ page }) => {
  test.setTimeout(60000);

  // Login sebagai Kasir
  await page.goto('/login');

  await page.locator('#identifier').fill(process.env.E2E_KASIR_EMAIL!);
  await page.locator('#password').fill(process.env.E2E_KASIR_PASSWORD!);
  await page.locator('.login-submit').click();

  // Pastikan berhasil masuk ke halaman Kasir
  await expect(page).toHaveURL(/kasir\/pos$/);

  // Coba membuka halaman Admin
  const response = await page.goto('/admin/dashboard');

  // Pastikan akses ditolak dengan HTTP 403
  expect(response?.status()).toBe(403);

  // Pastikan pesan penolakan muncul
  await expect(page.locator('body'))
    .toContainText('Anda tidak memiliki akses ke halaman ini.');
});



// TC-E2E-006: Pengguna tanpa login tidak dapat membuka halaman terproteksi
test('TC-E2E-006 | Pengguna tanpa login diarahkan ke halaman login', async ({ page }) => {
  await page.goto('/admin/dashboard');

  // Pastikan pengguna diarahkan ke halaman login
  await expect(page).toHaveURL(/login/);

  // Pastikan form login ditampilkan
  await expect(page.locator('#identifier')).toBeVisible();
  await expect(page.locator('#password')).toBeVisible();
});


test('TC-E2E-007 | Kasir hanya melihat transaksi dari cabangnya sendiri', async ({ page }) => {
  test.setTimeout(60000);

  // Login sebagai Kasir Cabang 2
  await page.goto('/login');

  await page.locator('#identifier').fill(process.env.E2E_KASIR_CABANG2_EMAIL!);
  await page.locator('#password').fill(process.env.E2E_KASIR_CABANG2_PASSWORD!);
  await page.locator('.login-submit').click();

  // Pastikan berhasil login
  await expect(page).toHaveURL(/kasir\/pos$/);

  // Buka halaman riwayat transaksi
  await page.goto('/kasir/history');

  await expect(page).toHaveURL(/kasir\/history$/);

  // Pastikan tidak ada transaksi milik cabang lain
  await expect(page.locator('#statCount')).toHaveText('0');
  await expect(page.locator('#trxMeta')).toHaveText('0 transaksi');
  await expect(page.locator('#trxBody')).toContainText('Transaksi tidak ditemukan');
});
