
import { test, expect } from '@playwright/test';


// TC-E2E-011: Jumlah item melebihi batas maksimal
test('TC-E2E-011 | Sistem menolak jumlah item lebih dari 999', async ({ page }) => {
  test.setTimeout(60000);

  // 1. Buka halaman login
  await page.goto('/login');

  // 2. Login sebagai Kasir
  const username = process.env.E2E_KASIR_EMAIL;
  const password = process.env.E2E_KASIR_PASSWORD;

  if (!username || !password) {
    throw new Error('Kredensial Kasir belum diatur.');
  }

  await page.locator('#identifier').fill(username);
  await page.locator('#password').fill(password);
  await page.locator('.login-submit').click();

  // 3. Pastikan berhasil masuk ke halaman POS
  await expect(page).toHaveURL(/kasir/);

  // 4. Kirim permintaan dengan jumlah item 1000
  const result = await page.evaluate(async () => {
    const csrfToken = document
      .querySelector('meta[name="csrf-token"]')
      ?.getAttribute('content');

    const response = await fetch('/kasir/pos', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrfToken || '',
        'Accept': 'application/json',
      },
      body: JSON.stringify({
        items: [
          { menu: 1, qty: 1000 }
        ],
        method: 'tunai',
      }),
    });

    return {
      status: response.status,
      body: await response.json(),
    };
  });

  // 5. Pastikan server menolak permintaan
  expect(result.status).toBe(422);

  // 6. Pastikan penolakan berasal dari validasi jumlah item
  expect(result.body.errors['items.0.qty']).toBeDefined();
});



// TC-E2E-012: Menu tidak dapat ditambahkan ketika stok bahan baku habis
test('TC-E2E-012 | Menu tidak dapat ditambahkan ketika stok bahan baku habis', async ({ page }) => {
  test.setTimeout(60000);

  // 1. Login sebagai Kasir
  await page.goto('/login');

  const username = process.env.E2E_KASIR_EMAIL;
  const password = process.env.E2E_KASIR_PASSWORD;

  if (!username || !password) {
    throw new Error('Kredensial Kasir belum diatur.');
  }

  await page.locator('#identifier').fill(username);
  await page.locator('#password').fill(password);
  await page.locator('.login-submit').click();

  await expect(page).toHaveURL(/kasir/);

  // 2. Simulasikan stok habis pada respons halaman POS
  let unavailableMenuId = '';

  await page.route('**/kasir/pos', async route => {
    if (route.request().method() !== 'GET') {
      await route.continue();
      return;
    }

    const response = await route.fetch();
    let html = await response.text();

    const match = html.match(
      /const ITEMS = (\{[\s\S]*?\});\s*const MENUS = (\{[\s\S]*?\});/
    );

    if (!match) {
      throw new Error('Data ITEMS dan MENUS tidak ditemukan.');
    }

    const items = JSON.parse(match[1]);
    const menus = JSON.parse(match[2]);

    // Cari menu yang memiliki resep
    const selectedMenu = Object.entries(menus).find(([id, menu]: [string, any]) => {
      return Object.keys(menu.recipe).length > 0;
    });

    if (!selectedMenu) {
      throw new Error('Menu dengan resep tidak ditemukan.');
    }

    const [menuId, menu] = selectedMenu as [string, any];
    const ingredientId = Object.keys(menu.recipe)[0];

    if (!items[ingredientId]) {
      throw new Error('Data bahan baku tidak ditemukan.');
    }

    // Ubah stok bahan menjadi 0 hanya pada respons browser
    items[ingredientId].stock = 0;
    unavailableMenuId = menuId;

    html = html.replace(
      match[0],
      `const ITEMS = ${JSON.stringify(items)};
       const MENUS = ${match[2]};`
    );

    await route.fulfill({
      response,
      body: html,
    });
  });

  // 3. Muat ulang halaman dengan stok simulasi
  await page.reload();

  // 4. Pastikan menu menunjukkan status habis
  const menuLocator = page.locator(`[data-add="${unavailableMenuId}"]`);

  await expect(menuLocator).toHaveClass(/disabled/);
  await expect(menuLocator.getByText('Habis')).toBeVisible();

  // 5. Coba klik menu
  await menuLocator.click({ force: true });

  // 6. Pastikan menu tidak masuk ke keranjang
  await expect(page.locator('#cartListBody'))
    .toContainText('Pesanan masih kosong');

    await page.screenshot({
  path: 'evidence/retest/TC-E2E-012.png',
  fullPage: true
});
});


 // TC-E2E-013: Menu tanpa resep dapat ditambahkan ke keranjang
test('TC-E2E-013 | Menu tanpa resep dapat ditambahkan ke keranjang', async ({ page }) => {
  test.setTimeout(60000);

  // 1. Login sebagai Kasir
  await page.goto('/login');

  const username = process.env.E2E_KASIR_EMAIL;
  const password = process.env.E2E_KASIR_PASSWORD;

  if (!username || !password) {
    throw new Error('Kredensial Kasir belum diatur.');
  }

  await page.locator('#identifier').fill(username);
  await page.locator('#password').fill(password);
  await page.locator('.login-submit').click();

  await expect(page).toHaveURL(/kasir/);

  // 2. Cari menu Tahu Lontong
  const search = page.locator('#posSearch');
  await search.fill('Tahu Lontong');

  // 3. Klik menu Tahu Lontong
  const menu = page.locator('[data-add="29"]');
  await expect(menu).toBeVisible();
  await menu.click();

  // 4. Pastikan menu masuk ke keranjang
  const cart = page.locator('#cartListBody');
  await expect(cart).toContainText('Tahu Lontong');

  // 5. Pastikan kuantitas menu adalah 1
  await expect(cart).toContainText('1');
});

// TC-E2E-014: Kasir dapat melihat riwayat transaksi
test('TC-E2E-014 | Kasir dapat melihat riwayat transaksi', async ({ page }) => {
  test.setTimeout(60000);

  // 1. Buka halaman login
  await page.goto('/login');

  // 2. Login sebagai Kasir
  const username = process.env.E2E_KASIR_EMAIL;
  const password = process.env.E2E_KASIR_PASSWORD;

  if (!username || !password) {
    throw new Error('Kredensial Kasir belum diatur.');
  }

  await page.locator('#identifier').fill(username);
  await page.locator('#password').fill(password);
  await page.locator('.login-submit').click();

  // 3. Pastikan berhasil masuk ke halaman Kasir
  await expect(page).toHaveURL(/kasir/);

  // 4. Buka halaman Riwayat Transaksi
  await page.goto('/kasir/history');

  // 5. Pastikan halaman berhasil dibuka
  // 5. Pastikan halaman riwayat transaksi berhasil dibuka
await expect(page).toHaveURL(/history/);

// 6. Pastikan komponen riwayat transaksi tampil
await expect(page.locator('#statCount')).toBeVisible();
await expect(page.locator('#statRevenue')).toBeVisible();
await expect(page.locator('#trxBody')).toBeVisible();
await expect(page.locator('#trxMeta')).toContainText('transaksi');

// 7. Pastikan tabel menampilkan data atau pesan kosong
const trxBody = page.locator('#trxBody');

await expect(
  trxBody.locator('tr').first()
).toBeVisible();

  // 6. Simpan bukti screenshot
  await page.screenshot({
    path: 'evidence/retest/TC-E2E-014.png',
    fullPage: true
  });
});



// TC-E2E-015: Pembayaran QRIS menghasilkan transaksi berstatus pending
test('TC-E2E-015 | Pembayaran QRIS menampilkan status menunggu pembayaran', async ({ page }) => {
  test.setTimeout(90000);

  // 1. Login sebagai Kasir
  await page.goto('/login');

  const username = process.env.E2E_KASIR_EMAIL;
  const password = process.env.E2E_KASIR_PASSWORD;

  if (!username || !password) {
    throw new Error('Kredensial Kasir belum diatur.');
  }

  await page.locator('#identifier').fill(username);
  await page.locator('#password').fill(password);
  await page.locator('.login-submit').click();

  await expect(page).toHaveURL(/kasir/);

  // 2. Pilih satu menu yang tersedia
// 2. Pilih satu menu yang stoknya tersedia
const menu = page.locator('[data-add]:not(.disabled)').first();

await expect(menu).toBeVisible();
await menu.click();

  // 3. Buka modal pembayaran
  await page.locator('#btnPlaceOrder').click();

  // 4. Pilih metode pembayaran QRIS
  await page.locator('[data-pay-method="qris"]').click();

  // 5. Proses pembayaran
  await page.locator('#btnConfirmPay').click();

  // 6. Pastikan modal QRIS tampil dalam mode simulasi
  await expect(page.getByText('Pembayaran Direct QRIS')).toBeVisible();
  await expect(page.getByText('Mode Simulasi')).toBeVisible();

  // 7. Pastikan QR Code dan status pending tampil
  await expect(page.locator('img[alt="QRIS Code"]')).toBeVisible();
  await expect(
    page.locator('#qrisStatusNotice')
  ).toContainText('Menunggu konfirmasi pembayaran pelanggan');

  // 8. Simpan bukti screenshot
  await page.screenshot({
    path: 'evidence/retest/TC-E2E-015.png',
    fullPage: true
  });

  // 9. Batalkan transaksi agar tidak meninggalkan data pending
  await page.locator('#btnCancelPendingTrx').click();
  await page.locator('#btnConfirmCancelTrx').click();

  // 10. Pastikan proses pembatalan selesai
  await expect(
    page.getByText('Transaksi QRIS dibatalkan.')
  ).toBeVisible();
});


// TC-E2E-016: Pembayaran QRIS berhasil melalui simulasi
test('TC-E2E-016 | Pembayaran QRIS berhasil melalui simulasi', async ({ page }) => {
  test.setTimeout(90000);

  // 1. Login sebagai Kasir
  await page.goto('/login');

  const username = process.env.E2E_KASIR_EMAIL;
  const password = process.env.E2E_KASIR_PASSWORD;

  if (!username || !password) {
    throw new Error('Kredensial Kasir belum diatur.');
  }

  await page.locator('#identifier').fill(username);
  await page.locator('#password').fill(password);
  await page.locator('.login-submit').click();

  await expect(page).toHaveURL(/kasir/);

  // 2. Pilih satu menu yang stoknya tersedia
  const menu = page.locator('[data-add]:not(.disabled)').first();

  await expect(menu).toBeVisible();
  await menu.click();

  // 3. Buka modal pembayaran
  await page.locator('#btnPlaceOrder').click();

  // 4. Pilih metode pembayaran QRIS
  await page.locator('[data-pay-method="qris"]').click();

  // 5. Proses pembayaran
  await page.locator('#btnConfirmPay').click();

  // 6. Pastikan modal QRIS tampil
  await expect(page.getByText('Pembayaran Direct QRIS')).toBeVisible({
    timeout: 15000
  });

  // 7. Jalankan simulasi pembayaran berhasil
  await page.locator('#btnSimulatePay').click();

  // 8. Pastikan transaksi berhasil
  await expect(
    page.getByText('Transaksi Sukses & Selesai')
  ).toBeVisible({ timeout: 20000 });

  // 9. Simpan bukti screenshot
  await page.screenshot({
    path: 'evidence/retest/TC-E2E-016.png',
    fullPage: true
  });
});


// TC-E2E-017: Pembatalan transaksi QRIS yang masih pending
test('TC-E2E-017 | Kasir berhasil membatalkan transaksi QRIS pending', async ({ page }) => {
  test.setTimeout(90000);

  // 1. Login sebagai Kasir
  await page.goto('/login');

  const username = process.env.E2E_KASIR_EMAIL;
  const password = process.env.E2E_KASIR_PASSWORD;

  if (!username || !password) {
    throw new Error('Kredensial Kasir belum diatur.');
  }

  await page.locator('#identifier').fill(username);
  await page.locator('#password').fill(password);
  await page.locator('.login-submit').click();

  await expect(page).toHaveURL(/kasir/);

  // 2. Pilih satu menu yang stoknya tersedia
  const menu = page.locator('[data-add]:not(.disabled)').first();

  await expect(menu).toBeVisible();
  await menu.click();

  // 3. Buka modal pembayaran
  await page.locator('#btnPlaceOrder').click();

  // 4. Pilih metode pembayaran QRIS
  await page.locator('[data-pay-method="qris"]').click();

  // 5. Proses pembayaran
  await page.locator('#btnConfirmPay').click();

  // 6. Pastikan modal QRIS tampil
  await expect(page.getByText('Pembayaran Direct QRIS')).toBeVisible({
    timeout: 15000
  });

  // 7. Klik tombol pembatalan transaksi
  await page.locator('#btnCancelPendingTrx').click();

  // 8. Konfirmasi pembatalan
  await page.locator('#btnConfirmCancelTrx').click();

  // 9. Pastikan transaksi berhasil dibatalkan
  await expect(
    page.getByText('Transaksi QRIS dibatalkan.')
  ).toBeVisible({ timeout: 15000 });

  // 10. Simpan bukti screenshot
  await page.screenshot({
    path: 'evidence/retest/TC-E2E-017.png',
    fullPage: true
  });
});


// TC-E2E-010: Pembayaran tunai ditolak jika uang kurang
test('TC-E2E-010 | Konfirmasi pembayaran nonaktif ketika uang tunai kurang', async ({ page }) => {
  test.setTimeout(60000);

  // 1. Buka halaman login
  await page.goto('/login');

  // 2. Login menggunakan akun Kasir
  // Kredensial diambil dari environment variable
  const username = process.env.E2E_KASIR_EMAIL;
const password = process.env.E2E_KASIR_PASSWORD;

  if (!username || !password) {
    throw new Error('KASIR_USERNAME atau KASIR_PASSWORD belum diatur.');
  }

  await page.locator('#identifier').fill(username);
  await page.locator('#password').fill(password);
  await page.locator('.login-submit').click();

  // 3. Pastikan berhasil masuk ke halaman POS
  await expect(page).toHaveURL(/kasir/);

  // 4. Pilih satu menu yang tersedia
  const menu = page.locator('[data-add]').first();

  await expect(menu).toBeVisible();
  await expect(menu).toBeEnabled();
  await menu.click();

  // 5. Klik tombol pembayaran
  await page.locator('#btnPlaceOrder').click();

  // 6. Pilih metode pembayaran tunai
  await page.locator('[data-pay-method="tunai"]').click();

  // 7. Ambil total belanja dari tampilan modal
  // Masukkan uang yang lebih kecil dari total belanja
  const cashInput = page.locator('#cashInput');

  await expect(cashInput).toBeVisible();

  // Nominal 0 pasti lebih kecil dari total belanja
  await cashInput.fill('0');

  // 8. Pastikan tombol konfirmasi pembayaran nonaktif
  await expect(page.locator('#btnConfirmPay')).toBeDisabled();

  // 9. Simpan bukti screenshot
await page.screenshot({
  path: 'evidence/retest/TC-E2E-010.png',
  fullPage: true
});
});


// TC-E2E-009: Pembayaran menggunakan metode debit
test('TC-E2E-009 | Pembayaran debit berhasil', async ({ page }) => {
  test.setTimeout(60000);

  // 1. Buka halaman login
  await page.goto('/login');

  // 2. Login sebagai Kasir
  const username = process.env.E2E_KASIR_EMAIL;
  const password = process.env.E2E_KASIR_PASSWORD;

  if (!username || !password) {
    throw new Error('Kredensial Kasir belum diatur.');
  }

  await page.locator('#identifier').fill(username);
  await page.locator('#password').fill(password);
  await page.locator('.login-submit').click();

  // 3. Pastikan berhasil masuk ke halaman POS
  await expect(page).toHaveURL(/kasir/);

  // 4. Pilih menu Espresso
  const menu = page.locator('[data-add="1"]');

  await expect(menu).toBeVisible();
  await expect(menu.locator('.pos-product-name')).toHaveText('Espresso');
  await expect(menu).not.toHaveClass(/disabled/);

  await menu.click();

  // 5. Buka modal pembayaran
  await page.locator('#btnPlaceOrder').click();

  // 6. Pilih metode pembayaran debit
  await page.locator('[data-pay-method="debit"]').click();

  // 7. Pastikan informasi pembayaran debit muncul
  await expect(page.getByText(
    'Pembayaran DEBIT akan diverifikasi secara otomatis (simulasi).'
  )).toBeVisible();

  // 8. Pastikan tombol pembayaran aktif
  const confirmButton = page.locator('#btnConfirmPay');
  await expect(confirmButton).toBeEnabled();

  // 9. Proses pembayaran
  await confirmButton.click();

  // 10. Pastikan transaksi berhasil
  await expect(
    page.getByText('Transaksi Sukses & Selesai')
  ).toBeVisible({ timeout: 15000 });
});


// TC-E2E-008: Penjualan tunai dengan uang pas
test('TC-E2E-008 | Pembayaran tunai berhasil dengan uang pas', async ({ page }) => {
  test.setTimeout(60000);

  // 1. Buka halaman login
  await page.goto('/login');

  // 2. Login sebagai Kasir
  const username = process.env.E2E_KASIR_EMAIL;
  const password = process.env.E2E_KASIR_PASSWORD;

  if (!username || !password) {
    throw new Error('Kredensial Kasir belum diatur.');
  }

  await page.locator('#identifier').fill(username);
  await page.locator('#password').fill(password);
  await page.locator('.login-submit').click();

  // 3. Pastikan berhasil masuk ke halaman POS
  await expect(page).toHaveURL(/kasir/);

  // 4. Pilih menu Espresso (menu ID 1)
  const menu = page.locator('[data-add="1"]');

  await expect(menu).toBeVisible();
  await expect(menu.locator('.pos-product-name')).toHaveText('Espresso');
  await expect(menu).not.toHaveClass(/disabled/);

  await menu.click();

  // 5. Buka modal pembayaran
  await page.locator('#btnPlaceOrder').click();

  // 6. Pilih metode pembayaran tunai
  await page.locator('[data-pay-method="tunai"]').click();

  // 7. Pilih nominal uang pas
  await page.getByRole('button', { name: 'Uang Pas' }).click();

  // 8. Pastikan tombol proses pembayaran aktif
  const confirmButton = page.locator('#btnConfirmPay');

  await expect(confirmButton).toBeEnabled();

  // 9. Proses pembayaran
  await confirmButton.click();

  // 10. Pastikan transaksi berhasil
  await expect(
    page.getByText('Transaksi Sukses & Selesai')
  ).toBeVisible({ timeout: 15000 });
});

