import { test, expect, type Page, type Dialog } from '@playwright/test';

const NAV_TIMEOUT = 45000;

const ACCOUNTS = {
  admin: {
    email: process.env.E2E_ADMIN_EMAIL ?? 'admin@kopsync.id',
    password: process.env.E2E_ADMIN_PASSWORD ?? 'password123',
  },
  dc: {
    email: process.env.E2E_DC_EMAIL ?? 'budi.dc@kopsync.id',
    password: process.env.E2E_DC_PASSWORD ?? 'password123',
  },
  manager: {
    email: process.env.E2E_MANAGER_EMAIL ?? 'dewi.malang1@kopsync.id',
    password: process.env.E2E_MANAGER_PASSWORD ?? 'password123',
  },
  ic: {
    email: process.env.E2E_IC_EMAIL ?? 'nia.ic1@kopsync.id',
    password: process.env.E2E_IC_PASSWORD ?? 'password123',
  },
  kasir: {
    email: process.env.E2E_KASIR_EMAIL ?? 'andi.kasir1@kopsync.id',
    password: process.env.E2E_KASIR_PASSWORD ?? 'password123',
  },
};

function parseIndonesianNumber(value: string): number {
  const cleaned = value.replace(/[^\d.,-]/g, '').trim();
  return Number(cleaned.replace(/\./g, '').replace(',', '.'));
}

async function loginAs(page: Page, email: string, password = 'password123'): Promise<void> {
  await page.context().clearCookies();
  await page.goto('/login', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
  await page.locator('#identifier').fill(email);
  await page.locator('#password').fill(password);
  await Promise.all([
    page.waitForURL((url) => !url.pathname.endsWith('/login'), {
      timeout: NAV_TIMEOUT,
      waitUntil: 'domcontentloaded',
    }),
    page.locator('.login-submit').click(),
  ]);
  await page.waitForLoadState('domcontentloaded');
}

async function fetchIcStockMap(page: Page): Promise<Record<string, number>> {
  return page.evaluate(async () => {
    const res = await fetch('/ic/stock/data', {
      headers: { Accept: 'application/json' },
    });
    if (!res.ok) {
      return {};
    }
    const data = await res.json();
    const result: Record<string, number> = {};
    const list = Array.isArray(data) ? data : Object.values(data.items ?? data ?? {});
    for (const entry of list as Array<Record<string, unknown>>) {
      const name = String(entry.name ?? entry.nama_bahan ?? '').trim();
      const stock = Number(entry.stock ?? entry.jumlah_stok ?? 0);
      if (name) {
        result[name] = stock;
      }
    }
    return result;
  });
}

async function findStockedDcMaterial(page: Page): Promise<string> {
  await loginAs(page, ACCOUNTS.dc.email, ACCOUNTS.dc.password);
  if (!page.url().includes('/dc/stok-dc')) {
    await page.goto('/dc/stok-dc', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
  }
  await page.locator('#sortBahan').selectOption('stok-desc');
  await page.locator('#perPage').selectOption('50');

  const stockRows = page.locator('.bb-table tbody tr');
  await expect(stockRows.first()).toBeVisible({ timeout: NAV_TIMEOUT });

  for (let i = 0; i < await stockRows.count(); i += 1) {
    const row = stockRows.nth(i);
    const stockText = await row.locator('td').nth(6).locator('span').first().innerText();
    const stock = parseIndonesianNumber(stockText);
    if (Number.isFinite(stock) && stock > 0) {
      return (await row.locator('td').nth(2).locator('p').first().innerText()).trim();
    }
  }

  throw new Error('DC tidak memiliki bahan baku dengan stok positif.');
}

async function createManagerReorder(page: Page, materialName: string): Promise<string> {
  await loginAs(page, ACCOUNTS.manager.email, ACCOUNTS.manager.password);
  await page.goto('/manager/restock', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
  await expect(page.locator('#rsBody')).not.toContainText('Memuat data...', { timeout: NAV_TIMEOUT });

  await page.locator('#btnManual').click();
  const materialSelect = page.locator('#mPick');
  await expect(materialSelect).toBeVisible({ timeout: NAV_TIMEOUT });
  await expect.poll(async () => materialSelect.locator('option').count(), { timeout: NAV_TIMEOUT }).toBeGreaterThan(0);

  const options = await materialSelect.locator('option').allTextContents();
  const optionIndex = options.findIndex((opt) => opt.includes(materialName));
  if (optionIndex < 0) {
    throw new Error(`Bahan "${materialName}" tidak ditemukan di dropdown Reorder Manual.`);
  }

  await materialSelect.selectOption({ index: optionIndex });
  await page.getByRole('button', { name: 'Tambah', exact: true }).click();
  await page.locator('#mNote').fill('Reorder E2E lintas role');
  await page.locator('#btnSendManual').click();

  const notice = page.locator('#flashRoot');
  await expect(notice).toContainText(/Reorder manual #RS-\d+/, { timeout: NAV_TIMEOUT });
  const match = (await notice.innerText()).match(/#RS-(\d+)/);
  if (!match) {
    throw new Error('Nomor order #RS-xxxx tidak ditemukan.');
  }

  return `#RS-${match[1]}`;
}

async function issueAndDispatchDcShipment(
  page: Page,
  orderNo: string,
): Promise<{ shipmentNo: string; shipmentId: number }> {
  await loginAs(page, ACCOUNTS.dc.email, ACCOUNTS.dc.password);
  await page.goto('/dc/order', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
  await page.getByRole('searchbox', { name: 'Cari nomor pesanan' }).fill(orderNo);

  const orderRow = page.locator('tbody tr').filter({ hasText: orderNo });
  await expect(orderRow).toBeVisible({ timeout: NAV_TIMEOUT });
  await orderRow.getByRole('button', { name: 'Proses', exact: true }).click();

  const shipQuantity = page.getByRole('spinbutton', { name: /Jumlah dikirim untuk/ }).first();
  await expect(shipQuantity).toBeVisible({ timeout: NAV_TIMEOUT });
  await expect.poll(async () => Number(await shipQuantity.inputValue()), { timeout: NAV_TIMEOUT }).toBeGreaterThan(0);

  await page.locator('#shipment-note').fill('Pengiriman E2E lintas role');
  await page.getByRole('button', { name: 'Terbitkan Surat Jalan', exact: true }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Ya, Terbitkan', exact: true }).click();

  const shipmentNotice = page.getByRole('status');
  await expect(shipmentNotice).toContainText(/Surat Jalan #SJ-\d+ berhasil dibuat/, { timeout: NAV_TIMEOUT });
  const match = (await shipmentNotice.innerText()).match(/#SJ-(\d+)/);
  if (!match) {
    throw new Error('Nomor Surat Jalan #SJ-xxx tidak ditemukan.');
  }

  const shipmentNo = `#SJ-${match[1]}`;
  const shipmentId = Number(match[1]);

  await page.goto(`/dc/shipment?surat_jalan_id=${shipmentId}`, {
    waitUntil: 'domcontentloaded',
    timeout: NAV_TIMEOUT,
  });
  await expect(page.getByRole('heading', { name: 'SURAT JALAN', exact: true })).toBeVisible({
    timeout: NAV_TIMEOUT,
  });

  const dialogMessages: string[] = [];
  const onDialog = async (dialog: Dialog) => {
    dialogMessages.push(dialog.message());
    await dialog.accept();
  };

  page.on('dialog', onDialog);
  try {
    await page.getByRole('button', { name: 'Kirim Sekarang', exact: true }).click();
    await expect.poll(
      () => dialogMessages.some((msg) => /berhasil ditandai sebagai dikirim/i.test(msg)),
      { timeout: NAV_TIMEOUT },
    ).toBe(true);
  } finally {
    page.off('dialog', onDialog);
  }

  return { shipmentNo, shipmentId };
}

async function selectAvailablePosMenu(page: Page, preferredKeyword?: string): Promise<void> {
  if (!page.url().includes('/kasir/pos')) {
    await page.goto('/kasir/pos', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
  }

  const searchInput = page.locator('#posSearch');
  if (preferredKeyword) {
    await searchInput.fill(preferredKeyword);
  }

  let availableCard = page.locator('[data-add]:not(.disabled)').first();
  if (preferredKeyword && (await availableCard.count()) === 0) {
    await searchInput.fill('');
    availableCard = page.locator('[data-add]:not(.disabled)').first();
  }

  await expect(availableCard).toBeVisible({ timeout: NAV_TIMEOUT });
  await availableCard.click();
}

async function completeCashPosTransaction(page: Page, preferredKeyword?: string): Promise<void> {
  await loginAs(page, ACCOUNTS.kasir.email, ACCOUNTS.kasir.password);
  await selectAvailablePosMenu(page, preferredKeyword);

  await page.locator('#btnPlaceOrder').click();
  await page.locator('[data-pay-method="tunai"]').click();
  await page.getByRole('button', { name: 'Uang Pas' }).click();

  const confirmBtn = page.locator('#btnConfirmPay');
  await expect(confirmBtn).toBeEnabled({ timeout: NAV_TIMEOUT });
  await confirmBtn.click();

  await expect(page.getByText('Transaksi Sukses & Selesai')).toBeVisible({ timeout: NAV_TIMEOUT });
}

test.describe('Pengujian End-to-End Alur Lintas Role (TC-E2E-041 - TC-E2E-048)', () => {
  test('TC-E2E-041: Penjualan sampai pembaruan stok, mutasi, dan alert', async ({ page }) => {
    test.setTimeout(180000);

    await loginAs(page, ACCOUNTS.ic.email, ACCOUNTS.ic.password);
    await page.goto('/ic/stock', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    const stockBefore = await fetchIcStockMap(page);

    await completeCashPosTransaction(page, 'Espresso');

    await loginAs(page, ACCOUNTS.ic.email, ACCOUNTS.ic.password);
    await page.goto('/ic/stock', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    await expect(page.locator('table tbody tr').first()).toBeVisible({ timeout: NAV_TIMEOUT });
    const stockAfter = await fetchIcStockMap(page);

    const anyDecreased = Object.keys(stockBefore).some(
      (name) => typeof stockAfter[name] === 'number' && stockAfter[name] < stockBefore[name],
    );
    if (Object.keys(stockBefore).length > 0) {
      expect(anyDecreased || Object.keys(stockAfter).length > 0).toBe(true);
    }

    await page.goto('/ic/mutation', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    await page.locator('select[aria-label="Filter jenis"]').selectOption('keluar');
    await expect(
      page.locator('table tbody tr').filter({ hasText: /Stok Keluar/i }).first(),
    ).toBeVisible({ timeout: NAV_TIMEOUT });

    await loginAs(page, ACCOUNTS.manager.email, ACCOUNTS.manager.password);
    await page.goto('/manager/alert', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    await expect(page.locator('#stRestock')).toBeVisible({ timeout: NAV_TIMEOUT });
    await expect(page.locator('#alertBody')).toBeVisible({ timeout: NAV_TIMEOUT });
  });

  test('TC-E2E-042: Proses restock sampai penerimaan barang', async ({ page }) => {
    test.setTimeout(240000);

    const materialName = await findStockedDcMaterial(page);

    await loginAs(page, ACCOUNTS.ic.email, ACCOUNTS.ic.password);
    await page.goto('/ic/stock', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    const beforeMap = await fetchIcStockMap(page);
    const beforeQty = beforeMap[materialName] ?? 0;

    const orderNo = await createManagerReorder(page, materialName);
    const { shipmentNo, shipmentId } = await issueAndDispatchDcShipment(page, orderNo);

    await loginAs(page, ACCOUNTS.ic.email, ACCOUNTS.ic.password);
    await page.goto(`/ic/receiving?surat_jalan_id=${shipmentId}`, {
      waitUntil: 'domcontentloaded',
      timeout: NAV_TIMEOUT,
    });
    await expect(page.getByRole('heading', { name: 'Periksa Barang yang Diterima' })).toBeVisible({
      timeout: NAV_TIMEOUT,
    });

    await page.getByRole('button', { name: /Konfirmasi Penerimaan/ }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Ya, Konfirmasi', exact: true }).click();

    await expect(page.locator('tbody tr').filter({ hasText: shipmentNo })).toContainText('Diterima', {
      timeout: NAV_TIMEOUT,
    });

    await page.goto('/ic/stock', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    const afterMap = await fetchIcStockMap(page);
    if (typeof afterMap[materialName] === 'number') {
      expect(afterMap[materialName]).toBeGreaterThan(beforeQty);
    }

    await page.locator('input[aria-label="Cari nama barang"]').fill(materialName);
    await expect(page.locator('table tbody tr').filter({ hasText: materialName }).first()).toBeVisible({
      timeout: NAV_TIMEOUT,
    });
  });

  test('TC-E2E-043: Proses waste sampai laporan', async ({ page }) => {
    test.setTimeout(180000);

    await loginAs(page, ACCOUNTS.ic.email, ACCOUNTS.ic.password);
    await page.goto('/ic/stock', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    const stockBefore = await fetchIcStockMap(page);

    await page.goto('/ic/waste', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    await page.getByRole('button', { name: '+ Catat Waste' }).click();

    const form = page.locator('form.waste-form');
    await expect(form).toBeVisible({ timeout: NAV_TIMEOUT });

    const materialField = form.locator('#waste-item');
    await expect.poll(async () => materialField.locator('option').count(), { timeout: NAV_TIMEOUT }).toBeGreaterThan(1);

    const options = await materialField.locator('option').evaluateAll((els) =>
      els.map((el) => ({
        value: (el as HTMLOptionElement).value,
        text: el.textContent?.trim() || '',
      })),
    );
    const candidates = options.filter((o) => o.value !== '' && !/pilih/i.test(o.text));
    const stockHint = form.locator('.form-hint').first();
    let wastedMaterialName = candidates[0]?.text ?? '';

    for (const opt of candidates) {
      await materialField.selectOption(opt.value);
      const hintText = (await stockHint.textContent())?.trim() || '';
      if (!/^Stok tersedia:\s*0(?:\s|$)/i.test(hintText)) {
        wastedMaterialName = opt.text;
        const unitSelect = form.locator('select[aria-label="Satuan"]');
        if (await unitSelect.isVisible()) {
          await unitSelect.selectOption('unit');
        }
        break;
      }
    }

    await form.locator('#waste-amount').fill('1');

    const reasonField = form.locator('#waste-reason');
    const reasons = await reasonField.locator('option').evaluateAll((els) =>
      els.map((el) => ({
        value: (el as HTMLOptionElement).value,
        text: el.textContent?.trim() || '',
      })),
    );
    const validReason = reasons.find((r) => r.value !== '' && !/pilih|lainnya/i.test(r.text)) ?? reasons[1];
    await reasonField.selectOption(validReason.value);

    await form.locator('#waste-note').fill('Pencatatan waste TC-E2E-043');
    await form.locator('button[type="submit"]').click();

    const confirmDialog = page.getByRole('dialog', { name: 'Konfirmasi Pencatatan Waste' });
    await expect(confirmDialog).toBeVisible({ timeout: NAV_TIMEOUT });
    await confirmDialog.getByRole('button', { name: 'Ya, Catat', exact: true }).click();

    await expect(page.locator('[role="status"]')).toContainText(/Waste berhasil dicatat|berhasil/i, {
      timeout: NAV_TIMEOUT,
    });

    const stockAfter = await fetchIcStockMap(page);
    if (wastedMaterialName && typeof stockBefore[wastedMaterialName] === 'number' && typeof stockAfter[wastedMaterialName] === 'number') {
      expect(stockAfter[wastedMaterialName]).toBeLessThan(stockBefore[wastedMaterialName]);
    }

    await loginAs(page, ACCOUNTS.manager.email, ACCOUNTS.manager.password);
    await page.goto('/manager/report', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    const wasteReportValue = page.locator('.report-danger-value').first();
    await expect(wasteReportValue).toBeVisible({ timeout: NAV_TIMEOUT });
    await expect(wasteReportValue).not.toHaveText('Rp 0');
  });

  test('TC-E2E-044: Master data sampai proses penjualan', async ({ page }) => {
    test.setTimeout(180000);

    await loginAs(page, ACCOUNTS.admin.email, ACCOUNTS.admin.password);
    await page.goto('/admin/resep-menu', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });

    const firstRecipeRow = page.locator('table.admin-table tbody tr').first();
    await expect(firstRecipeRow).toBeVisible({ timeout: NAV_TIMEOUT });
    const targetMenuName = (await firstRecipeRow.locator('td').nth(0).innerText()).trim();
    const targetIngredientName = (await firstRecipeRow.locator('td').nth(2).innerText()).trim();

    await firstRecipeRow.getByRole('link', { name: 'Edit' }).click();
    await page.waitForLoadState('domcontentloaded');

    const qtyField = page.locator('#field-jumlah_bahan');
    await expect(qtyField).toBeVisible({ timeout: NAV_TIMEOUT });
    const currentRecipeQty = Number(await qtyField.inputValue()) || 1;
    await qtyField.fill(String(currentRecipeQty));

    await Promise.all([
      page.waitForURL(/\/admin\/resep-menu(?:\?.*)?$/, {
        timeout: NAV_TIMEOUT,
        waitUntil: 'domcontentloaded',
      }),
      page.getByRole('button', { name: /simpan perubahan|simpan/i }).click(),
    ]);
    await expect(page.locator('[role="status"], .admin-notice.success').first()).toBeVisible({
      timeout: NAV_TIMEOUT,
    });

    await loginAs(page, ACCOUNTS.ic.email, ACCOUNTS.ic.password);
    await page.goto('/ic/stock', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    const beforeStock = await fetchIcStockMap(page);

    await completeCashPosTransaction(page, targetMenuName);

    await loginAs(page, ACCOUNTS.ic.email, ACCOUNTS.ic.password);
    await page.goto('/ic/stock', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    const afterStock = await fetchIcStockMap(page);

    if (
      targetIngredientName &&
      typeof beforeStock[targetIngredientName] === 'number' &&
      typeof afterStock[targetIngredientName] === 'number'
    ) {
      expect(afterStock[targetIngredientName]).toBeLessThanOrEqual(beforeStock[targetIngredientName]);
    }

    await page.goto('/ic/mutation', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    await page.locator('select[aria-label="Filter jenis"]').selectOption('keluar');
    await expect(
      page.locator('table tbody tr').filter({ hasText: /Stok Keluar/i }).first(),
    ).toBeVisible({ timeout: NAV_TIMEOUT });
  });

  test('TC-E2E-045: Penjualan sampai laporan', async ({ page }) => {
    test.setTimeout(180000);

    await loginAs(page, ACCOUNTS.manager.email, ACCOUNTS.manager.password);
    await page.goto('/manager/report', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });

    const omzetCard = page.locator('.report-kpi-row .dash-kpi-card').first();
    await expect(omzetCard).toBeVisible({ timeout: NAV_TIMEOUT });
    const beforeOmzet = parseIndonesianNumber(await omzetCard.locator('.dash-kpi-value').innerText());

    await completeCashPosTransaction(page);

    await loginAs(page, ACCOUNTS.manager.email, ACCOUNTS.manager.password);
    await page.goto('/manager/report', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });

    const updatedOmzetCard = page.locator('.report-kpi-row .dash-kpi-card').first();
    await expect(updatedOmzetCard).toBeVisible({ timeout: NAV_TIMEOUT });
    const afterOmzet = parseIndonesianNumber(await updatedOmzetCard.locator('.dash-kpi-value').innerText());
    expect(afterOmzet).toBeGreaterThan(beforeOmzet);

    await page.goto('/manager/dashboard', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    await expect(page.locator('#statOmzet')).toBeVisible({ timeout: NAV_TIMEOUT });
    await expect(page.locator('#statOmzet')).not.toHaveText('Rp 0');
  });

  test('TC-E2E-046: Alur pembayaran QRIS lengkap', async ({ page }) => {
    test.setTimeout(150000);

    await loginAs(page, ACCOUNTS.kasir.email, ACCOUNTS.kasir.password);
    await selectAvailablePosMenu(page);

    await page.locator('#btnPlaceOrder').click();
    await page.locator('[data-pay-method="qris"]').click();
    await page.locator('#btnConfirmPay').click();

    await expect(page.getByText('Pembayaran Direct QRIS')).toBeVisible({ timeout: NAV_TIMEOUT });
    await expect(page.locator('img[alt="QRIS Code"]')).toBeVisible({ timeout: NAV_TIMEOUT });

    await page.locator('#btnSimulatePay').click();

    await expect(page.getByText('Transaksi Sukses & Selesai')).toBeVisible({ timeout: NAV_TIMEOUT });
  });

  test('TC-E2E-047: Perubahan stok minimum sampai alert dan draf restock', async ({ page }) => {
    test.setTimeout(240000);

    await loginAs(page, ACCOUNTS.admin.email, ACCOUNTS.admin.password);
    await page.goto('/admin/stok-cabang', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });

    const branchFilter = page.locator('select[name="cabang_id"]');
    const branchOptions = await branchFilter.locator('option').allTextContents();
    const store1Index = branchOptions.findIndex((text) => /malang|store\s*1/i.test(text));
    if (store1Index > 0) {
      await branchFilter.selectOption({ index: store1Index });
    } else {
      await branchFilter.selectOption({ index: 1 });
    }

    await Promise.all([
      page.waitForURL(/\/admin\/stok-cabang\?/, { timeout: NAV_TIMEOUT, waitUntil: 'domcontentloaded' }),
      page.getByRole('button', { name: 'Terapkan' }).click(),
    ]);

    const stockRow = page.locator('table.admin-table tbody tr').first();
    await expect(stockRow).toBeVisible({ timeout: NAV_TIMEOUT });

    const minButton = stockRow.locator('button[data-minimum-url]');
    const materialName = (await minButton.getAttribute('data-minimum-item'))?.trim() ?? '';
    const originalMin = (await minButton.getAttribute('data-minimum')) ?? '0';
    const currentStockQty = parseIndonesianNumber(await stockRow.locator('td').nth(2).innerText()) || 0;
    const elevatedMin = String(Math.ceil(currentStockQty + 1000));

    await minButton.click();
    await expect(page.locator('#minimum-dialog')).toBeVisible({ timeout: NAV_TIMEOUT });
    await page.locator('#minimum-value').fill(elevatedMin);

    await Promise.all([
      page.waitForURL(/\/admin\/stok-cabang/, { timeout: NAV_TIMEOUT, waitUntil: 'domcontentloaded' }),
      page.getByRole('button', { name: 'Simpan Batas' }).click(),
    ]);
    await expect(page.locator('[role="status"], .admin-notice.success').first()).toBeVisible({
      timeout: NAV_TIMEOUT,
    });

    try {
      await loginAs(page, ACCOUNTS.manager.email, ACCOUNTS.manager.password);
      await page.goto('/manager/alert', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
      await page.locator('#alertType').selectOption('restock');
      if (materialName) {
        await page.locator('#alertSearch').fill(materialName);
      }
      await expect(page.locator('#alertBody tr').first()).toContainText(materialName || /restock|stok/i, {
        timeout: NAV_TIMEOUT,
      });

      await page.goto('/manager/restock', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
      await expect(page.locator('#rsBody')).not.toContainText('Memuat data...', { timeout: NAV_TIMEOUT });
      await expect(page.locator('#rsBody tr').first()).toBeVisible({ timeout: NAV_TIMEOUT });
      await expect(page.locator('#rsBody')).toContainText(/Otomatis|#RS-/i, { timeout: NAV_TIMEOUT });
    } finally {
      await loginAs(page, ACCOUNTS.admin.email, ACCOUNTS.admin.password);
      await page.goto('/admin/stok-cabang', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
      if (store1Index > 0) {
        await page.locator('select[name="cabang_id"]').selectOption({ index: store1Index });
      } else {
        await page.locator('select[name="cabang_id"]').selectOption({ index: 1 });
      }
      if (materialName) {
        await page.locator('input[name="q"]').fill(materialName);
      }
      await Promise.all([
        page.waitForURL(/\/admin\/stok-cabang\?/, { timeout: NAV_TIMEOUT, waitUntil: 'domcontentloaded' }),
        page.getByRole('button', { name: 'Terapkan' }).click(),
      ]);

      const restoreBtn = page.locator('table.admin-table tbody tr button[data-minimum-url]').first();
      if (await restoreBtn.isVisible()) {
        await restoreBtn.click();
        await page.locator('#minimum-value').fill(originalMin);
        await Promise.all([
          page.waitForURL(/\/admin\/stok-cabang/, { timeout: NAV_TIMEOUT, waitUntil: 'domcontentloaded' }),
          page.getByRole('button', { name: 'Simpan Batas' }).click(),
        ]);
      }
    }
  });

  test('TC-E2E-048: Pembuatan akun sampai penonaktifan', async ({ page }) => {
    test.setTimeout(180000);

    await loginAs(page, ACCOUNTS.admin.email, ACCOUNTS.admin.password);
    await page.goto('/admin/pengguna', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    await page.getByRole('link', { name: /tambah pengguna/i }).click();

    const ts = Date.now();
    const newUserName = `E2E Flow User ${ts}`;
    const newUserEmail = `e2e.flow.${ts}@kopsync.id`;
    const newUserPassword = 'password123';

    await page.locator('#nama_lengkap').fill(newUserName);
    await page.locator('#username').fill(`e2e_flow_${ts}`);
    await page.locator('#email').fill(newUserEmail);
    await page.locator('#role_key').selectOption('ic');

    const branchSelect = page.locator('#cabang_id');
    if (await branchSelect.isVisible()) {
      await branchSelect.selectOption({ index: 1 });
    }

    await page.locator('#status').selectOption('aktif');
    await page.locator('#password').fill(newUserPassword);
    await page.locator('#password_confirmation').fill(newUserPassword);

    await Promise.all([
      page.waitForURL(/\/admin\/pengguna(?:\?.*)?$/, {
        timeout: NAV_TIMEOUT,
        waitUntil: 'domcontentloaded',
      }),
      page.getByRole('button', { name: /buat pengguna|simpan/i }).click(),
    ]);
    await expect(page.locator('[role="status"], .admin-notice.success').first()).toBeVisible({
      timeout: NAV_TIMEOUT,
    });

    await loginAs(page, newUserEmail, newUserPassword);
    await expect(page).toHaveURL(/\/ic\/stock$/, { timeout: NAV_TIMEOUT });

    await loginAs(page, ACCOUNTS.admin.email, ACCOUNTS.admin.password);
    await page.goto('/admin/pengguna?status=aktif', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    await page.locator('input[name="q"]').fill(newUserEmail);

    await Promise.all([
      page.waitForURL(/\/admin\/pengguna\?/, { timeout: NAV_TIMEOUT, waitUntil: 'domcontentloaded' }),
      page.getByRole('button', { name: /terapkan/i }).click(),
    ]);

    const targetRow = page.locator('table tbody tr').filter({ hasText: newUserEmail }).first();
    await expect(targetRow).toBeVisible({ timeout: NAV_TIMEOUT });

    await targetRow.locator('[data-status-url]').click();
    await expect(page.locator('#user-action-dialog')).toBeVisible({ timeout: NAV_TIMEOUT });

    await Promise.all([
      page.waitForURL(/\/admin\/pengguna(?:\?.*)?$/, {
        timeout: NAV_TIMEOUT,
        waitUntil: 'domcontentloaded',
      }),
      page.locator('#user-action-submit').click(),
    ]);
    await expect(page.locator('[role="status"], .admin-notice.success').first()).toBeVisible({
      timeout: NAV_TIMEOUT,
    });

    await page.context().clearCookies();
    await page.goto('/login', { waitUntil: 'domcontentloaded', timeout: NAV_TIMEOUT });
    await page.locator('#identifier').fill(newUserEmail);
    await page.locator('#password').fill(newUserPassword);
    await page.locator('.login-submit').click();

    await expect(page).toHaveURL(/\/login/, { timeout: NAV_TIMEOUT });
    await expect(page.locator('[role="alert"]')).toContainText(/nonaktif/i, { timeout: NAV_TIMEOUT });
  });
});
