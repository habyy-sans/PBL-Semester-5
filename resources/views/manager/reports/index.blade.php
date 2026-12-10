@extends('layouts.app')

@section('title', 'Laporan Cabang')
@section('description', 'Pantau performa keuangan, penjualan, dan pergerakan stok cabang KopSync.')

@section('content')

@php
    /**
     * Format jumlah bahan berdasarkan kemasan.
     *
     * Contoh:
     * 21826 gr, isi 1000 gr/kemasan => 22 Kantong
     * 400 ml, isi 700 ml/kemasan => 400 ml
     * 700 ml, isi 700 ml/kemasan => 1 Botol
     */
    $formatQty = function (
        $value,
        ?string $satuan = null,
        ?string $namaKemasan = null,
        $isiPerKemasan = 1
    ): string {
        $qty = abs((float) $value);
        $unit = trim((string) $satuan);
        $kemasan = trim((string) $namaKemasan);
        $size = (float) $isiPerKemasan;

        $angka = function (float $number): string {
            return number_format($number, 0, ',', '.');
        };

        // Jika informasi kemasan tidak tersedia,
        // tampilkan jumlah menggunakan satuan dasar.
        if ($size <= 0 || $kemasan === '') {
            return $angka($qty) . ($unit !== '' ? ' ' . $unit : '');
        }

        // Jika belum mencapai satu kemasan,
        // tampilkan jumlah dalam satuan dasar.
        if ($qty < $size) {
            return $angka($qty) . ($unit !== '' ? ' ' . $unit : '');
        }

        // Jumlah kemasan selalu dibulatkan ke atas.
        $jumlahKemasan = (int) ceil(($qty - 0.0000001) / $size);

        return $angka($jumlahKemasan) . ' ' . $kemasan;
    };
@endphp

<div class="dash-wrapper report-page">

    {{-- HEADER PERIODE LAPORAN --}}
    <section class="dash-card report-period-card">
        <div class="dash-card-header">
            <div class="dash-card-title-group">
                <div class="dash-card-icon"><x-icon name="calendar-days" /></div>
                <div>
                    <h3 class="dash-card-title">Periode Laporan</h3>
                    <p class="report-section-desc">
                        Pilih rentang waktu untuk melihat performa cabang.
                    </p>
                    <p class="report-section-desc">
                        Laporan diakses pada:
                        {{ now()->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i:s') }} WIB
                    </p>
                </div>
            </div>

            <a
                class="report-export-btn"
                href="{{ route('manager.report', [
                    'from' => $from,
                    'to' => $to,
                    'export' => 1
                ]) }}"
            >
                <span><x-icon name="download" /></span> Unduh CSV
            </a>
        </div>

        <form
            method="GET"
            action="{{ route('manager.report') }}"
            class="report-filter-form"
        >
            <div class="report-date-field">
                <label for="report-from">Dari tanggal</label>
                <input
                    id="report-from"
                    type="date"
                    name="from"
                    value="{{ $from }}"
                    required
                >
            </div>

            <div class="report-date-separator">—</div>

            <div class="report-date-field">
                <label for="report-to">Sampai tanggal</label>
                <input
                    id="report-to"
                    type="date"
                    name="to"
                    value="{{ $to }}"
                    min="{{ $from }}"
                    required
                >
            </div>

            <button type="submit" class="report-apply-btn">
                Terapkan Filter
            </button>
        </form>
    </section>

    <div class="report-section-desc" style="margin: 12px 0;">
    Catatan: estimasi laba dihitung dari omzet dikurangi HPP bahan terjual
    dan kerugian waste. Biaya operasional seperti gaji, sewa, listrik,
    dan biaya layanan belum diperhitungkan.
    Harga bahan menggunakan harga master yang berlaku saat laporan dibuka.
    </div>

    @if(($totals['hpp_missing_qty'] ?? 0) > 0)
        <div class="page-card section-gap"
            role="alert"
            style="border-left: 4px solid #d97706; padding: 14px 18px;">

            <strong>Perhatian: HPP belum lengkap</strong>

            <p style="margin: 6px 0 0;">
                Terdapat
                {{ number_format($totals['hpp_missing_qty']) }}
                porsi terjual dari varian yang belum memiliki resep.

                HPP untuk porsi tersebut belum dapat dihitung,
                sehingga estimasi laba yang ditampilkan belum mencakup
                seluruh biaya bahan. Lengkapi resep menu sebelum
                menggunakan angka ini untuk evaluasi.
            </p>
        </div>
    @endif

    {{-- KPI SUMMARY --}}
    <section class="report-kpi-row">

        {{-- TOTAL OMZET --}}
        <div class="dash-kpi-card">
            <div class="dash-kpi-top">
                <div class="dash-kpi-label-group">
                    <span class="dash-kpi-icon"><x-icon name="banknote" /></span>
                    <span>Total Omzet</span>
                </div>
                <span class="dash-kpi-link">Revenue</span>
            </div>

            <div class="dash-kpi-bottom">
                <div class="dash-kpi-value">
                    Rp {{ number_format($totals['omzet'], 0, ',', '.') }}
                </div>
                <span class="dash-kpi-subtext">
                    {{ number_format($totals['transactions']) }} transaksi berhasil
                </span>
            </div>
        </div>

        {{-- TOTAL HPP --}}
        <div class="dash-kpi-card">
            <div class="dash-kpi-top">
                <div class="dash-kpi-label-group">
                    <span class="dash-kpi-icon"><x-icon name="package" /></span>
                    <span>Total HPP</span>
                </div>
                <span class="dash-kpi-link">Cost</span>
            </div>

            <div class="dash-kpi-bottom">
                <div class="dash-kpi-value">
                    Rp {{ number_format($totals['hpp'], 0, ',', '.') }}
                </div>
                <span class="dash-kpi-subtext">
                    Estimasi biaya bahan terjual
                </span>
            </div>
        </div>

        {{-- WASTE --}}
        <div class="dash-kpi-card">
            <div class="dash-kpi-top">
                <div class="dash-kpi-label-group">
                    <span class="dash-kpi-icon"><x-icon name="triangle-alert" /></span>
                    <span>Kerugian Waste</span>
                </div>
                <span class="dash-kpi-link">Waste</span>
            </div>

            <div class="dash-kpi-bottom">
                <div class="dash-kpi-value report-danger-value">
                    Rp {{ number_format($totals['waste'], 0, ',', '.') }}
                </div>
                <span class="dash-kpi-badge danger">
                    Biaya bahan terbuang
                </span>
            </div>
        </div>

        {{-- ESTIMASI LABA --}}
        <div class="dash-kpi-card">
            <div class="dash-kpi-top">
                <div class="dash-kpi-label-group">
                    <span class="dash-kpi-icon"><x-icon name="trending-up" /></span>
                    <span>Estimasi Laba</span>
                </div>
                <span class="dash-kpi-link">Profit</span>
            </div>

            <div class="dash-kpi-bottom">
                <div class="dash-kpi-value">
                    Rp {{ number_format($totals['laba'], 0, ',', '.') }}
                </div>
                <span class="dash-kpi-badge positive">
                    Margin {{ number_format($totals['margin'], 1, ',', '.') }}%
                </span>
            </div>
        </div>

    </section>


    {{-- LABA RUGI HARIAN --}}
    <section class="dash-card report-section-card">

        <div class="dash-card-header">
            <div class="dash-card-title-group">
                <div class="dash-card-icon"><x-icon name="chart-column" /></div>
                <div>
                    <h3 class="dash-card-title">Estimasi Laba Rugi Harian</h3>
                    <p class="report-section-desc">
                        Ringkasan omzet, HPP, waste, dan estimasi laba setiap hari.
                    </p>
                </div>
            </div>

            <span class="report-section-count">
                {{ $dailyRows->total() }} Hari
            </span>
        </div>

        <div class="dash-table-wrap">
            <table class="dash-table report-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th class="text-right">Transaksi</th>
                        <th class="text-right">Omzet</th>
                        <th class="text-right">HPP</th>
                        <th class="text-right">Waste</th>
                        <th class="text-right">Estimasi Laba</th>
                        <th class="text-right">Margin</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse($dailyRows as $row)
                        <tr>
                            <td>
                                <strong>
                                    {{ \Illuminate\Support\Carbon::parse($row['date'])->translatedFormat('d M Y') }}
                                </strong>
                            </td>

                            <td class="text-right">
                                {{ number_format($row['count']) }}
                            </td>

                            <td class="text-right">
                                Rp {{ number_format($row['omzet'], 0, ',', '.') }}
                            </td>

                            <td class="text-right">
                                Rp {{ number_format($row['hpp'], 0, ',', '.') }}
                            </td>

                            <td class="text-right report-danger-text">
                                Rp {{ number_format($row['waste'], 0, ',', '.') }}
                            </td>

                            <td class="text-right">
                                <strong>
                                    Rp {{ number_format($row['laba'], 0, ',', '.') }}
                                </strong>
                            </td>

                            <td class="text-right">
                                {{ number_format($row['margin'], 1, ',', '.') }}%
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="report-empty-cell">
                                <div class="report-empty-state">
                                    <span><x-icon name="chart-column" /></span>
                                    <strong>Belum ada data laporan</strong>
                                    <p>
                                        Tidak ditemukan transaksi atau waste
                                        pada periode yang dipilih.
                                    </p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="report-table-footer">
            <span>
                Menampilkan {{ $dailyRows->firstItem() ?? 0 }}–{{ $dailyRows->lastItem() ?? 0 }}
                dari {{ $dailyRows->total() }} hari
            </span>

            {{ $dailyRows->links() }}
        </div>

    </section>


    {{-- MUTASI STOK --}}
    <section class="dash-card report-section-card">

        <div class="dash-card-header">
            <div class="dash-card-title-group">
                <div class="dash-card-icon"><x-icon name="package" /></div>
                <div>
                    <h3 class="dash-card-title">Mutasi Stok per Bahan</h3>
                    <p class="report-section-desc">
                        Pergerakan stok masuk, keluar, waste, dan stok cabang saat ini.
                    </p>
                </div>
            </div>

            <span class="report-section-count">
                {{ $stockRows->total() }} Bahan
            </span>
        </div>

        <div class="dash-table-wrap">
            <table class="dash-table report-table">
                <thead>
                    <tr>
                        <th>Bahan Baku</th>
                        <th class="text-right">Stok Masuk</th>
                        <th class="text-right">Stok Keluar</th>
                        <th class="text-right">Waste</th>
                        <th class="text-right">Stok Saat Ini</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse($stockRows as $row)
                        <tr>
                            <td>
                                <strong>{{ $row['name'] }}</strong>
                            </td>

                            <td class="text-right">
                                {{ $formatQty($row['masuk'], $row['satuan'] ?? '', $row['nama_kemasan'] ?? '', $row['isi_per_kemasan'] ?? 1) }}
                            </td>

                            <td class="text-right">
                                {{ $formatQty($row['keluar'], $row['satuan'] ?? '', $row['nama_kemasan'] ?? '', $row['isi_per_kemasan'] ?? 1) }}
                            </td>

                            <td class="text-right report-danger-text">
                                {{ $formatQty($row['waste'], $row['satuan'] ?? '', $row['nama_kemasan'] ?? '', $row['isi_per_kemasan'] ?? 1) }}
                            </td>

                            <td class="text-right">
                                <strong>
                                    {{ $formatQty($row['stok_saat_ini'], $row['satuan'] ?? '', $row['nama_kemasan'] ?? '', $row['isi_per_kemasan'] ?? 1) }}
                                </strong>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="report-empty-cell">
                                <div class="report-empty-state">
                                    <span><x-icon name="package" /></span>
                                    <strong>Belum ada data mutasi stok</strong>
                                    <p>
                                        Tidak ditemukan pergerakan stok pada periode ini.
                                    </p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="report-table-footer">
            <span>
                Menampilkan {{ $stockRows->firstItem() ?? 0 }}–{{ $stockRows->lastItem() ?? 0 }}
                dari {{ $stockRows->total() }} bahan
            </span>

            {{ $stockRows->links() }}
        </div>

    </section>


    {{-- PENJUALAN PER MENU --}}
    <section class="dash-card report-section-card">

        <div class="dash-card-header">
            <div class="dash-card-title-group">
                <div class="dash-card-icon"><x-icon name="target" /></div>
                <div>
                    <h3 class="dash-card-title">Penjualan per Menu</h3>
                    <p class="report-section-desc">
                        Performa penjualan menu berdasarkan jumlah unit terjual.
                    </p>
                </div>
            </div>

            <span class="report-section-count">
                {{ $menuRows->total() }} Menu
            </span>
        </div>

        <div class="dash-table-wrap">
            <table class="dash-table report-table">
                <thead>
                    <tr>
                        <th>Nama Menu</th>
                        <th class="text-right">Terjual</th>
                        <th class="text-right">Omzet</th>
                        <th class="text-right">HPP</th>
                        <th class="text-right">Laba Kotor</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse($menuRows as $row)
                        <tr>
                            <td>
                                <strong>{{ $row['name'] }}</strong>
                            </td>

                            <td class="text-right">
                                {{ number_format($row['qty']) }} porsi

                                @if(($row['hpp_missing_qty'] ?? 0) > 0)
                                    <div class="report-danger-text" style="font-size:11px;">
                                        HPP belum tersedia untuk
                                        {{ number_format($row['hpp_missing_qty']) }} porsi
                                    </div>
                                @endif
                            </td>

                            <td class="text-right">
                                Rp {{ number_format($row['omzet'], 0, ',', '.') }}
                            </td>

                            <td class="text-right">
                                Rp {{ number_format($row['hpp'], 0, ',', '.') }}
                            </td>

                            <td class="text-right">
                                <strong>
                                    Rp {{ number_format($row['laba'], 0, ',', '.') }}
                                </strong>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="report-empty-cell">
                                <div class="report-empty-state">
                                    <span><x-icon name="target" /></span>
                                    <strong>Belum ada data penjualan menu</strong>
                                    <p>
                                        Tidak ditemukan penjualan menu pada periode ini.
                                    </p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="report-table-footer">
            <span>
                Menampilkan {{ $menuRows->firstItem() ?? 0 }}–{{ $menuRows->lastItem() ?? 0 }}
                dari {{ $menuRows->total() }} menu
            </span>

            {{ $menuRows->links() }}
        </div>

    </section>


    {{-- CATATAN LAPORAN --}}
    <div class="report-disclaimer">
        <span><x-icon name="info" /></span>
        <p>
            HPP dan estimasi laba dihitung berdasarkan harga bahan baku
            serta resep yang tersedia saat laporan diakses. Nilai ini
            merupakan estimasi, bukan laporan akuntansi historis.
        </p>
    </div>

</div>

@endsection