<?php

/*
|--------------------------------------------------------------------------
| DATA DEMO (sementara, sampai backend / database jadi)
|--------------------------------------------------------------------------
| Dibaca di halaman lewat config('demo.items') dan config('demo.menus').
| Nanti file ini diganti data dari database tanpa mengubah tampilan.
|
| items : barang / bahan di stok cabang
|   pack  : nama kemasan (Botol, Kantong, Pack, Pcs ...)
|   size  : isi tiap kemasan dalam satuan terkecil (700 = 700 ml per botol)
|   unit  : satuan terkecil (ml / gr / Pcs)
|   (stok tiap store ada di 'stocks', dalam satuan terkecil)
|           contoh: 3430 ml dengan isi 700 ml  =>  tampil "4 Botol 630 ml"
|   min   : batas minimum stok, dalam satuan terkecil
|   price : harga per 1 kemasan (Rp)
|
| default_store : store yang dipakai akun demo Kasir / IC / Manager
|         (nanti dari akun yang login).
| stores : daftar store. Tiap cabang maksimal 3 store; Manager, IC, dan Kasir
|         terikat ke 1 store. DC dan Admin melihat semua store.
| stocks : stok tiap store per barang, dalam satuan terkecil.
|         Struktur: stocks[id store][id barang].
| dc_stock : stok Distribution Center per barang, dalam KEMASAN
|         (DC bekerja dengan kemasan utuh).
| orders : pesanan restock yang sudah disetujui Manager, masuk antrean DC.
|         status: baru | dikirim. Pesanan 'dikirim' memakai item dari
|         Surat Jalan di 'shipment'; pesanan 'baru' memakai 'items'.
|
| shipments : Surat Jalan dari DC ke store ('store'), asal pesanan di 'order'.
|         DC mengirim KEMASAN UTUH
|         (Botol, Kantong, Pack, Pcs), jadi 'sent' dan 'received' dihitung
|         dalam kemasan (bilangan bulat), bukan ml / gr. Saat IC mengonfirmasi,
|         stok bertambah received x isi kemasan (satuan terkecil).
|         status: dikirim | menunggu | diterima
|
| mutations : histori mutasi stok cabang (halaman IC, hanya baca).
|         type: masuk (penerimaan) | keluar (penjualan) | waste
|         lines.amount: perubahan stok dalam SATUAN TERKECIL
|         (+ bertambah, - berkurang). Penjualan digabung per menu per hari:
|         ref berisi total porsi, amount berisi total bahan hari itu.
|
| menus : menu kasir beserta resep (SOP). Setiap menu terjual, bahan di
|         'recipe' berkurang sesuai jumlahnya. Key recipe = key di 'items',
|         jumlah dalam satuan terkecil bahan itu.
|   category : Kopi | Non-Kopi | Snack | Makanan Berat (tab di halaman Kasir)
|   emoji    : ikon kartu menu di halaman Kasir
*/

return [

    'items' => [

        'arabica-beans' => [
            'name' => 'Arabica Beans', 'category' => 'Bahan Baku',
            'pack' => 'Kantong', 'size' => 1000, 'unit' => 'gr',
            'min' => 10000, 'price' => 180000,
        ],

        'robusta-beans' => [
            'name' => 'Robusta Beans', 'category' => 'Bahan Baku',
            'pack' => 'Kantong', 'size' => 1000, 'unit' => 'gr',
            'min' => 8000, 'price' => 120000,
        ],

        'gula-cair' => [
            'name' => 'Gula Cair', 'category' => 'Bahan Baku',
            'pack' => 'Botol', 'size' => 1000, 'unit' => 'ml',
            'min' => 5000, 'price' => 45000,
        ],

        'bubuk-matcha' => [
            'name' => 'Bubuk Matcha', 'category' => 'Bahan Baku',
            'pack' => 'Pack', 'size' => 500, 'unit' => 'gr',
            'min' => 1000, 'price' => 250000,
        ],

        'bubuk-cokelat' => [
            'name' => 'Bubuk Cokelat', 'category' => 'Bahan Baku',
            'pack' => 'Pack', 'size' => 1000, 'unit' => 'gr',
            'min' => 4000, 'price' => 140000,
        ],

        'fresh-milk' => [
            'name' => 'Fresh Milk', 'category' => 'Susu',
            'pack' => 'Botol', 'size' => 700, 'unit' => 'ml',
            'min' => 7000, 'price' => 28000,
        ],

        'oat-milk' => [
            'name' => 'Oat Milk', 'category' => 'Susu',
            'pack' => 'Karton', 'size' => 1000, 'unit' => 'ml',
            'min' => 6000, 'price' => 38000,
        ],

        'sirup-vanilla' => [
            'name' => 'Sirup Vanilla', 'category' => 'Sirup',
            'pack' => 'Botol', 'size' => 750, 'unit' => 'ml',
            'min' => 6000, 'price' => 42500,
        ],

        'sirup-caramel' => [
            'name' => 'Sirup Caramel', 'category' => 'Sirup',
            'pack' => 'Botol', 'size' => 750, 'unit' => 'ml',
            'min' => 4500, 'price' => 42500,
        ],

        'sirup-hazelnut' => [
            'name' => 'Sirup Hazelnut', 'category' => 'Sirup',
            'pack' => 'Botol', 'size' => 750, 'unit' => 'ml',
            'min' => 3750, 'price' => 42500,
        ],

        'cup-16oz' => [
            'name' => 'Cup 16 oz', 'category' => 'Kemasan',
            'pack' => 'Pcs', 'size' => 1, 'unit' => 'Pcs',
            'min' => 200, 'price' => 800,
        ],

        'tutup-cup' => [
            'name' => 'Tutup Cup', 'category' => 'Kemasan',
            'pack' => 'Pcs', 'size' => 1, 'unit' => 'Pcs',
            'min' => 200, 'price' => 300,
        ],

        // ---- bahan untuk menu makanan ----

        'croissant' => [
            'name' => 'Croissant Frozen', 'category' => 'Makanan',
            'pack' => 'Box', 'size' => 12, 'unit' => 'Pcs',
            'min' => 12, 'price' => 96000,
        ],

        'kentang-beku' => [
            'name' => 'Kentang Beku', 'category' => 'Makanan',
            'pack' => 'Pack', 'size' => 2000, 'unit' => 'gr',
            'min' => 4000, 'price' => 58000,
        ],

        'minyak-goreng' => [
            'name' => 'Minyak Goreng', 'category' => 'Makanan',
            'pack' => 'Jerigen', 'size' => 2000, 'unit' => 'ml',
            'min' => 3000, 'price' => 36000,
        ],

        'roti-tawar' => [
            'name' => 'Roti Tawar', 'category' => 'Makanan',
            'pack' => 'Loaf', 'size' => 10, 'unit' => 'Lembar',
            'min' => 30, 'price' => 15000,
        ],

        'mentega' => [
            'name' => 'Mentega', 'category' => 'Makanan',
            'pack' => 'Pack', 'size' => 500, 'unit' => 'gr',
            'min' => 500, 'price' => 38000,
        ],

        'selai-cokelat' => [
            'name' => 'Selai Cokelat', 'category' => 'Makanan',
            'pack' => 'Pot', 'size' => 1000, 'unit' => 'gr',
            'min' => 1000, 'price' => 65000,
        ],

        'keju-slice' => [
            'name' => 'Keju Slice', 'category' => 'Makanan',
            'pack' => 'Pack', 'size' => 20, 'unit' => 'Lembar',
            'min' => 20, 'price' => 32000,
        ],

        'beras' => [
            'name' => 'Beras', 'category' => 'Makanan',
            'pack' => 'Karung', 'size' => 5000, 'unit' => 'gr',
            'min' => 8000, 'price' => 70000,
        ],

        'telur' => [
            'name' => 'Telur Ayam', 'category' => 'Makanan',
            'pack' => 'Tray', 'size' => 30, 'unit' => 'Pcs',
            'min' => 30, 'price' => 55000,
        ],

        'bumbu-nasgor' => [
            'name' => 'Bumbu Nasi Goreng', 'category' => 'Makanan',
            'pack' => 'Pack', 'size' => 500, 'unit' => 'gr',
            'min' => 500, 'price' => 45000,
        ],

        'mie-instan' => [
            'name' => 'Mie Goreng', 'category' => 'Makanan',
            'pack' => 'Dus', 'size' => 40, 'unit' => 'Pcs',
            'min' => 40, 'price' => 110000,
        ],

        'ayam-fillet' => [
            'name' => 'Ayam Fillet', 'category' => 'Makanan',
            'pack' => 'Pack', 'size' => 1000, 'unit' => 'gr',
            'min' => 2000, 'price' => 48000,
        ],

        'tepung-panir' => [
            'name' => 'Tepung Panir', 'category' => 'Makanan',
            'pack' => 'Pack', 'size' => 1000, 'unit' => 'gr',
            'min' => 1500, 'price' => 22000,
        ],

        'pisang' => [
            'name' => 'Pisang Kepok', 'category' => 'Makanan',
            'pack' => 'Sisir', 'size' => 12, 'unit' => 'Pcs',
            'min' => 12, 'price' => 25000,
        ],

    ],

    'menus' => [

        // ================= KOPI =================

        'espresso' => [
            'name' => 'Espresso', 'category' => 'Kopi', 'emoji' => '☕', 'price' => 15000,
            'recipe' => ['arabica-beans' => 18],
        ],

        'americano' => [
            'name' => 'Americano', 'category' => 'Kopi', 'emoji' => '☕', 'price' => 18000,
            'recipe' => ['arabica-beans' => 18],
        ],

        'caffe-latte' => [
            'name' => 'Caffe Latte', 'category' => 'Kopi', 'emoji' => '🥛', 'price' => 22000,
            'recipe' => [
                'gula-cair' => 40,
                'fresh-milk' => 70,
                'arabica-beans' => 10,
            ],
        ],

        'cappuccino' => [
            'name' => 'Cappuccino', 'category' => 'Kopi', 'emoji' => '☕', 'price' => 22000,
            'recipe' => [
                'arabica-beans' => 18,
                'fresh-milk' => 120,
            ],
        ],

        'caramel-macchiato' => [
            'name' => 'Caramel Macchiato', 'category' => 'Kopi', 'emoji' => '🍮', 'price' => 26000,
            'recipe' => [
                'arabica-beans' => 18,
                'fresh-milk' => 150,
                'sirup-caramel' => 20,
            ],
        ],

        'vanilla-latte' => [
            'name' => 'Vanilla Latte', 'category' => 'Kopi', 'emoji' => '🥛', 'price' => 25000,
            'recipe' => [
                'arabica-beans' => 18,
                'fresh-milk' => 150,
                'sirup-vanilla' => 20,
            ],
        ],

        'hazelnut-latte' => [
            'name' => 'Hazelnut Latte', 'category' => 'Kopi', 'emoji' => '🌰', 'price' => 25000,
            'recipe' => [
                'arabica-beans' => 18,
                'fresh-milk' => 150,
                'sirup-hazelnut' => 20,
            ],
        ],

        'mocha' => [
            'name' => 'Mocha', 'category' => 'Kopi', 'emoji' => '🍫', 'price' => 25000,
            'recipe' => [
                'arabica-beans' => 18,
                'bubuk-cokelat' => 20,
                'fresh-milk' => 150,
            ],
        ],

        'oat-milk-latte' => [
            'name' => 'Oat Milk Latte', 'category' => 'Kopi', 'emoji' => '🌾', 'price' => 28000,
            'recipe' => [
                'arabica-beans' => 18,
                'oat-milk' => 180,
                'gula-cair' => 15,
            ],
        ],

        'es-kopi-susu' => [
            'name' => 'Es Kopi Susu', 'category' => 'Kopi', 'emoji' => '🧋', 'price' => 20000,
            'recipe' => [
                'robusta-beans' => 18,
                'fresh-milk' => 100,
                'gula-cair' => 20,
            ],
        ],

        // ================= NON-KOPI =================

        'chocolate' => [
            'name' => 'Chocolate', 'category' => 'Non-Kopi', 'emoji' => '🍫', 'price' => 20000,
            'recipe' => [
                'bubuk-cokelat' => 25,
                'fresh-milk' => 150,
                'gula-cair' => 20,
            ],
        ],

        'matcha' => [
            'name' => 'Matcha', 'category' => 'Non-Kopi', 'emoji' => '🍵', 'price' => 23000,
            'recipe' => [
                'bubuk-matcha' => 5,
                'fresh-milk' => 150,
                'sirup-vanilla' => 10,
            ],
        ],

        // ================= SNACK =================

        'croissant' => [
            'name' => 'Croissant Butter', 'category' => 'Snack', 'emoji' => '🥐', 'price' => 22000,
            'recipe' => ['croissant' => 1],
        ],

        'french-fries' => [
            'name' => 'French Fries', 'category' => 'Snack', 'emoji' => '🍟', 'price' => 20000,
            'recipe' => [
                'kentang-beku' => 150,
                'minyak-goreng' => 40,
            ],
        ],

        'roti-bakar-cokelat' => [
            'name' => 'Roti Bakar Cokelat', 'category' => 'Snack', 'emoji' => '🍞', 'price' => 18000,
            'recipe' => [
                'roti-tawar' => 2,
                'mentega' => 10,
                'selai-cokelat' => 30,
            ],
        ],

        'roti-bakar-keju' => [
            'name' => 'Roti Bakar Keju', 'category' => 'Snack', 'emoji' => '🧀', 'price' => 20000,
            'recipe' => [
                'roti-tawar' => 2,
                'mentega' => 10,
                'keju-slice' => 2,
            ],
        ],

        'pisang-goreng-keju' => [
            'name' => 'Pisang Goreng Keju', 'category' => 'Snack', 'emoji' => '🍌', 'price' => 18000,
            'recipe' => [
                'pisang' => 2,
                'tepung-panir' => 40,
                'keju-slice' => 1,
                'minyak-goreng' => 60,
            ],
        ],

        // ================= MAKANAN BERAT =================

        'nasi-goreng-kampung' => [
            'name' => 'Nasi Goreng Kampung', 'category' => 'Makanan Berat', 'emoji' => '🍳', 'price' => 28000,
            'recipe' => [
                'beras' => 90,
                'telur' => 1,
                'minyak-goreng' => 20,
                'bumbu-nasgor' => 15,
            ],
        ],

        'mie-goreng' => [
            'name' => 'Mie Goreng Spesial', 'category' => 'Makanan Berat', 'emoji' => '🍜', 'price' => 22000,
            'recipe' => [
                'mie-instan' => 1,
                'telur' => 1,
                'minyak-goreng' => 15,
            ],
        ],

        'chicken-katsu-rice' => [
            'name' => 'Chicken Katsu Rice', 'category' => 'Makanan Berat', 'emoji' => '🍛', 'price' => 32000,
            'recipe' => [
                'beras' => 90,
                'ayam-fillet' => 120,
                'tepung-panir' => 40,
                'minyak-goreng' => 80,
            ],
        ],

    ],

    'stores' => [
        'malang-1' => ['name' => 'Malang · Store 1', 'cabang' => 'Malang'],
        'malang-2' => ['name' => 'Malang · Store 2', 'cabang' => 'Malang'],
        'malang-3' => ['name' => 'Malang · Store 3', 'cabang' => 'Malang'],
    ],

    'stocks' => [
        'malang-1' => ['arabica-beans' => 24000, 'robusta-beans' => 6000, 'gula-cair' => 12600, 'bubuk-matcha' => 0, 'bubuk-cokelat' => 3200, 'fresh-milk' => 3430, 'oat-milk' => 12000, 'sirup-vanilla' => 3150, 'sirup-caramel' => 6600, 'sirup-hazelnut' => 0, 'cup-16oz' => 150, 'tutup-cup' => 180,
            'croissant' => 30, 'kentang-beku' => 9000, 'minyak-goreng' => 7000, 'roti-tawar' => 60, 'mentega' => 1500, 'selai-cokelat' => 2500, 'keju-slice' => 45, 'beras' => 20000, 'telur' => 60, 'bumbu-nasgor' => 1800, 'mie-instan' => 80, 'ayam-fillet' => 5000, 'tepung-panir' => 3000, 'pisang' => 36],
        'malang-2' => ['arabica-beans' => 15000, 'robusta-beans' => 9500, 'gula-cair' => 8000, 'bubuk-matcha' => 1500, 'bubuk-cokelat' => 5200, 'fresh-milk' => 2100, 'oat-milk' => 7000, 'sirup-vanilla' => 1500, 'sirup-caramel' => 5200, 'sirup-hazelnut' => 4500, 'cup-16oz' => 80, 'tutup-cup' => 450,
            'croissant' => 24, 'kentang-beku' => 6000, 'minyak-goreng' => 5000, 'roti-tawar' => 40, 'mentega' => 900, 'selai-cokelat' => 1800, 'keju-slice' => 30, 'beras' => 15000, 'telur' => 45, 'bumbu-nasgor' => 1200, 'mie-instan' => 60, 'ayam-fillet' => 3500, 'tepung-panir' => 2200, 'pisang' => 24],
        'malang-3' => ['arabica-beans' => 2000, 'robusta-beans' => 11000, 'gula-cair' => 1500, 'bubuk-matcha' => 0, 'bubuk-cokelat' => 6500, 'fresh-milk' => 8400, 'oat-milk' => 6500, 'sirup-vanilla' => 6800, 'sirup-caramel' => 4800, 'sirup-hazelnut' => 3900, 'cup-16oz' => 520, 'tutup-cup' => 60,
            'croissant' => 18, 'kentang-beku' => 5000, 'minyak-goreng' => 4000, 'roti-tawar' => 36, 'mentega' => 800, 'selai-cokelat' => 1500, 'keju-slice' => 25, 'beras' => 12000, 'telur' => 25, 'bumbu-nasgor' => 900, 'mie-instan' => 50, 'ayam-fillet' => 1800, 'tepung-panir' => 2000, 'pisang' => 18],
    ],

    'dc_stock' => ['arabica-beans' => 60, 'robusta-beans' => 50, 'gula-cair' => 40, 'bubuk-matcha' => 30, 'bubuk-cokelat' => 35, 'fresh-milk' => 120, 'oat-milk' => 45, 'sirup-vanilla' => 30, 'sirup-caramel' => 28, 'sirup-hazelnut' => 25, 'cup-16oz' => 5000, 'tutup-cup' => 5000,
        'croissant' => 40, 'kentang-beku' => 60, 'minyak-goreng' => 50, 'roti-tawar' => 80, 'mentega' => 40, 'selai-cokelat' => 30, 'keju-slice' => 50, 'beras' => 60, 'telur' => 40, 'bumbu-nasgor' => 35, 'mie-instan' => 30, 'ayam-fillet' => 45, 'tepung-panir' => 55, 'pisang' => 30],

];
