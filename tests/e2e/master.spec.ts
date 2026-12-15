import { test, expect } from '@playwright/test';

test.describe('Modul Master Data & User Management (TC-E2E-032 - TC-E2E-036)', () => {
  let createdUserName = '';

  test.beforeEach(async ({ page }) => {
    test.setTimeout(60000);

    const username = process.env.E2E_ADMIN_EMAIL ?? 'admin@kopsync.id';
    const password = process.env.E2E_ADMIN_PASSWORD ?? 'password123';

    expect(username, 'Email Admin belum diisi').toBeTruthy();
    expect(password, 'Password Admin belum diisi').toBeTruthy();

    await page.goto('/login', { waitUntil: 'domcontentloaded' });

    await page.locator('#identifier').fill(username);
    await page.locator('#password').fill(password);

    await page.locator('.login-submit').click();

    await expect(page).toHaveURL(/\/admin\/dashboard$/, {
      timeout: 25000,
    });
  });

  test('TC-E2E-032: Pengelolaan menu, varian, dan resep', async ({ page }) => {
    await page.goto('/admin/menu-produk', { waitUntil: 'domcontentloaded' });

    await expect(page.locator('main, .container, table').first()).toBeVisible({ timeout: 15000 });

    const btnTambahMenu = page
      .locator('a.primary-button, a, button')
      .filter({ hasText: /\+\s*menu|tambah menu|kelola menu|menu produk/i })
      .first();
    await expect(btnTambahMenu).toBeVisible();
  });

  test('TC-E2E-033: Pengelolaan bahan baku, kategori, cabang, dan DC', async ({ page }) => {
    await page.goto('/admin/bahan-baku', { waitUntil: 'domcontentloaded' });

    await expect(page.locator('table, .bb-table, main').first()).toBeVisible({ timeout: 15000 });
  });

  // TC-E2E-034: Validasi Error Duplikasi Email pada Master User
  test('TC-E2E-034: Validasi Error Duplikasi Email pada Master User', async ({ page }) => {
    await page.goto('/admin/pengguna', { waitUntil: 'domcontentloaded' });

    await page.getByRole('link', { name: /tambah pengguna/i }).click();

    await page.locator('#nama_lengkap').fill('Duplicate User');
    await page.locator('#username').fill('duplicate_user_test');
    await page.locator('#email').fill('admin@kopsync.id');
    await page.locator('#role_key').selectOption('admin');
    await page.locator('#status').selectOption('aktif');
    await page.locator('#password').fill('password123');
    await page.locator('#password_confirmation').fill('password123');

    await page.getByRole('button', { name: 'Buat Pengguna' }).click();

    await expect(page.getByRole('alert')).toContainText(/email/i);
  });

  test('TC-E2E-035: Pembuatan akun pengguna', async ({ page }) => {
    await page.goto('/admin/pengguna', { waitUntil: 'domcontentloaded' });

    await page.getByRole('link', { name: /tambah pengguna/i }).click();

    const timestamp = Date.now();
    createdUserName = `New User ${timestamp}`;

    await page.locator('#nama_lengkap').fill(createdUserName);
    await page.locator('#username').fill(`user_${timestamp}`);
    await page.locator('#email').fill(`user_${timestamp}@kopsync.id`);
    await page.locator('#role_key').selectOption('ic');

    const branchSelect = page.locator('#cabang_id');
    if (await branchSelect.isVisible()) {
      await branchSelect.selectOption({ index: 1 });
    }

    await page.locator('#status').selectOption('aktif');
    await page.locator('#password').fill('password123');
    await page.locator('#password_confirmation').fill('password123');

    await Promise.all([
      page.waitForURL(/\/admin\/pengguna(?:\?.*)?$/, { timeout: 20000, waitUntil: 'domcontentloaded' }),
      page.getByRole('button', { name: /buat pengguna|simpan/i }).click(),
    ]);

    await expect(
      page.locator('[role="status"], .flash-message, #flashRoot, .alert-success, .admin-notice.success').first()
    ).toBeVisible({ timeout: 15000 });
  });

  // TC-E2E-036: Deaktivasi Status Akun Pengguna
  test('TC-E2E-036: Deaktivasi Status Akun Pengguna', async ({ page }) => {
    const adminEmail = process.env.E2E_ADMIN_EMAIL ?? 'admin@kopsync.id';

    await page.goto('/admin/pengguna?status=aktif', { waitUntil: 'domcontentloaded' });

    if (createdUserName) {
      await page.locator('input[name="q"]').fill(createdUserName);
      await page.getByRole('button', { name: /terapkan/i }).click();
      await page.waitForLoadState('domcontentloaded');
    }

    let candidateRows = page
      .locator('table tbody tr')
      .filter({ has: page.locator('[data-status-url]') })
      .filter({ hasNotText: adminEmail });

    if ((await candidateRows.count()) === 0) {
      await page.goto('/admin/pengguna?status=aktif', { waitUntil: 'domcontentloaded' });
      candidateRows = page
        .locator('table tbody tr')
        .filter({ has: page.locator('[data-status-url]') })
        .filter({ hasNotText: adminEmail });
    }

    if ((await candidateRows.count()) === 0) {
      const fallbackTs = Date.now();
      const fallbackName = `Deactivate User ${fallbackTs}`;
      await page.getByRole('link', { name: /tambah pengguna/i }).click();
      await page.locator('#nama_lengkap').fill(fallbackName);
      await page.locator('#username').fill(`deact_${fallbackTs}`);
      await page.locator('#email').fill(`deact_${fallbackTs}@kopsync.id`);
      await page.locator('#role_key').selectOption('admin');
      await page.locator('#status').selectOption('aktif');
      await page.locator('#password').fill('password123');
      await page.locator('#password_confirmation').fill('password123');
      await Promise.all([
        page.waitForURL(/\/admin\/pengguna(?:\?.*)?$/, { timeout: 20000, waitUntil: 'domcontentloaded' }),
        page.getByRole('button', { name: /buat pengguna|simpan/i }).click(),
      ]);

      await page.locator('input[name="q"]').fill(fallbackName);
      await page.getByRole('button', { name: /terapkan/i }).click();
      await page.waitForLoadState('domcontentloaded');

      candidateRows = page
        .locator('table tbody tr')
        .filter({ hasText: fallbackName });
    }

    const targetRow = candidateRows.first();
    await expect(targetRow).toBeVisible({ timeout: 15000 });

    const deactivateBtn = targetRow
      .locator('button, a, [data-status-url]')
      .filter({ hasText: /nonaktif|status/i })
      .first();
    await expect(deactivateBtn).toBeVisible();
    await deactivateBtn.click();

    await expect(page.locator('#user-action-dialog')).toBeVisible();
    await expect(page.locator('#user-action-title')).toHaveText('Nonaktifkan pengguna?');

    await Promise.all([
      page.waitForURL(/\/admin\/pengguna(?:\?.*)?$/, { timeout: 20000, waitUntil: 'domcontentloaded' }),
      page.locator('#user-action-submit').click(),
    ]);

    await expect(
      page.locator('[role="status"], .flash-message, #flashRoot, .alert-success, .admin-notice.success').first()
    ).toBeVisible({ timeout: 15000 });
  });
});
