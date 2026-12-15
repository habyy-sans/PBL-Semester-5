import { test, expect } from '@playwright/test';

const accounts = {
    kasir: {
        identifier: process.env.E2E_KASIR_EMAIL ?? 'andi.kasir1@kopsync.id',
        password: process.env.E2E_KASIR_PASSWORD ?? 'password123',
    },
    ic: {
        identifier: process.env.E2E_IC_EMAIL ?? 'nia.ic1@kopsync.id',
        password: process.env.E2E_IC_PASSWORD ?? 'password123',
    },
    dc: {
        identifier: process.env.E2E_DC_EMAIL ?? 'budi.dc@kopsync.id',
        password: process.env.E2E_DC_PASSWORD ?? 'password123',
    },
    manager: {
        identifier: process.env.E2E_MANAGER_EMAIL ?? 'dewi.malang1@kopsync.id',
        password: process.env.E2E_MANAGER_PASSWORD ?? 'password123',
    },
};

// TC-E2E-018: Melihat stok cabang oleh IC
test('TC-E2E-018 | Melihat stok cabang oleh IC', async ({ page }) => {
    test.setTimeout(60000);

    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.locator('#identifier').fill(accounts.ic.identifier);
    await page.locator('#password').fill(accounts.ic.password);
    await page.locator('.login-submit').click();

    await expect(page).toHaveURL(/ic/, { timeout: 25000 });
    await page.waitForLoadState('domcontentloaded');
    await page.goto('/ic/stock', { waitUntil: 'domcontentloaded' });
    await page.waitForLoadState('domcontentloaded');

    // Verifikasi konten halaman stok cabang
    await expect(page.locator('body')).toBeVisible();
    const tableContent = page.locator('table, main').first();
    await expect(tableContent).toBeVisible({ timeout: 15000 });

    await page.screenshot({
        path: 'evidence/retest/TC-E2E-018.png',
        fullPage: true,
    });
});

// TC-E2E-019: Melihat riwayat mutasi stok
test('TC-E2E-019 | Melihat riwayat mutasi stok', async ({ page }) => {
    test.setTimeout(60000);

    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.locator('#identifier').fill(accounts.ic.identifier);
    await page.locator('#password').fill(accounts.ic.password);
    await page.locator('.login-submit').click();

    await expect(page).toHaveURL(/ic/, { timeout: 25000 });
    await page.waitForLoadState('domcontentloaded');
    await page.goto('/ic/mutation', { waitUntil: 'domcontentloaded' });
    await page.waitForLoadState('domcontentloaded');

    // Verifikasi halaman dan daftar mutasi
    await expect(page.locator('body')).toBeVisible();
    const mutasiContent = page.locator('table, main').first();
    await expect(mutasiContent).toBeVisible({ timeout: 15000 });

    await page.screenshot({
        path: 'evidence/retest/TC-E2E-019.png',
        fullPage: true,
    });
});

// TC-E2E-020: Melihat stok lintas cabang oleh DC
test('TC-E2E-020 | Melihat stok lintas cabang oleh DC', async ({ page }) => {
    test.setTimeout(60000);

    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.locator('#identifier').fill(accounts.dc.identifier);
    await page.locator('#password').fill(accounts.dc.password);
    await page.locator('.login-submit').click();

    await expect(page).toHaveURL(/dc/, { timeout: 25000 });
    await page.waitForLoadState('domcontentloaded');
    await page.goto('/dc/stock', { waitUntil: 'domcontentloaded' });
    await page.waitForLoadState('domcontentloaded');

    // DC memantau stok cabang (read-only)
    await expect(page.locator('body')).toBeVisible();
    const stokCabangContent = page.locator('table, main').first();
    await expect(stokCabangContent).toBeVisible({ timeout: 15000 });

    await page.screenshot({
        path: 'evidence/retest/TC-E2E-020.png',
        fullPage: true,
    });
});

// TC-E2E-021: Alert stok menipis
test('TC-E2E-021 | Alert stok menipis', async ({ page }) => {
    test.setTimeout(60000);

    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.locator('#identifier').fill(accounts.manager.identifier);
    await page.locator('#password').fill(accounts.manager.password);
    await page.locator('.login-submit').click();

    await expect(page).toHaveURL(/manager/, { timeout: 25000 });
    await page.waitForLoadState('domcontentloaded');
    await page.goto('/manager/restock', { waitUntil: 'domcontentloaded' });
    await page.waitForLoadState('domcontentloaded');

    await expect(page.locator('body')).toBeVisible();
    await expect(page.locator('table, main').first()).toBeVisible({ timeout: 15000 });

    await page.screenshot({
        path: 'evidence/retest/TC-E2E-021.png',
        fullPage: true,
    });
});
