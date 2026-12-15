
import { test, expect } from '@playwright/test';

const accounts = [
  {
    role: 'Admin',
    email: process.env.E2E_ADMIN_EMAIL!,
    password: process.env.E2E_ADMIN_PASSWORD!,
    dashboard: '/admin/dashboard',
  },
  {
    role: 'Manager',
    email: process.env.E2E_MANAGER_EMAIL!,
    password: process.env.E2E_MANAGER_PASSWORD!,
    dashboard: '/manager/dashboard',
  },
  {
    role: 'IC',
    email: process.env.E2E_IC_EMAIL!,
    password: process.env.E2E_IC_PASSWORD!,
    dashboard: '/ic/stock',
  },
  {
    role: 'Kasir',
    email: process.env.E2E_KASIR_EMAIL!,
    password: process.env.E2E_KASIR_PASSWORD!,
    dashboard: '/kasir/pos',
  },
  {
    role: 'DC',
    email: process.env.E2E_DC_EMAIL!,
    password: process.env.E2E_DC_PASSWORD!,
    dashboard: '/dc/stok-dc',
  },
];

for (const account of accounts) {
  test(`TC-E2E-002 | Login berhasil sebagai ${account.role}`, async ({ page }) => {
    test.setTimeout(60000);
    // Memastikan kredensial tersedia
    expect(account.email, `Email ${account.role} belum diisi`).toBeTruthy();
    expect(account.password, `Password ${account.role} belum diisi`).toBeTruthy();

    // Membuka halaman login
    await page.goto('/login');

    // Mengisi form login
    await page.locator('#identifier').fill(account.email);
    await page.locator('#password').fill(account.password);

    // Klik tombol masuk
    await page.locator('.login-submit').click();

    // Memastikan diarahkan ke dashboard sesuai role
    await expect(page).toHaveURL(
      new RegExp(account.dashboard.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '$'),
      { timeout: 15000 }
    );

    // Memastikan pengguna berhasil logout
    await page.locator('form[action*="logout"] button[type="submit"]').click();

    // Memastikan kembali ke halaman login
    await expect(page).toHaveURL(/login/);
  });
}
