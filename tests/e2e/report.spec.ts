import { test, expect } from '@playwright/test';

const MANAGER_EMAIL = process.env.E2E_MANAGER_EMAIL ?? 'dewi.malang1@kopsync.id';
const MANAGER_PASSWORD = process.env.E2E_MANAGER_PASSWORD ?? 'password123';

test.describe('Modul Laporan & Dashboard (TC-E2E-037 - TC-E2E-040)', () => {
  test.beforeEach(async ({ page }) => {
    test.setTimeout(60000);

    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.locator('#identifier').fill(MANAGER_EMAIL);
    await page.locator('#password').fill(MANAGER_PASSWORD);
    await page.locator('.login-submit').click();

    await expect(page).toHaveURL(/\/manager\/dashboard$/, { timeout: 25000 });
    await page.waitForLoadState('domcontentloaded');
  });

  test('TC-E2E-037: Filter Laporan Penjualan Berdasarkan Rentang Tanggal', async ({ page }) => {
    await page.goto('/manager/report', { waitUntil: 'domcontentloaded' });

    const startDateInput = page
      .locator('#report-from, input[name="from"], input[name="start_date"], input[type="date"]')
      .first();
    const endDateInput = page
      .locator('#report-to, input[name="to"], input[name="end_date"], input[type="date"]')
      .last();

    await expect(startDateInput).toBeVisible({ timeout: 15000 });
    await startDateInput.fill('2026-11-01');

    await expect(endDateInput).toBeVisible();
    await endDateInput.evaluate((el) => el.removeAttribute('min'));
    await endDateInput.fill('2026-11-30');

    const filterBtn = page
      .locator('.report-apply-btn, button#btn-filter, form.report-filter-form button[type="submit"]')
      .first();

    await Promise.all([
      page.waitForURL(/\/manager\/report(?:\?.*)?$/, { timeout: 20000, waitUntil: 'domcontentloaded' }),
      filterBtn.click(),
    ]);

    await expect(
      page.locator('table.report-table tbody tr, table.dash-table tbody tr, .report-kpi-row').first()
    ).toBeVisible({ timeout: 15000 });
  });

  test('TC-E2E-038: Ekspor Laporan ke File CSV', async ({ page }) => {
    await page.goto('/manager/report', { waitUntil: 'domcontentloaded' });

    const exportCsvTrigger = page
      .locator(
        'a.report-export-btn, #btnCsv, button#btn-export-csv, a:has-text("Unduh CSV"), button:has-text("Unduh CSV")'
      )
      .first();
    await expect(exportCsvTrigger).toBeVisible({ timeout: 15000 });

    const [download] = await Promise.all([
      page.waitForEvent('download', { timeout: 20000 }),
      exportCsvTrigger.click(),
    ]);

    expect(download.suggestedFilename()).toMatch(/\.csv$/i);
  });

  test('TC-E2E-039: Validasi Ringkasan Total Penjualan pada Widget Dashboard', async ({ page }) => {
    await page.goto('/manager/dashboard', { waitUntil: 'domcontentloaded' });

    const widgetTotal = page
      .locator('#statOmzet, .dash-kpi-card .dash-kpi-value, .widget-total-sales')
      .first();
    await expect(widgetTotal).toBeVisible({ timeout: 15000 });
    await expect(widgetTotal).not.toHaveText('');
  });

  test('TC-E2E-040: Ekspor Laporan Lanjutan / Validasi Grafik & Ringkasan Laporan', async ({ page }) => {
    await page.goto('/manager/report', { waitUntil: 'domcontentloaded' });

    const reportSummary = page
      .locator('.report-kpi-row, .dash-kpi-card, table.report-table, table')
      .first();
    await expect(reportSummary).toBeVisible({ timeout: 15000 });

    await page.goto('/manager/dashboard', { waitUntil: 'domcontentloaded' });
    const chartOrSummary = page
      .locator('#omzetChart, canvas, .dash-kpi-row, .dash-card')
      .first();
    await expect(chartOrSummary).toBeVisible({ timeout: 15000 });
  });
});
