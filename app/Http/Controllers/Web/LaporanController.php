<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Support\TanggalBisnis;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LaporanController extends Controller
{
    /**
     * Parse + normalize rentang tanggal filter kartu metode pembayaran.
     * Urutan balik (mulai > sampai) ditukar, bukan ditolak.
     */
    private function periodeMetode(Request $request): array
    {
        $mulai = $request->date('tanggal_mulai');
        $akhir = $request->date('tanggal_akhir');
        if ($mulai && $akhir && $mulai->greaterThan($akhir)) {
            [$mulai, $akhir] = [$akhir, $mulai];
        }

        return [$mulai, $akhir];
    }

    /**
     * Query agregat omset per metode pembayaran — dipakai index() dan
     * exportExcel() supaya angka halaman dan angka file tidak pernah beda.
     */
    private function queryOmsetMetode($selectedOutletId, $tanggalMulai, $tanggalAkhir)
    {
        $query = DB::table('v_omset_per_metode_harian');
        if ($tanggalMulai) {
            $query->where('tanggal', '>=', $tanggalMulai->toDateString());
        } else {
            $query->where('tanggal', '>=', DB::raw('DATE_SUB(CURDATE(), INTERVAL 30 DAY)'));
        }
        if ($tanggalAkhir) {
            $query->where('tanggal', '<=', $tanggalAkhir->toDateString());
        }
        if ($selectedOutletId) {
            $query->where('outlet_id', $selectedOutletId);
        }

        return $query->selectRaw('metode_bayar, SUM(total) as total, SUM(jumlah_transaksi) as trx')
            ->groupBy('metode_bayar')
            ->orderByDesc('total');
    }

    public function index(Request $request)
    {
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();
        $selectedOutletId = $request->query('outlet_id');

        // 1. Laba Rugi Bulanan
        //
        // Sumbernya v_laba_rugi_persediaan: sama dengan v_laba_rugi_bulanan,
        // ditambah pembelian_barang & persediaan_akhir. Rumus labanya identik —
        // yang berubah hanya cara membacanya: pembelian bahan menambah stok
        // (aset), sedangkan yang menjadi beban adalah HPP dari bahan yang
        // benar-benar terpakai. Karena itu pembelian tidak dikurangkan dua kali.
        $batasBulan = Carbon::parse(TanggalBisnis::bulan().'-01')
            ->subMonths(11)
            ->format('Y-m');

        $queryLabaRugi = DB::table('v_laba_rugi_persediaan')
            ->where('bulan', '>=', $batasBulan);
        if ($selectedOutletId) {
            $queryLabaRugi->where('outlet_id', $selectedOutletId);
        }
        $labaRugi = $queryLabaRugi->orderByDesc('bulan')->get();

        // 1b. Penyeimbang persediaan.
        //
        // Stok awal bulan berikutnya diambil dari persediaan akhir bulan ini,
        // sehingga bisa diperiksa dengan mata: apakah perubahan persediaan
        // sejalan dengan pembelian yang dicatat?
        $persediaanBulanan = [];
        $hppBulanan = [];
        foreach ($labaRugi as $lr) {
            $bulan = $lr->bulan;

            // v_laba_rugi_bulanan mengembalikan SATU BARIS PER OUTLET per bulan.
            // Tanpa penjumlahan di sini, panel penyeimbang menampilkan bulan
            // yang sama beberapa kali — dan "Semua Outlet (Konsolidasian)"
            // justru menghasilkan baris dobel.
            $persediaanBulanan[$bulan]['akhir'] = ($persediaanBulanan[$bulan]['akhir'] ?? 0)
                + (float) $lr->persediaan_akhir;
            $persediaanBulanan[$bulan]['pembelian'] = ($persediaanBulanan[$bulan]['pembelian'] ?? 0)
                + (float) $lr->pembelian_barang;
            $hppBulanan[$bulan] = ($hppBulanan[$bulan] ?? 0) + (float) $lr->hpp;
        }

        $bulanUrut = array_keys($persediaanBulanan);
        sort($bulanUrut);

        $barisPersediaan = [];
        foreach ($bulanUrut as $i => $bulan) {
            $awal = $i > 0 ? ($persediaanBulanan[$bulanUrut[$i - 1]]['akhir'] ?? 0) : null;
            $akhir = $persediaanBulanan[$bulan]['akhir'] ?? 0;
            $pembelian = $persediaanBulanan[$bulan]['pembelian'] ?? 0;

            $barisPersediaan[] = [
                'bulan' => $bulan,
                'awal' => $awal,
                'pembelian' => $pembelian,
                'akhir' => $akhir,
                'hpp' => $hppBulanan[$bulan] ?? 0,
                // Pemakaian bahan yang tersirat: pembelian dikurangi kenaikan
                // (atau ditambah penurunan) persediaan. Angka ini bisa langsung
                // dibandingkan dengan HPP bulan yang sama.
                'pemakaian' => $awal === null ? null : ($awal + $pembelian - $akhir),
            ];
        }

        $nilaiPersediaanKini = DB::table('v_nilai_persediaan');
        if ($selectedOutletId) {
            $nilaiPersediaanKini->where('outlet_id', $selectedOutletId);
        }
        $nilaiPersediaanKini = (float) $nilaiPersediaanKini->sum('nilai');

        // 2. Omzet Bulanan
        $queryOmsetBulanan = DB::table('v_omset_bulanan')
            ->where('bulan', '>=', $batasBulan);
        if ($selectedOutletId) {
            $queryOmsetBulanan->where('outlet_id', $selectedOutletId);
        }
        $omsetBulanan = $queryOmsetBulanan->orderByDesc('bulan')->get();

        // 3. Omzet per Shift
        $queryOmsetShift = DB::table('v_omset_per_shift')
            ->where('tanggal', '>=', DB::raw('DATE_SUB(CURDATE(), INTERVAL 7 DAY)'));
        if ($selectedOutletId) {
            $queryOmsetShift->where('outlet_id', $selectedOutletId);
        }
        $omsetShift = $queryOmsetShift->orderByDesc('tanggal')->get();

        // 4. Omset per Metode Pembayaran
        //
        // Rentang tanggal bisa diatur owner lewat filter di kartu (tanggal_mulai /
        // tanggal_akhir). Kalau tidak diisi, tetap default 30 hari terakhir.
        [$tanggalMulai, $tanggalAkhir] = $this->periodeMetode($request);
        $omsetMetode = $this->queryOmsetMetode($selectedOutletId, $tanggalMulai, $tanggalAkhir)->get();

        $filterMetode = [
            'aktif' => $tanggalMulai !== null || $tanggalAkhir !== null,
            'mulai' => $tanggalMulai?->toDateString(),
            'akhir' => $tanggalAkhir?->toDateString(),
        ];

        // 5. Produk Terlaris & Margin
        $queryProduk = DB::table('v_produk_terlaris');
        if ($selectedOutletId) {
            $queryProduk->where('outlet_id', $selectedOutletId);
        }
        $produkTerlaris = $queryProduk->selectRaw('nama_produk, SUM(jumlah_terjual) as terjual, SUM(omset) as total_omset, SUM(hpp) as total_hpp, SUM(laba_kotor) as total_laba')
            ->groupBy('nama_produk')
            ->orderByDesc('terjual')
            ->limit(10)
            ->get();

        // 6. Omset Harian (14 Hari Terakhir - LAP-01)
        $queryHarian = DB::table('v_omset_harian')
            ->where('tanggal', '>=', DB::raw('DATE_SUB(CURDATE(), INTERVAL 14 DAY)'));
        if ($selectedOutletId) {
            $queryHarian->where('outlet_id', $selectedOutletId);
        }
        $omsetHarian = $queryHarian->orderByDesc('tanggal')->get();

        // 7. Omset Mingguan (8 Minggu Terakhir - LAP-01)
        $queryMingguan = DB::table('v_omset_mingguan');
        if ($selectedOutletId) {
            $queryMingguan->where('outlet_id', $selectedOutletId);
        }
        $omsetMingguan = $queryMingguan->orderByDesc('awal_minggu')->limit(8)->get();

        // 8. Rekonsiliasi Kas Laci Shift (PRD Audit Kasir)
        $queryKasShift = DB::table('v_kas_shift');
        if ($selectedOutletId) {
            $queryKasShift->where('outlet_id', $selectedOutletId);
        }
        $kasShiftLaporan = $queryKasShift->orderByDesc('tanggal')->orderByDesc('id')->limit(20)->get();

        // 9. Ringkasan Eksekutif Finansial (Akumulasi 12 Bulan Terakhir)
        //
        // Rumusnya HARUS sama dengan v_laba_rugi_bulanan supaya kartu ringkasan
        // dan tabel di bawahnya tidak pernah saling bertentangan:
        //   laba_kotor  = pendapatan - potongan_platform - hpp
        //   laba_bersih = laba_kotor - biaya_operasional - gaji
        //
        // Sebelumnya dipakai max(0, pendapatan - hpp). Akibatnya bulan yang
        // rugi tampil "Laba Kotor Rp 0 / Gross Margin 0%" padahal tabel di
        // bawahnya menulis -Rp 10.640.000: laporan keuangan yang menyembunyikan
        // kerugian, persis yang tidak boleh terjadi.
        $totalPendapatan = (float) $labaRugi->sum('pendapatan');
        $totalPotongan = (float) $labaRugi->sum('potongan_platform');
        $totalHpp = (float) $labaRugi->sum('hpp');
        $totalBiaya = (float) $labaRugi->sum('biaya_operasional');
        $totalGaji = (float) $labaRugi->sum('gaji');
        $totalLabaKotor = $totalPendapatan - $totalPotongan - $totalHpp;
        $totalLabaBersih = $totalLabaKotor - $totalBiaya - $totalGaji;
        $marginKotorPersen = $totalPendapatan > 0 ? round(($totalLabaKotor / $totalPendapatan) * 100, 1) : 0;
        $marginBersihPersen = $totalPendapatan > 0 ? round(($totalLabaBersih / $totalPendapatan) * 100, 1) : 0;

        $ringkasanFinansial = [
            'total_pendapatan' => $totalPendapatan,
            'total_potongan' => $totalPotongan,
            'total_hpp' => $totalHpp,
            'total_laba_kotor' => $totalLabaKotor,
            'total_biaya' => $totalBiaya,
            'total_gaji' => $totalGaji,
            'total_laba_bersih' => $totalLabaBersih,
            'margin_kotor_persen' => $marginKotorPersen,
            'margin_bersih_persen' => $marginBersihPersen,
        ];

        // 10. Kesehatan data HPP — laba rugi hanya sejujur harga bahan yang diisi.
        // Bahan berharga 0 dipakai di resep membuat HPP tampak 0 (margin 100%),
        // sedangkan harga yang salah satuan (mis. harga 1 dus dimasukkan sebagai
        // harga 1 pcs) membuat HPP melebihi harga jual. Keduanya dilaporkan di sini
        // supaya owner tahu angka laba belum bisa dipercaya, bukan menebak-nebak.
        $bahanTanpaHarga = DB::table('resep_produk as r')
            ->join('bahan as b', 'b.id_bahan', '=', 'r.bahan_id')
            ->join('produk as p', 'p.id_produk', '=', 'r.produk_id')
            ->where('b.aktif', true)
            ->where('p.aktif', true)
            ->where(fn ($q) => $q->whereNull('b.harga_beli_terakhir')->orWhere('b.harga_beli_terakhir', '<=', 0))
            ->distinct()
            ->count('b.id_bahan');

        $produkHppBermasalah = DB::table('v_hpp_produk')
            ->where('harga_jual', '>', 0)
            ->where('hpp', '>', 0)
            ->whereColumn('hpp', '>=', 'harga_jual')
            ->orderByDesc('hpp')
            ->get(['produk_id', 'nama', 'harga_jual', 'hpp', 'margin_persen']);

        $kesehatanHpp = [
            'bahan_tanpa_harga' => $bahanTanpaHarga,
            'produk_hpp_bermasalah' => $produkHppBermasalah,
            'hpp_terpakai' => (float) $labaRugi->sum('hpp'),
        ];

        return view('laporan.index', compact(
            'outlets',
            'selectedOutletId',
            'labaRugi',
            'omsetBulanan',
            'omsetShift',
            'omsetMetode',
            'filterMetode',
            'produkTerlaris',
            'omsetHarian',
            'omsetMingguan',
            'kasShiftLaporan',
            'ringkasanFinansial',
            'kesehatanHpp',
            'barisPersediaan',
            'nilaiPersediaanKini'
        ));
    }

    public function exportCsv(Request $request)
    {
        $type = $request->query('type', 'laba_rugi');
        $selectedOutletId = $request->query('outlet_id');

        $filename = "laporan_{$type}_".date('Y_m_d').'.csv';

        $headers = [
            'Content-type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=$filename",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($type, $selectedOutletId) {
            $handle = fopen('php://output', 'w');

            if ($type === 'laba_rugi') {
                fputcsv($handle, ['LAPORAN LABA / RUGI BULANAN - BANG AMIR KEBAB']);
                fputcsv($handle, ['Tanggal Unduh', date('d/m/Y H:i')]);
                fputcsv($handle, []);
                fputcsv($handle, ['Bulan', 'Pendapatan Bersih', 'Potongan Platform', 'HPP (Bahan Baku)', 'Laba Kotor', 'Margin Kotor %', 'Biaya Operasional', 'Beban Gaji', 'Laba Bersih', 'Net Margin %']);

                $query = DB::table('v_laba_rugi_bulanan');
                if ($selectedOutletId) {
                    $query->where('outlet_id', $selectedOutletId);
                }
                $rows = $query->orderByDesc('bulan')->get();

                foreach ($rows as $r) {
                    // Sama dengan v_laba_rugi_bulanan; tanpa max(0, ...) supaya
                    // bulan yang rugi tetap terbaca rugi di berkas ekspor.
                    $labaKotor = $r->pendapatan - $r->potongan_platform - $r->hpp;
                    $marginKotor = $r->pendapatan > 0 ? round(($labaKotor / $r->pendapatan) * 100, 1) : 0;
                    $marginBersih = $r->pendapatan > 0 ? round(($r->laba_bersih / $r->pendapatan) * 100, 1) : 0;

                    fputcsv($handle, [
                        $r->bulan,
                        $r->pendapatan,
                        $r->potongan_platform,
                        $r->hpp,
                        $labaKotor,
                        $marginKotor.'%',
                        $r->biaya_operasional,
                        $r->gaji,
                        $r->laba_bersih,
                        $marginBersih.'%',
                    ]);
                }
            } elseif ($type === 'kas_shift') {
                fputcsv($handle, ['LAPORAN REKONSILIASI KAS LACI SHIFT - BANG AMIR KEBAB']);
                fputcsv($handle, ['Tanggal Unduh', date('d/m/Y H:i')]);
                fputcsv($handle, []);
                fputcsv($handle, ['Tanggal', 'Outlet', 'Shift', 'Kasir', 'Modal Awal', 'Penjualan Tunai', 'Kas Seharusnya', 'Kas Fisik Laci', 'Selisih', 'Status', 'Catatan']);

                $query = DB::table('v_kas_shift');
                if ($selectedOutletId) {
                    $query->where('outlet_id', $selectedOutletId);
                }
                $rows = $query->orderByDesc('tanggal')->orderByDesc('id')->get();

                foreach ($rows as $r) {
                    fputcsv($handle, [
                        $r->tanggal,
                        $r->outlet,
                        $r->shift,
                        $r->kasir,
                        $r->modal_awal,
                        $r->penjualan_tunai,
                        $r->kas_seharusnya,
                        $r->kas_fisik ?? 0,
                        $r->selisih ?? 0,
                        $r->kas_fisik !== null ? ($r->selisih == 0 ? 'SEIMBANG' : ($r->selisih > 0 ? 'LEBIH' : 'KURANG')) : 'BELUM TUTUP',
                        $r->catatan ?? '-',
                    ]);
                }
            } elseif ($type === 'harian') {
                fputcsv($handle, ['LAPORAN OMSET HARIAN - BANG AMIR KEBAB']);
                fputcsv($handle, ['Tanggal Unduh', date('d/m/Y H:i')]);
                fputcsv($handle, []);
                fputcsv($handle, ['Tanggal', 'Jumlah Transaksi', 'Subtotal', 'Diskon', 'Pajak', 'Omset Bersih', 'Rata-rata Transaksi']);

                $query = DB::table('v_omset_harian');
                if ($selectedOutletId) {
                    $query->where('outlet_id', $selectedOutletId);
                }
                $rows = $query->orderByDesc('tanggal')->get();

                foreach ($rows as $r) {
                    fputcsv($handle, [
                        $r->tanggal,
                        $r->jumlah_transaksi,
                        $r->subtotal,
                        $r->diskon,
                        $r->pajak,
                        $r->omset,
                        $r->rata_rata_transaksi,
                    ]);
                }
            } else {
                fputcsv($handle, ['LAPORAN OMSET BULANAN - BANG AMIR KEBAB']);
                fputcsv($handle, ['Tanggal Unduh', date('d/m/Y H:i')]);
                fputcsv($handle, []);
                fputcsv($handle, ['Bulan', 'Jumlah Transaksi', 'Diskon Diberikan', 'Total Omset Bersih']);

                $query = DB::table('v_omset_bulanan');
                if ($selectedOutletId) {
                    $query->where('outlet_id', $selectedOutletId);
                }
                $rows = $query->orderByDesc('bulan')->get();

                foreach ($rows as $r) {
                    fputcsv($handle, [
                        $r->bulan,
                        $r->jumlah_transaksi,
                        $r->diskon,
                        $r->omset,
                    ]);
                }
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Ekspor Excel tanpa dependensi baru: tabel HTML dengan mime
     * application/vnd.ms-excel langsung dibuka oleh Excel/LibreOffice.
     */
    public function exportExcel(Request $request)
    {
        $type = $request->query('type', 'laba_rugi');
        $selectedOutletId = $request->query('outlet_id');

        if ($type === 'metode_pembayaran') {
            // Nama file ikut periode supaya tidak tertukar dengan ekspor lama.
            [$m, $a] = $this->periodeMetode($request);
            $labelPeriode = $m || $a
                ? ($m ? $m->format('d_m_Y') : 'awal').'_sampai_'.($a ? $a->format('d_m_Y') : 'kini')
                : '30_hari_terakhir';
            $filename = "laporan_metode_pembayaran_{$labelPeriode}.xls";
        } else {
            $filename = "laporan_{$type}_".date('Y_m_d').'.xls';
        }

        if ($type === 'metode_pembayaran') {
            [$tanggalMulai, $tanggalAkhir] = $this->periodeMetode($request);
            $rows = $this->queryOmsetMetode($selectedOutletId, $tanggalMulai, $tanggalAkhir)->get();

            $periodeTxt = ($tanggalMulai ? $tanggalMulai->format('d/m/Y') : '30 hari terakhir')
                .' s/d '.($tanggalAkhir ? $tanggalAkhir->format('d/m/Y') : now()->format('d/m/Y'));
            $outletNama = $selectedOutletId
                ? (Outlet::find($selectedOutletId)->nama ?? ('Outlet #'.$selectedOutletId))
                : 'Semua Outlet (Konsolidasian)';

            $html = '<table border="1">'
                .'<tr><td colspan="3"><b>LAPORAN OMSET PER METODE PEMBAYARAN - BANG AMIR KEBAB</b></td></tr>'
                .'<tr><td>Periode</td><td colspan="2">'.e($periodeTxt).'</td></tr>'
                .'<tr><td>Outlet</td><td colspan="2">'.e($outletNama).'</td></tr>'
                .'<tr><td>Dibuat</td><td colspan="2">'.date('d/m/Y H:i').'</td></tr>'
                .'<tr><th>Metode Bayar</th><th>Transaksi</th><th>Total Penerimaan</th></tr>';
            $totalSemua = 0;
            $trxSemua = 0;
            foreach ($rows as $r) {
                $totalSemua += (float) $r->total;
                $trxSemua += (float) $r->trx;
                $html .= '<tr><td>'.e(strtoupper($r->metode_bayar)).'</td>'
                    .'<td>'.(int) $r->trx.'</td>'
                    .'<td>'.(float) $r->total.'</td></tr>';
            }
            $html .= '<tr><td><b>TOTAL</b></td><td><b>'.(int) $trxSemua.'</b></td><td><b>'.(float) $totalSemua.'</b></td></tr>'
                .'</table>';
        } elseif ($type === 'kas_shift') {
            $query = DB::table('v_kas_shift');
            if ($selectedOutletId) {
                $query->where('outlet_id', $selectedOutletId);
            }
            $rows = $query->orderByDesc('tanggal')->orderByDesc('id')->get();
            $html = '<table border="1"><tr><th>Tanggal</th><th>Outlet</th><th>Shift</th><th>Modal Awal</th><th>Tunai</th><th>Seharusnya</th><th>Fisik</th><th>Selisih</th></tr>';
            foreach ($rows as $r) {
                $html .= '<tr><td>'.e($r->tanggal).'</td><td>'.e($r->outlet).'</td><td>'.e($r->shift).'</td>'
                    .'<td>'.(float) $r->modal_awal.'</td><td>'.(float) $r->penjualan_tunai.'</td>'
                    .'<td>'.(float) $r->kas_seharusnya.'</td><td>'.(float) ($r->kas_fisik ?? 0).'</td>'
                    .'<td>'.(float) ($r->selisih ?? 0).'</td></tr>';
            }
            $html .= '</table>';
        } else {
            $query = DB::table('v_laba_rugi_bulanan');
            if ($selectedOutletId) {
                $query->where('outlet_id', $selectedOutletId);
            }
            $rows = $query->orderByDesc('bulan')->get();
            $html = '<table border="1"><tr><th>Bulan</th><th>Pendapatan</th><th>Potongan Platform</th><th>HPP</th><th>Laba Kotor</th><th>Biaya</th><th>Gaji</th><th>Laba Bersih</th></tr>';
            foreach ($rows as $r) {
                $labaKotor = $r->pendapatan - $r->potongan_platform - $r->hpp;
                $html .= '<tr><td>'.e($r->bulan).'</td><td>'.(float) $r->pendapatan.'</td>'
                    .'<td>'.(float) $r->potongan_platform.'</td><td>'.(float) $r->hpp.'</td>'
                    .'<td>'.(float) $labaKotor.'</td><td>'.(float) $r->biaya_operasional.'</td>'
                    .'<td>'.(float) $r->gaji.'</td><td>'.(float) $r->laba_bersih.'</td></tr>';
            }
            $html .= '</table>';
        }

        return response($html, 200, [
            'Content-Type' => 'application/vnd.ms-excel',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ]);
    }
}
