import { test, expect } from "@playwright/test";

test.describe.serial("Pengujian Logika Bisnis Aplikasi Pupukku", () => {
    // Gunakan timestamp agar nama produk selalu unik setiap kali dijalankan
    const namaProduk = `Pupuk Urea E2E ${Date.now()}`;
    const hargaProduk = 50000;
    const stokAwal = 10;
    let createdProductId;

    test("1. Admin berhasil login dan menambahkan produk baru", async ({
        page,
    }) => {
        await page.goto("/login");

        await page.fill('input[name="email"]', "admin@pupukku.com");
        await page.fill('input[name="password"]', "admin123");
        await page.click('button[type="submit"]');

        await expect(page).toHaveURL(/.*products/);

        await page.goto("/products/create");
        await page.fill('input[name="nama"]', namaProduk);
        await page.fill(
            'textarea[name="deskripsi"]',
            "Pupuk uji coba automated testing",
        );
        await page.fill('input[name="harga"]', String(hargaProduk));
        await page.fill('input[name="stok"]', String(stokAwal));
        await page.click('button[type="submit"]');

        await expect(page).toHaveURL(/.*products/);
        const barisProduk = page.locator("tr", { hasText: namaProduk }).first();
        await expect(barisProduk).toBeVisible();

        const editHref = await barisProduk
            .locator('a:has-text("Edit")')
            .getAttribute("href");
        const match = editHref.match(/\/products\/(\d+)\/edit/);
        createdProductId = match[1];
    });

    test("2. Logika Negatif: User gagal membeli jika jumlah melebihi stok", async ({
        page,
    }) => {
        await page.goto("/login");

        await page.fill('input[name="email"]', "user@pupukku.com");
        await page.fill('input[name="password"]', "user123");
        await page.click('button[type="submit"]');

        await page.goto(`/transaksi/create/${createdProductId}`);
        await expect(page.locator("h5")).toContainText(namaProduk);

        // Input jumlah melebihi stok (15 > 10)
        await page.fill('input[name="jumlah"]', "15");
        await page.click('button:has-text("Konfirmasi Pembelian")');

        // Verifikasi transaksi ditolak dengan pesan error dan stok tetap 10
        await expect(page).toHaveURL(
            new RegExp(`.*transaksi/create/${createdProductId}`),
        );
        await expect(page.locator("body")).toContainText(
            "Stok produk tidak mencukupi!",
        );
        await expect(page.locator("body")).toContainText(`Stok: ${stokAwal}`);
    });

    test("3. Logika Positif: Pembelian valid mengurangi stok dan menghitung total harga dengan benar", async ({
        page,
    }) => {
        await page.goto("/login");

        await page.fill('input[name="email"]', "user@pupukku.com");
        await page.fill('input[name="password"]', "user123");
        await page.click('button[type="submit"]');

        // Beli 3 karung dari stok 10
        await page.goto(`/transaksi/create/${createdProductId}`);
        await page.fill('input[name="jumlah"]', "3");
        await page.click('button:has-text("Konfirmasi Pembelian")');

        await expect(page).toHaveURL(/.*dashboard/);

        // Cek halaman riwayat transaksi (/transaksi)
        await page.goto("/transaksi");
        const barisTransaksi = page
            .locator("table tr", { hasText: namaProduk })
            .first();
        await expect(barisTransaksi).toContainText("3");
        await expect(barisTransaksi).toContainText("Rp150.000");

        // Cek kembali halaman produk untuk memastikan stok berkurang (10 - 3 = 7)
        await page.goto(`/transaksi/create/${createdProductId}`);
        await expect(page.locator("body")).toContainText("Stok: 7");
    });
});
