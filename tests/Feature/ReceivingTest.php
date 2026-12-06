<?php

namespace Tests\Feature;

use App\Models\BahanBaku;
use App\Models\Cabang;
use App\Models\Dc;
use App\Models\DetailDraftInstruksi;
use App\Models\DetailSuratJalan;
use App\Models\DraftInstruksi;
use App\Models\KonfirmasiPenerimaan;
use App\Models\Pengguna;
use App\Models\StockMovement;
use App\Models\StokCabang;
use App\Models\StokDc;
use App\Models\SuratJalan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReceivingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cabang::query()->firstOrCreate(
            ['cabang_id' => 1],
            ['nama_cabang' => 'Store 1', 'alamat' => 'Alamat']
        );
        Cabang::query()->firstOrCreate(
            ['cabang_id' => 2],
            ['nama_cabang' => 'Store 2', 'alamat' => 'Alamat']
        );
        Dc::query()->firstOrCreate(
            ['dc_id' => 1],
            ['nama_dc' => 'Distribution Center', 'alamat' => 'Alamat']
        );
    }

    private function makeUser(array $overrides = []): Pengguna
    {
        return Pengguna::query()->create(array_merge([
            'nama_lengkap' => 'Budi Santoso',
            'username' => 'budi.ic1',
            'email' => 'budi.ic1@kopsync.id',
            'password_hash' => Hash::make('password123'),
            'role' => config('menu.roles.ic.db'),
            'cabang_id' => 1,
            'status' => 'aktif',
        ], $overrides));
    }

    private function makeBahan(float $isiPerKemasan = 700): BahanBaku
    {
        return BahanBaku::query()->create([
            'nama_bahan' => 'Susu UHT',
            'satuan' => 'ml',
            'nama_kemasan' => 'Kotak',
            'isi_per_kemasan' => $isiPerKemasan,
            'harga_beli' => 15000,
            'kategori' => 'minuman',
        ]);
    }

    /**
     * @param  array<int, int>  $qtyPerBahan  [bahan_id => qty_dikirim]
     */
    private function makeSuratJalan(string $status, array $qtyPerBahan, int $cabangId = 1): SuratJalan
    {
        $sj = SuratJalan::query()->create([
            'cabang_id' => $cabangId,
            'dc_id' => 1,
            'diterbitkan_oleh' => null,
            'tanggal_kirim' => now(),
            'status' => $status,
        ]);

        foreach ($qtyPerBahan as $bahanId => $qty) {
            DetailSuratJalan::query()->create([
                'surat_jalan_id' => $sj->surat_jalan_id,
                'bahan_id' => $bahanId,
                'qty_dikirim' => $qty,
                'qty_diterima' => null,
            ]);
        }

        return $sj;
    }

    private function makeStok(int $bahanId, float $jumlah, int $cabangId = 1): StokCabang
    {
        return StokCabang::query()->create([
            'cabang_id' => $cabangId,
            'bahan_id' => $bahanId,
            'jumlah_stok' => $jumlah,
            'stok_minimum' => 10,
        ]);
    }

    /* =========================================================
       ALUR BERHASIL
    ========================================================= */

    public function test_full_receiving_is_confirmed_and_stock_increases(): void
    {
        $user = $this->makeUser();
        $bahanA = $this->makeBahan(700);
        $bahanB = $this->makeBahan(1);
        $sj = $this->makeSuratJalan('dikirim', [
            $bahanA->bahan_id => 7000,
            $bahanB->bahan_id => 50,
        ]);
        $this->makeStok($bahanA->bahan_id, 5);
        $this->makeStok($bahanB->bahan_id, 20);

        $response = $this->actingAs($user)->postJson(
            route('ic.receiving.confirm', $sj->surat_jalan_id),
            [
                'items' => [
                    ['bahan_id' => $bahanA->bahan_id, 'qty_diterima' => 7000, 'catatan' => null],
                    ['bahan_id' => $bahanB->bahan_id, 'qty_diterima' => 50, 'catatan' => null],
                ],
            ]
        );

        $response->assertOk()
            ->assertJsonPath('status', 'diterima')
            ->assertJsonPath('surat_jalan_id', $sj->surat_jalan_id);

        $this->assertSame('selesai', $sj->fresh()->status);

        $konfirmasi = KonfirmasiPenerimaan::query()
            ->where('surat_jalan_id', $sj->surat_jalan_id)
            ->first();
        $this->assertNotNull($konfirmasi);
        $this->assertSame($user->user_id, $konfirmasi->kepala_shift_id);
        $this->assertSame('baik', $konfirmasi->kondisi);

        // qty_diterima tersimpan per detail dalam satuan dasar.
        $this->assertEquals(7000, (float) DetailSuratJalan::query()
            ->where('surat_jalan_id', $sj->surat_jalan_id)
            ->where('bahan_id', $bahanA->bahan_id)
            ->value('qty_diterima'));

        // Stok bertambah langsung sebesar qty satuan dasar yang diterima.
        $this->assertEquals(5 + 7000, (float) StokCabang::query()
            ->where('cabang_id', 1)
            ->where('bahan_id', $bahanA->bahan_id)
            ->value('jumlah_stok'));
        $this->assertEquals(20 + 50, (float) StokCabang::query()
            ->where('cabang_id', 1)
            ->where('bahan_id', $bahanB->bahan_id)
            ->value('jumlah_stok'));

        // Mutasi stok tercatat dan menunjuk surat jalan.
        $this->assertDatabaseHas('stock_movements', [
            'bahan_id' => $bahanA->bahan_id,
            'cabang_id' => 1,
            'dc_id' => null,
            'jenis_mutasi' => 'penerimaan_cabang',
            'referensi_id' => $sj->surat_jalan_id,
        ]);
        $this->assertSame(2, StockMovement::query()
            ->where('jenis_mutasi', 'penerimaan_cabang')
            ->where('referensi_id', $sj->surat_jalan_id)
            ->count());
    }

    public function test_receiving_with_shortage_is_confirmed_with_note(): void
    {
        $user = $this->makeUser();
        $bahan = $this->makeBahan(700);
        $sj = $this->makeSuratJalan('dikirim', [$bahan->bahan_id => 7000]);
        $this->makeStok($bahan->bahan_id, 0);

        $this->actingAs($user)->postJson(
            route('ic.receiving.confirm', $sj->surat_jalan_id),
            [
                'items' => [
                    ['bahan_id' => $bahan->bahan_id, 'qty_diterima' => 5600, 'catatan' => '2 kotak rusak'],
                ],
            ]
        )->assertOk();

        $this->assertSame('selesai', $sj->fresh()->status);
        $this->assertEquals(5600, (float) StokCabang::query()
            ->where('bahan_id', $bahan->bahan_id)
            ->value('jumlah_stok'));
        $this->assertStringContainsString(
            '2 kotak rusak',
            KonfirmasiPenerimaan::query()->where('surat_jalan_id', $sj->surat_jalan_id)->value('kondisi')
        );
    }

    /* =========================================================
       KASUS PENOLAKAN
    ========================================================= */

    public function test_confirm_rejects_surat_jalan_not_yet_dikirim(): void
    {
        $user = $this->makeUser();
        $bahan = $this->makeBahan(700);
        $sj = $this->makeSuratJalan('disiapkan', [$bahan->bahan_id => 10]);
        $this->makeStok($bahan->bahan_id, 5);

        $this->actingAs($user)->postJson(
            route('ic.receiving.confirm', $sj->surat_jalan_id),
            [
                'items' => [
                    ['bahan_id' => $bahan->bahan_id, 'qty_diterima' => 10],
                ],
            ]
        )->assertStatus(422);

        $this->assertSame('disiapkan', $sj->fresh()->status);
        $this->assertDatabaseMissing('konfirmasi_penerimaan', ['surat_jalan_id' => $sj->surat_jalan_id]);
        $this->assertEquals(5, (float) StokCabang::query()->where('bahan_id', $bahan->bahan_id)->value('jumlah_stok'));
    }

    public function test_confirm_rejects_partial_items(): void
    {
        $user = $this->makeUser();
        $bahanA = $this->makeBahan(700);
        $bahanB = $this->makeBahan(1);
        $sj = $this->makeSuratJalan('dikirim', [
            $bahanA->bahan_id => 10,
            $bahanB->bahan_id => 50,
        ]);
        $this->makeStok($bahanA->bahan_id, 0);
        $this->makeStok($bahanB->bahan_id, 0);

        $this->actingAs($user)->postJson(
            route('ic.receiving.confirm', $sj->surat_jalan_id),
            [
                'items' => [
                    ['bahan_id' => $bahanA->bahan_id, 'qty_diterima' => 10],
                ],
            ]
        )->assertStatus(422);

        $this->assertSame('dikirim', $sj->fresh()->status);
        $this->assertDatabaseMissing('konfirmasi_penerimaan', ['surat_jalan_id' => $sj->surat_jalan_id]);
        $this->assertEquals(0, (float) StokCabang::query()->where('bahan_id', $bahanA->bahan_id)->value('jumlah_stok'));
        $this->assertNull(DetailSuratJalan::query()
            ->where('surat_jalan_id', $sj->surat_jalan_id)
            ->where('bahan_id', $bahanA->bahan_id)
            ->value('qty_diterima'));
    }

    public function test_confirm_rejects_duplicate_items(): void
    {
        $user = $this->makeUser();
        $bahan = $this->makeBahan(700);
        $sj = $this->makeSuratJalan('dikirim', [$bahan->bahan_id => 10]);
        $this->makeStok($bahan->bahan_id, 0);

        $this->actingAs($user)->postJson(
            route('ic.receiving.confirm', $sj->surat_jalan_id),
            [
                'items' => [
                    ['bahan_id' => $bahan->bahan_id, 'qty_diterima' => 6],
                    ['bahan_id' => $bahan->bahan_id, 'qty_diterima' => 4],
                ],
            ]
        )->assertStatus(422);

        $this->assertSame('dikirim', $sj->fresh()->status);
        $this->assertDatabaseMissing('konfirmasi_penerimaan', ['surat_jalan_id' => $sj->surat_jalan_id]);
        $this->assertEquals(0, (float) StokCabang::query()->where('bahan_id', $bahan->bahan_id)->value('jumlah_stok'));
        $this->assertDatabaseMissing('stock_movements', ['referensi_id' => $sj->surat_jalan_id]);
    }

    public function test_confirm_rejects_qty_received_exceeding_qty_shipped(): void
    {
        $user = $this->makeUser();
        $bahan = $this->makeBahan(700);
        $sj = $this->makeSuratJalan('dikirim', [$bahan->bahan_id => 10]);
        $this->makeStok($bahan->bahan_id, 0);

        $this->actingAs($user)->postJson(
            route('ic.receiving.confirm', $sj->surat_jalan_id),
            [
                'items' => [
                    ['bahan_id' => $bahan->bahan_id, 'qty_diterima' => 11],
                ],
            ]
        )->assertStatus(422);

        $this->assertSame('dikirim', $sj->fresh()->status);
        $this->assertDatabaseMissing('konfirmasi_penerimaan', ['surat_jalan_id' => $sj->surat_jalan_id]);
        $this->assertNull(DetailSuratJalan::query()
            ->where('surat_jalan_id', $sj->surat_jalan_id)
            ->where('bahan_id', $bahan->bahan_id)
            ->value('qty_diterima'));
        $this->assertEquals(0, (float) StokCabang::query()->where('bahan_id', $bahan->bahan_id)->value('jumlah_stok'));
    }

    public function test_confirm_rejects_items_not_on_surat_jalan(): void
    {
        $user = $this->makeUser();
        $bahan = $this->makeBahan(700);
        $lain = $this->makeBahan(1);
        $sj = $this->makeSuratJalan('dikirim', [$bahan->bahan_id => 10]);
        $this->makeStok($bahan->bahan_id, 0);
        $this->makeStok($lain->bahan_id, 0);

        $this->actingAs($user)->postJson(
            route('ic.receiving.confirm', $sj->surat_jalan_id),
            [
                'items' => [
                    ['bahan_id' => $bahan->bahan_id, 'qty_diterima' => 10],
                    ['bahan_id' => $lain->bahan_id, 'qty_diterima' => 5],
                ],
            ]
        )->assertStatus(422);

        $this->assertSame('dikirim', $sj->fresh()->status);
        $this->assertDatabaseMissing('konfirmasi_penerimaan', ['surat_jalan_id' => $sj->surat_jalan_id]);
    }

    public function test_confirm_cannot_run_twice(): void
    {
        $user = $this->makeUser();
        $bahan = $this->makeBahan(700);
        $sj = $this->makeSuratJalan('dikirim', [$bahan->bahan_id => 7000]);
        $this->makeStok($bahan->bahan_id, 0);

        $payload = [
            'items' => [
                ['bahan_id' => $bahan->bahan_id, 'qty_diterima' => 7000],
            ],
        ];

        $this->actingAs($user)
            ->postJson(route('ic.receiving.confirm', $sj->surat_jalan_id), $payload)
            ->assertOk();

        $this->actingAs($user)
            ->postJson(route('ic.receiving.confirm', $sj->surat_jalan_id), $payload)
            ->assertStatus(422);

        // Stok hanya bertambah satu kali sebesar satuan dasar.
        $this->assertEquals(7000, (float) StokCabang::query()
            ->where('bahan_id', $bahan->bahan_id)
            ->value('jumlah_stok'));
        $this->assertSame(1, StockMovement::query()->where('referensi_id', $sj->surat_jalan_id)->count());
    }

    public function test_confirm_rejects_surat_jalan_of_other_branch(): void
    {
        $user = $this->makeUser(['cabang_id' => 1]);
        $bahan = $this->makeBahan(700);
        $sj = $this->makeSuratJalan('dikirim', [$bahan->bahan_id => 7000], cabangId: 2);

        $this->actingAs($user)->postJson(
            route('ic.receiving.confirm', $sj->surat_jalan_id),
            [
                'items' => [
                    ['bahan_id' => $bahan->bahan_id, 'qty_diterima' => 7000],
                ],
            ]
        )->assertNotFound();

        $this->assertDatabaseMissing('konfirmasi_penerimaan', ['surat_jalan_id' => $sj->surat_jalan_id]);
    }

    public function test_end_to_end_restock_shipment_and_receiving_updates_stock_and_draft_lifecycle(): void
    {
        $manager = $this->makeUser([
            'username' => 'mgr.e2e',
            'email' => 'mgr.e2e@kopsync.id',
            'role' => config('menu.roles.manager.db'),
            'cabang_id' => 1,
        ]);
        $dcUser = $this->makeUser([
            'username' => 'dc.e2e',
            'email' => 'dc.e2e@kopsync.id',
            'role' => config('menu.roles.dc.db'),
            'cabang_id' => null,
            'dc_id' => 1,
        ]);
        $icUser = $this->makeUser([
            'username' => 'ic.e2e',
            'email' => 'ic.e2e@kopsync.id',
            'role' => config('menu.roles.ic.db'),
            'cabang_id' => 1,
        ]);

        $bahan = $this->makeBahan(1000);
        $this->makeStok($bahan->bahan_id, 100);
        StokDc::query()->create([
            'dc_id' => 1,
            'bahan_id' => $bahan->bahan_id,
            'jumlah_stok' => 5000,
            'stok_minimum' => 500,
        ]);

        $approveResponse = $this->actingAs($manager)->postJson(route('manager.restock.approve'), [
            'asal' => 'manual',
            'items' => [
                ['bahan_id' => $bahan->bahan_id, 'qty_diminta' => 2000],
            ],
        ]);
        $approveResponse->assertOk();
        $draftId = (int) $approveResponse->json('draft_id');
        $detailDraftId = (int) DetailDraftInstruksi::query()
            ->where('draft_id', $draftId)
            ->value('detail_draft_id');

        $shipResponse = $this->actingAs($dcUser)->postJson(route('dc.shipment.store'), [
            'draft_id' => $draftId,
            'items' => [
                ['detail_draft_id' => $detailDraftId, 'bahan_id' => $bahan->bahan_id, 'qty_dikirim' => 2000],
            ],
        ]);
        $shipResponse->assertStatus(201)->assertJsonPath('draft_status', 'diproses');
        $sjId = (int) $shipResponse->json('surat_jalan_id');
        $this->assertSame('diproses', DraftInstruksi::query()->findOrFail($draftId)->status);
        $this->assertEquals(3000.0, (float) StokDc::query()->where('dc_id', 1)->where('bahan_id', $bahan->bahan_id)->value('jumlah_stok'));

        $this->actingAs($dcUser)->postJson(route('dc.shipment.kirim', $sjId))->assertOk();

        $this->actingAs($icUser)->postJson(route('ic.receiving.confirm', $sjId), [
            'items' => [
                ['bahan_id' => $bahan->bahan_id, 'qty_diterima' => 2000],
            ],
        ])->assertOk();

        $this->assertSame('selesai', DraftInstruksi::query()->findOrFail($draftId)->status);
        $this->assertEquals(2100.0, (float) StokCabang::query()->where('cabang_id', 1)->where('bahan_id', $bahan->bahan_id)->value('jumlah_stok'));
    }

    public function test_partial_shipment_keeps_draft_diproses_until_all_shipments_are_confirmed(): void
    {
        $manager = $this->makeUser([
            'username' => 'mgr.partial',
            'email' => 'mgr.partial@kopsync.id',
            'role' => config('menu.roles.manager.db'),
            'cabang_id' => 1,
        ]);
        $dcUser = $this->makeUser([
            'username' => 'dc.partial',
            'email' => 'dc.partial@kopsync.id',
            'role' => config('menu.roles.dc.db'),
            'cabang_id' => null,
            'dc_id' => 1,
        ]);
        $icUser = $this->makeUser([
            'username' => 'ic.partial',
            'email' => 'ic.partial@kopsync.id',
            'role' => config('menu.roles.ic.db'),
            'cabang_id' => 1,
        ]);

        $bahan = $this->makeBahan(1000);
        $this->makeStok($bahan->bahan_id, 0);
        StokDc::query()->create([
            'dc_id' => 1,
            'bahan_id' => $bahan->bahan_id,
            'jumlah_stok' => 5000,
            'stok_minimum' => 500,
        ]);

        $draft = DraftInstruksi::query()->create([
            'cabang_id' => 1,
            'dibuat_oleh' => $manager->user_id,
            'asal' => 'manual',
            'status' => 'disetujui',
            'dibuat_pada' => now(),
        ]);
        $detailDraft = DetailDraftInstruksi::query()->create([
            'draft_id' => $draft->draft_id,
            'bahan_id' => $bahan->bahan_id,
            'qty_diminta' => 2000,
        ]);

        $sj1Resp = $this->actingAs($dcUser)->postJson(route('dc.shipment.store'), [
            'draft_id' => $draft->draft_id,
            'catatan' => 'Tahap 1',
            'items' => [
                ['detail_draft_id' => $detailDraft->detail_draft_id, 'bahan_id' => $bahan->bahan_id, 'qty_dikirim' => 1000],
            ],
        ])->assertStatus(201);
        $sj1Id = (int) $sj1Resp->json('surat_jalan_id');

        $this->actingAs($dcUser)->postJson(route('dc.shipment.kirim', $sj1Id))->assertOk();
        $this->actingAs($icUser)->postJson(route('ic.receiving.confirm', $sj1Id), [
            'items' => [['bahan_id' => $bahan->bahan_id, 'qty_diterima' => 1000]],
        ])->assertOk();

        // Tahap 1 selesai diterima, tapi sisa 1000 belum dikirim -> draft harus tetap diproses.
        $this->assertSame('diproses', $draft->fresh()->status);

        $sj2Resp = $this->actingAs($dcUser)->postJson(route('dc.shipment.store'), [
            'draft_id' => $draft->draft_id,
            'items' => [
                ['detail_draft_id' => $detailDraft->detail_draft_id, 'bahan_id' => $bahan->bahan_id, 'qty_dikirim' => 1000],
            ],
        ])->assertStatus(201);
        $sj2Id = (int) $sj2Resp->json('surat_jalan_id');

        $this->actingAs($dcUser)->postJson(route('dc.shipment.kirim', $sj2Id))->assertOk();
        $this->actingAs($icUser)->postJson(route('ic.receiving.confirm', $sj2Id), [
            'items' => [['bahan_id' => $bahan->bahan_id, 'qty_diterima' => 1000]],
        ])->assertOk();

        $this->assertSame('selesai', $draft->fresh()->status);
        $this->assertEquals(2000.0, (float) StokCabang::query()->where('cabang_id', 1)->where('bahan_id', $bahan->bahan_id)->value('jumlah_stok'));
    }
}
