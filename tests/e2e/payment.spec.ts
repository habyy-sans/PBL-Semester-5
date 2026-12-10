import { test, expect } from '@playwright/test';

// Helper login sekuensial yang aman dari timeout Laragon/Laravel
async function loginAs(page, email, password = 'password') {
  await page.goto('/login', { waitUntil: 'networkidle' });
  await page.fill('input[name="identifier"]', email);
  await page.fill('input[name="password"]', password);
  await page.click('button[type="submit"]');
  await page.waitForURL((url) => !url.href.includes('/login'), { timeout: 15000 });
}

test.describe('Modul Payment (TC-E2E-015 - TC-E2E-017)', () => {

  test.beforeEach(async ({ page }) => {
    await loginAs(page, 'andi.kasir1@kopsync.id', 'password');
    await page.goto('/pos', { waitUntil: 'domcontentloaded' });
  });

  test('TC-E2E-015: Pembayaran via QRIS & Generasi QR Code', async ({ page }) => {
    // Tambah item ke cart
    await page.click('.product-card:first-child');
    await page.click('#btn-checkout');

    // Pilih metode pembayaran QRIS
    await page.selectOption('select[name="payment_method"]', 'qris');
    await page.click('#btn-generate-qris');

    // Validasi modal & gambar QR Code tampil (menggunakan selector serbaguna)
    const qrisModal = page.locator('#modal-qris, .modal-qris');
    await expect(qrisModal).toBeVisible({ timeout: 10000 });
    await expect(qrisModal.locator('img.qris-code, img[alt*="QR"]')).toBeVisible();
  });

  test('TC-E2E-016: Simulasi Pembayaran QRIS Berhasil (Webhook/Polling)', async ({ page }) => {
    await page.click('.product-card:first-child');
    await page.click('#btn-checkout');
    await page.selectOption('select[name="payment_method"]', 'qris');
    await page.click('#btn-generate-qris');

    // Simulasikan konfirmasi pembayaran sukses dari payment gateway
    await page.click('#btn-simulate-qris-success');

    // Assert status transaksi berubah & muncul nota/struk
    await expect(page.locator('.alert-success, .modal-receipt')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('.transaction-status')).toContainText(/Lunas|Paid/i);
  });

  test('TC-E2E-017: Pembatalan Transaksi QRIS oleh Kasir', async ({ page }) => {
    await page.click('.product-card:first-child');
    await page.click('#btn-checkout');
    await page.selectOption('select[name="payment_method"]', 'qris');
    await page.click('#btn-generate-qris');

    // Batal pembayaran
    await page.click('#btn-cancel-qris');

    // Modal tertutup dan item tetap aman di keranjang
    await expect(page.locator('#modal-qris, .modal-qris')).not.toBeVisible();
    await expect(page.locator('.cart-item')).toHaveCount(1);
  });

});