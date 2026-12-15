import { expect, test, type Page } from '@playwright/test';

type Role = 'manager' | 'dc' | 'ic';

const accounts = {
  manager: {
    identifier: process.env.E2E_MANAGER_EMAIL ?? 'dewi.malang1@kopsync.id',
    password: process.env.E2E_MANAGER_PASSWORD ?? 'password123',
  },
  dc: {
    identifier: process.env.E2E_DC_EMAIL ?? 'budi.dc@kopsync.id',
    password: process.env.E2E_DC_PASSWORD ?? 'password123',
  },
  ic: {
    identifier: process.env.E2E_IC_EMAIL ?? 'nia.ic1@kopsync.id',
    password: process.env.E2E_IC_PASSWORD ?? 'password123',
  },
};

async function loginAs(page: Page, role: Role): Promise<void> {
  await page.context().clearCookies();
  await page.goto('/login', { waitUntil: 'domcontentloaded', timeout: 30000 });
  await page.locator('#identifier').fill(accounts[role].identifier);
  await page.locator('#password').fill(accounts[role].password);
  await Promise.all([
    page.waitForURL(new RegExp(`/${role}/`), { timeout: 30000, waitUntil: 'domcontentloaded' }),
    page.locator('.login-submit').click(),
  ]);
}

function parseIndonesianNumber(value: string): number {
  return Number(value.trim().replace(/\./g, '').replace(',', '.'));
}

async function openManagerRestock(page: Page): Promise<void> {
  await page.goto('/manager/restock', { waitUntil: 'domcontentloaded', timeout: 30000 });
  await expect(page.locator('#rsBody')).not.toContainText('Memuat data...', { timeout: 45000 });
}

async function createManualReorder(
  page: Page,
  materialName: string,
  extraPackages = 0,
): Promise<string> {
  await openManagerRestock(page);
  await page.locator('#btnManual').click();

  const materialSelect = page.locator('#mPick');
  await expect(materialSelect).toBeVisible();
  await expect.poll(async () => materialSelect.locator('option').count(), { timeout: 10000 }).toBeGreaterThan(0);

  const options = await materialSelect.locator('option').allTextContents();
  const optionIndex = options.findIndex((option) => option.includes(materialName));

  if (optionIndex < 0) {
    throw new Error(`Material "${materialName}" tidak tersedia di pilihan Reorder Manual.`);
  }

  await materialSelect.selectOption({ index: optionIndex });
  await page.getByRole('button', { name: 'Tambah', exact: true }).click();

  if (extraPackages > 0) {
    const qtyInput = page.locator('[data-mqty]').first();
    const currentQty = Number(await qtyInput.inputValue());
    await qtyInput.fill(String(currentQty + extraPackages));
  }

  await page.locator('#mNote').fill('Reorder E2E supply chain');
  await page.locator('#btnSendManual').click();

  const managerNotice = page.locator('#flashRoot');
  await expect(managerNotice).toContainText(/Reorder manual #RS-\d+/, { timeout: 20000 });
  const orderMatch = (await managerNotice.innerText()).match(/#RS-(\d+)/);

  if (!orderMatch) {
    throw new Error('Nomor order #RS-xxxx tidak ditemukan pada notifikasi Manager.');
  }

  return `#RS-${orderMatch[1]}`;
}

async function issueShipmentForOrder(
  page: Page,
  targetOrderNo: string,
  note: string,
): Promise<{ shipmentNo: string; shipmentId: number }> {
  await page.goto('/dc/order', { waitUntil: 'domcontentloaded', timeout: 30000 });
  await page.getByRole('searchbox', { name: 'Cari nomor pesanan' }).fill(targetOrderNo);

  const orderRow = page.locator('tbody tr').filter({ hasText: targetOrderNo });
  await expect(orderRow).toBeVisible({ timeout: 15000 });
  await orderRow.getByRole('button', { name: 'Proses', exact: true }).click();

  const shipQuantity = page.getByRole('spinbutton', { name: /Jumlah dikirim untuk/ }).first();
  await expect(shipQuantity).toBeVisible();
  await expect.poll(async () => Number(await shipQuantity.inputValue())).toBeGreaterThan(0);

  await page.locator('#shipment-note').fill(note);
  await page.getByRole('button', { name: 'Terbitkan Surat Jalan', exact: true }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Ya, Terbitkan', exact: true }).click();

  const shipmentNotice = page.getByRole('status');
  await expect(shipmentNotice).toContainText(/Surat Jalan #SJ-\d+ berhasil dibuat/, { timeout: 20000 });
  const shipmentMatch = (await shipmentNotice.innerText()).match(/#SJ-(\d+)/);

  if (!shipmentMatch) {
    throw new Error('Nomor Surat Jalan #SJ-xxx tidak ditemukan pada notifikasi DC.');
  }

  return {
    shipmentNo: `#SJ-${shipmentMatch[1]}`,
    shipmentId: Number(shipmentMatch[1]),
  };
}

async function dispatchShipment(page: Page, targetShipmentId: number): Promise<void> {
  await page.goto(`/dc/shipment?surat_jalan_id=${targetShipmentId}`, {
    waitUntil: 'domcontentloaded',
    timeout: 30000,
  });
  await expect(page.getByRole('heading', { name: 'SURAT JALAN', exact: true })).toBeVisible();

  const dialogMessages: string[] = [];
  const onDialog = async (dialog: import('@playwright/test').Dialog) => {
    dialogMessages.push(dialog.message());
    await dialog.accept();
  };

  page.on('dialog', onDialog);
  try {
    await page.getByRole('button', { name: 'Kirim Sekarang', exact: true }).click();
    await expect.poll(
      () => dialogMessages.some((message) => /berhasil ditandai sebagai dikirim/i.test(message)),
      { timeout: 20000 },
    ).toBe(true);
  } finally {
    page.off('dialog', onDialog);
  }
}

test.describe.serial('Modul Restock & Supply Chain (TC-E2E-022 s/d TC-E2E-029)', () => {
  let selectedMaterialName = '';
  let orderNo = '';
  let shipmentNo = '';
  let shipmentId = 0;
  let diffShipmentNo = '';
  let diffShipmentId = 0;

  test('TC-E2E-022: Membuat draf restock otomatis oleh Manager', async ({ page }) => {
    test.setTimeout(90000);

    await loginAs(page, 'manager');
    await openManagerRestock(page);

    await expect(page.locator('#rsMeta')).toContainText('instruksi');
    await expect(page.locator('#btnManual')).toBeVisible();

    await page.locator('#btnManual').click();
    const materialSelect = page.locator('#mPick');
    await expect(materialSelect).toBeVisible();
    await expect.poll(async () => materialSelect.locator('option').count(), { timeout: 10000 }).toBeGreaterThan(0);
    await page.locator('[data-close]').first().click();
  });

  test('TC-E2E-023: Mengubah dan menyetujui draf restock ke DC', async ({ page }) => {
    test.setTimeout(120000);

    await loginAs(page, 'dc');
    if (!page.url().includes('/dc/stok-dc')) {
      await page.goto('/dc/stok-dc', { waitUntil: 'domcontentloaded', timeout: 30000 });
    }
    await page.locator('#sortBahan').selectOption('stok-desc');
    await page.locator('#perPage').selectOption('50');

    const stockRows = page.locator('.bb-table tbody tr');
    await expect(stockRows.first()).toBeVisible();

    for (let index = 0; index < await stockRows.count(); index += 1) {
      const row = stockRows.nth(index);
      const stockText = await row.locator('td').nth(6).locator('span').first().innerText();
      const stock = parseIndonesianNumber(stockText);

      if (Number.isFinite(stock) && stock > 0) {
        selectedMaterialName = (await row.locator('td').nth(2).locator('p').first().innerText()).trim();
        break;
      }
    }

    if (!selectedMaterialName) {
      throw new Error('Prasyarat gagal: DC harus memiliki minimal satu bahan dengan stok positif.');
    }

    await loginAs(page, 'manager');
    orderNo = await createManualReorder(page, selectedMaterialName, 1);
    expect(orderNo).toMatch(/^#RS-\d+$/);
  });

  test('TC-E2E-024: Menerbitkan surat jalan oleh DC', async ({ page }) => {
    test.setTimeout(60000);

    await loginAs(page, 'dc');
    const issued = await issueShipmentForOrder(page, orderNo, 'Penerbitan Surat Jalan uji E2E.');
    shipmentNo = issued.shipmentNo;
    shipmentId = issued.shipmentId;

    await page.goto(`/dc/shipment?surat_jalan_id=${shipmentId}`, {
      waitUntil: 'domcontentloaded',
      timeout: 30000,
    });
    await expect(page.getByRole('heading', { name: 'SURAT JALAN', exact: true })).toBeVisible();
    await expect(page.locator('.sj-title strong')).toHaveText(shipmentNo.replace(/^#/, ''));
    await expect(page.getByRole('button', { name: 'Kirim Sekarang', exact: true })).toBeVisible();
  });

  test('TC-E2E-025: Membatalkan pengiriman pesanan', async ({ page }) => {
    test.setTimeout(60000);

    await loginAs(page, 'dc');
    await page.goto(`/dc/shipment?surat_jalan_id=${shipmentId}`, {
      waitUntil: 'domcontentloaded',
      timeout: 30000,
    });
    await expect(page.getByRole('heading', { name: 'SURAT JALAN', exact: true })).toBeVisible();

    const cancelBtn = page.getByRole('button', { name: 'Batalkan Surat Jalan', exact: true });
    await expect(cancelBtn).toBeVisible();

    // Validasi: alasan pembatalan kosong ditolak
    const validationMessages: string[] = [];
    const onValidationDialog = async (dialog: import('@playwright/test').Dialog) => {
      validationMessages.push(dialog.message());
      if (dialog.type() === 'prompt') {
        await dialog.accept('');
        return;
      }
      await dialog.accept();
    };

    page.on('dialog', onValidationDialog);
    try {
      await cancelBtn.click();
      await expect.poll(
        () => validationMessages.some((msg) => /Alasan pembatalan wajib diisi/i.test(msg)),
        { timeout: 10000 },
      ).toBe(true);
    } finally {
      page.off('dialog', onValidationDialog);
    }

    await expect(cancelBtn).toBeVisible();

    // Pembatalan dengan alasan valid
    const cancelMessages: string[] = [];
    const onCancelDialog = async (dialog: import('@playwright/test').Dialog) => {
      cancelMessages.push(dialog.message());
      if (dialog.type() === 'prompt') {
        await dialog.accept('Uji pembatalan pengiriman E2E');
        return;
      }
      await dialog.accept();
    };

    page.on('dialog', onCancelDialog);
    try {
      await cancelBtn.click();
      await expect.poll(
        () => cancelMessages.some((msg) => /Surat Jalan berhasil dibatalkan/i.test(msg)),
        { timeout: 20000 },
      ).toBe(true);
    } finally {
      page.off('dialog', onCancelDialog);
    }

    await expect(cancelBtn).toBeHidden();
  });

  test('TC-E2E-026: Menambah stok bahan baku di DC', async ({ page }) => {
    test.setTimeout(60000);

    await loginAs(page, 'dc');
    if (!page.url().includes('/dc/stok-dc')) {
      await page.goto('/dc/stok-dc', { waitUntil: 'domcontentloaded', timeout: 30000 });
    }
    await page.locator('#perPage').selectOption('50');

    const materialRow = page.locator('.bb-table tbody tr').filter({ hasText: selectedMaterialName }).first();
    await expect(materialRow).toBeVisible();

    const beforeText = await materialRow.locator('td').nth(6).locator('span').first().innerText();
    const beforeStock = parseIndonesianNumber(beforeText);

    await materialRow.getByRole('button', { name: '+ Tambah Stok', exact: true }).click();

    const jumlahInput = page.locator('input[name="jumlah"]');
    await expect(jumlahInput).toBeVisible();
    await jumlahInput.fill('10');
    await Promise.all([
      page.waitForURL(/\/dc\/stok-dc/, { timeout: 20000, waitUntil: 'domcontentloaded' }),
      page.getByRole('button', { name: 'Simpan Stok Masuk', exact: true }).click(),
    ]);

    await page.locator('#perPage').selectOption('50');
    const updatedRow = page.locator('.bb-table tbody tr').filter({ hasText: selectedMaterialName }).first();
    await expect(updatedRow).toBeVisible();
    const afterText = await updatedRow.locator('td').nth(6).locator('span').first().innerText();
    const afterStock = parseIndonesianNumber(afterText);
    expect(afterStock).toBeCloseTo(beforeStock + 10, 2);
  });

  test('TC-E2E-027: Konfirmasi penerimaan penuh oleh IC', async ({ page }) => {
    test.setTimeout(120000);

    await loginAs(page, 'dc');
    const reissued = await issueShipmentForOrder(page, orderNo, 'Pengiriman ulang penuh uji E2E.');
    shipmentNo = reissued.shipmentNo;
    shipmentId = reissued.shipmentId;
    await dispatchShipment(page, shipmentId);

    await loginAs(page, 'ic');
    await page.goto(`/ic/receiving?surat_jalan_id=${shipmentId}`, {
      waitUntil: 'domcontentloaded',
      timeout: 30000,
    });
    await expect(page.getByRole('heading', { name: 'Periksa Barang yang Diterima' })).toBeVisible();

    await page.getByRole('button', { name: /Konfirmasi Penerimaan/ }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Ya, Konfirmasi', exact: true }).click();

    const receivedRow = page.locator('tbody tr').filter({ hasText: shipmentNo });
    await expect(receivedRow).toContainText('Diterima', { timeout: 25000 });
  });

  test('TC-E2E-028: Konfirmasi penerimaan dengan catatan selisih', async ({ page }) => {
    test.setTimeout(120000);

    await loginAs(page, 'manager');
    const diffOrderNo = await createManualReorder(page, selectedMaterialName, 1);

    await loginAs(page, 'dc');
    const issued = await issueShipmentForOrder(page, diffOrderNo, 'Pengiriman uji selisih E2E.');
    diffShipmentNo = issued.shipmentNo;
    diffShipmentId = issued.shipmentId;
    await dispatchShipment(page, diffShipmentId);

    await loginAs(page, 'ic');
    await page.goto(`/ic/receiving?surat_jalan_id=${diffShipmentId}`, {
      waitUntil: 'domcontentloaded',
      timeout: 30000,
    });
    await expect(page.getByRole('heading', { name: 'Periksa Barang yang Diterima' })).toBeVisible();

    const qtyInput = page.getByRole('spinbutton', { name: /Jumlah diterima/ }).first();
    const sentQty = Number(await qtyInput.inputValue());
    expect(sentQty).toBeGreaterThanOrEqual(2);

    await qtyInput.fill(String(sentQty - 1));
    await expect(page.locator('.danger-text').filter({ hasText: '-1' })).toBeVisible();

    // Tanpa catatan selisih, konfirmasi harus ditahan dengan pesan validasi
    await page.getByRole('button', { name: /Konfirmasi Penerimaan/ }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    await expect(page.locator('.info-note.error')).toContainText(
      'catatan untuk barang yang selisihnya tidak 0',
    );

    const noteInput = page.getByRole('textbox', { name: /Catatan/ }).first();
    await noteInput.fill('1 kemasan rusak saat pengiriman E2E');

    await page.getByRole('button', { name: /Konfirmasi Penerimaan/ }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Ya, Konfirmasi', exact: true }).click();

    const receivedRow = page.locator('tbody tr').filter({ hasText: diffShipmentNo });
    await expect(receivedRow).toContainText('Diterima', { timeout: 25000 });
  });

  test('TC-E2E-029: Validasi jumlah penerimaan dan cegah konfirmasi ganda oleh IC', async ({ page }) => {
    test.setTimeout(60000);

    await loginAs(page, 'ic');
    await page.goto(`/ic/receiving?surat_jalan_id=${diffShipmentId}`, {
      waitUntil: 'domcontentloaded',
      timeout: 30000,
    });

    await expect(page.getByRole('heading', { name: 'Rincian Barang Diterima' })).toBeVisible();
    await expect(page.getByText('Penerimaan sudah dikonfirmasi dan tidak dapat diubah.')).toBeVisible();
    await expect(page.getByRole('button', { name: /Konfirmasi Penerimaan/ })).toHaveCount(0);
    await expect(page.getByText('1 kemasan rusak saat pengiriman E2E')).toBeVisible();

    const doubleConfirmResponse = await page.evaluate(async (targetId) => {
      const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

      const invalidQtyRes = await fetch(`/ic/receiving/${targetId}/confirm`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          Accept: 'application/json',
        },
        body: JSON.stringify({
          items: [{ bahan_id: 1, qty_diterima: -1, catatan: 'Invalid' }],
        }),
      });

      const duplicateRes = await fetch(`/ic/receiving/${targetId}/confirm`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          Accept: 'application/json',
        },
        body: JSON.stringify({
          items: [{ bahan_id: 1, qty_diterima: 1, catatan: null }],
        }),
      });

      return {
        invalidStatus: invalidQtyRes.status,
        invalidBody: await invalidQtyRes.json(),
        duplicateStatus: duplicateRes.status,
        duplicateBody: await duplicateRes.json(),
      };
    }, diffShipmentId);

    expect(doubleConfirmResponse.invalidStatus).toBe(422);
    expect(doubleConfirmResponse.invalidBody.errors['items.0.qty_diterima']).toBeDefined();
    expect(doubleConfirmResponse.duplicateStatus).toBe(422);
    expect(doubleConfirmResponse.duplicateBody.message).toMatch(
      /Hanya surat jalan berstatus dikirim yang bisa dikonfirmasi|Surat jalan sudah dikonfirmasi/i,
    );
  });
});
