import { test, expect, Page, Locator } from '@playwright/test';

const IC_EMAIL = process.env.E2E_IC_EMAIL || 'nia.ic1@kopsync.id';
const IC_PASSWORD = process.env.E2E_IC_PASSWORD || 'password123';

const WASTE_URL = '/ic/waste';

async function waitForLoadState(page: Page) {
    await page.waitForLoadState('domcontentloaded');
    await page.locator('body').waitFor({ state: 'visible' });
}

async function loginAs(page: Page) {
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await waitForLoadState(page);

    await page.locator('#identifier').fill(IC_EMAIL);
    await page.locator('#password').fill(IC_PASSWORD);
    await page.locator('.login-submit').click();

    await expect(page).toHaveURL(/\/ic\/stock$/, { timeout: 25000 });
    await waitForLoadState(page);

    await page.goto(WASTE_URL, { waitUntil: 'domcontentloaded' });
    await waitForLoadState(page);
}

async function openWasteForm(page: Page): Promise<Locator> {
    await page.getByRole('button', { name: '+ Catat Waste' }).click();
    const form = page.locator('form.waste-form');
    await expect(form).toBeVisible({ timeout: 15000 });
    return form;
}

async function switchWasteMode(form: Locator, mode: 'barang' | 'menu') {
    const pattern = mode === 'barang' ? /Barang|Bahan/i : /Menu|Produk/i;
    const modeButton = form.locator('.segmented button').filter({ hasText: pattern }).first();
    await expect(modeButton).toBeVisible();
    await modeButton.click();
    await expect(modeButton).toHaveClass(/active/);
}

async function selectAvailableMaterial(form: Locator): Promise<string> {
    const materialField = form.locator('#waste-item');
    await expect(materialField).toBeVisible();

    await expect.poll(async () => {
        return materialField.locator('option').count();
    }, { timeout: 15000 }).toBeGreaterThan(1);

    const options = await materialField.locator('option').evaluateAll((elements) =>
        elements.map((option) => ({
            value: (option as HTMLOptionElement).value,
            text: option.textContent?.trim() || '',
        }))
    );

    const candidateOptions = options.filter(
        (option) => option.value !== '' && !/pilih|select/i.test(option.text)
    );

    if (candidateOptions.length === 0) {
        throw new Error('Tidak ada pilihan bahan baku yang tersedia pada dropdown.');
    }

    const stockHint = form.locator('.form-hint').first();
    for (const option of candidateOptions) {
        await materialField.selectOption(option.value);
        const hintText = (await stockHint.textContent())?.trim() || '';
        if (!/^Stok tersedia:\s*0(?:\s|$)/i.test(hintText)) {
            const unitSelect = form.locator('select[aria-label="Satuan"]');
            if (await unitSelect.isVisible()) {
                await unitSelect.selectOption('unit');
            }
            return option.text;
        }
    }

    await materialField.selectOption(candidateOptions[0].value);
    return candidateOptions[0].text;
}

async function selectAvailableMenu(form: Locator): Promise<string> {
    const menuField = form.locator('#waste-menu');
    const portionsField = form.locator('#waste-portions');
    await expect(menuField).toBeVisible();

    await expect.poll(async () => {
        return menuField.locator('option').count();
    }, { timeout: 15000 }).toBeGreaterThan(1);

    const options = await menuField.locator('option').evaluateAll((elements) =>
        elements.map((option) => ({
            value: (option as HTMLOptionElement).value,
            text: option.textContent?.trim() || '',
        }))
    );

    const candidateOptions = options.filter(
        (option) => option.value !== '' && !/pilih|select/i.test(option.text)
    );

    if (candidateOptions.length === 0) {
        throw new Error('Tidak ada pilihan menu yang tersedia pada dropdown.');
    }

    await portionsField.fill('1');

    for (const option of candidateOptions) {
        await menuField.selectOption(option.value);
        const lineCount = await form.locator('.summary-line').count();
        const badLineCount = await form.locator('.summary-line.bad').count();
        if (lineCount > 0 && badLineCount === 0) {
            return option.text;
        }
    }

    await menuField.selectOption(candidateOptions[0].value);
    return candidateOptions[0].text;
}

async function selectFirstValidReason(form: Locator) {
    const reasonField = form.locator('#waste-reason');
    await expect(reasonField).toBeVisible();

    await expect.poll(async () => {
        return reasonField.locator('option').count();
    }, { timeout: 10000 }).toBeGreaterThan(1);

    const options = await reasonField.locator('option').evaluateAll((elements) =>
        elements.map((option) => ({
            value: (option as HTMLOptionElement).value,
            text: option.textContent?.trim() || '',
        }))
    );

    const availableReason = options.find(
        (option) =>
            option.value !== '' &&
            !/pilih|select|lainnya/i.test(option.text)
    ) ?? options.find(
        (option) => option.value !== '' && !/pilih|select/i.test(option.text)
    );

    if (!availableReason) {
        throw new Error('Tidak ada pilihan alasan waste yang tersedia.');
    }

    await reasonField.selectOption(availableReason.value);
}

async function submitAndConfirmWaste(page: Page, form: Locator) {
    await form.locator('button[type="submit"]').click();

    const confirmDialog = page.getByRole('dialog', { name: 'Konfirmasi Pencatatan Waste' });
    await expect(confirmDialog).toBeVisible({ timeout: 10000 });
    await confirmDialog.getByRole('button', { name: 'Ya, Catat', exact: true }).click();

    const successMessage = page.locator('[role="status"]').filter({
        hasText: /Waste berhasil dicatat|berhasil|diperbarui/i,
    });

    await expect(successMessage).toBeVisible({ timeout: 15000 });
}

test.describe('Modul Waste Management (TC-E2E-030 - TC-E2E-031)', () => {
    test.beforeEach(async ({ page }) => {
        test.setTimeout(60000);
        await loginAs(page);
    });

    test('TC-E2E-030: Pencatatan waste mode barang', async ({ page }) => {
        const form = await openWasteForm(page);
        await switchWasteMode(form, 'barang');

        const selectedItemName = await selectAvailableMaterial(form);

        const quantityField = form.locator('#waste-amount');
        await expect(quantityField).toBeVisible();
        await quantityField.fill('1');

        await selectFirstValidReason(form);

        const noteField = form.locator('#waste-note');
        await expect(noteField).toBeVisible();
        await noteField.fill('Pengujian E2E waste mode barang');

        await submitAndConfirmWaste(page, form);

        const recordedRow = page.locator('table tbody tr').filter({
            hasText: selectedItemName,
        }).first();
        await expect(recordedRow).toContainText('Bahan');
    });

    test('TC-E2E-031: Pencatatan waste mode menu', async ({ page }) => {
        const form = await openWasteForm(page);
        await switchWasteMode(form, 'menu');

        const selectedMenuName = await selectAvailableMenu(form);

        const portionsField = form.locator('#waste-portions');
        await expect(portionsField).toBeVisible();
        await portionsField.fill('1');

        await selectFirstValidReason(form);

        const noteField = form.locator('#waste-note');
        await expect(noteField).toBeVisible();
        await noteField.fill('Pengujian E2E waste mode menu');

        await submitAndConfirmWaste(page, form);

        const recordedRow = page.locator('table tbody tr').filter({
            hasText: selectedMenuName,
        }).first();
        await expect(recordedRow).toContainText('Menu');
    });
});
