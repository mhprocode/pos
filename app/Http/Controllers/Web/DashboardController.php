<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\JadwalKaryawan;
use App\Models\Outlet;
use App\Models\Pesanan;
use App\Support\TanggalBisnis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();

        // Tentukan outlet yang aktif difilter
        $requestedOutletId = $request->query('outlet_id');
        // Authorization: user hanya boleh mengakses outlet yang diizinkan
        if ($requestedOutletId && ! $user->canAccessOutlet((int) $requestedOutletId)) {
            return redirect()->route('web.dashboard')->with('error', 'Anda tidak memiliki akses ke outlet tersebut.');
        }
        $selectedOutletId = $requestedOutletId;
        if (! $selectedOutletId && ! $user->isOwner() && ! $user->isAdmin() && $user->outlet_id) {
            $selectedOutletId = $user->outlet_id;
        }

        // Tanggal bisnis hari ini: DATE(SUBTIME(NOW(), '04:00:00'))
        $todayBusinessDate = DB::selectOne("SELECT DATE(SUBTIME(NOW(), '04:00:00')) AS tgl")->tgl;

        // 1. Ringkasan Hari Ini
        $queryOmsetToday = DB::table('v_omset_harian')->where('tanggal', $todayBusinessDate);
        if ($selectedOutletId) {
            $queryOmsetToday->where('outlet_id', $selectedOutletId);
            $omsetToday = $queryOmsetToday->first();
            $totalOmsetToday = $omsetToday ? (float) $omsetToday->omset : 0;
            $totalTrxToday = $omsetToday ? (int) $omsetToday->jumlah_transaksi : 0;
            $totalTunaiToday = $omsetToday ? (float) $omsetToday->tunai : 0;
            $totalNonTunaiToday = $omsetToday ? (float) $omsetToday->non_tunai : 0;
        } else {
            $agg = $queryOmsetToday->selectRaw('COALESCE(SUM(omset), 0) as total_omset, COALESCE(SUM(jumlah_transaksi), 0) as total_trx, COALESCE(SUM(tunai), 0) as total_tunai, COALESCE(SUM(non_tunai), 0) as total_non_tunai')->first();
            $totalOmsetToday = $agg ? (float) $agg->total_omset : 0;
            $totalTrxToday = $agg ? (int) $agg->total_trx : 0;
            $totalTunaiToday = $agg ? (float) $agg->total_tunai : 0;
            $totalNonTunaiToday = $agg ? (float) $agg->total_non_tunai : 0;
        }
        $avgTrxToday = $totalTrxToday > 0 ? ($totalOmsetToday / $totalTrxToday) : 0;

        // Estimasi Laba Kotor Hari Ini (Omset - HPP terkunci di pesanan_item)
        $queryLabaKotor = DB::table('pesanan_item as pi')
            ->join('pesanan as p', 'p.id', '=', 'pi.pesanan_id')
            ->where('p.tanggal', $todayBusinessDate)
            ->where('p.status', 'dibayar');
        if ($selectedOutletId) {
            $queryLabaKotor->where('p.outlet_id', $selectedOutletId);
        }
        $labaKotorData = $queryLabaKotor->selectRaw('COALESCE(SUM(pi.subtotal - pi.hpp), 0) as laba_kotor')->first();
        $potonganQuery = DB::table('pesanan')
            ->where('tanggal', $todayBusinessDate)
            ->where('status', 'dibayar');
        if ($selectedOutletId) {
            $potonganQuery->where('outlet_id', $selectedOutletId);
        }
        $potonganToday = (float) ($potonganQuery->selectRaw('COALESCE(SUM(diskon + potongan_platform), 0) as total_potongan')->value('total_potongan') ?? 0);
        $labaKotorToday = (float) ($labaKotorData->laba_kotor ?? 0) - $potonganToday;

        // 2. Grafik tren omset 7 hari terakhir
        //
        // Tanggal awal dihitung lebih dulu lewat query ber-binding, lalu
        // dipakai sebagai nilai biasa di where(). Cara lama menempelkan
        // tanggal langsung ke string SQL lewat DB::raw; pola itu rapuh —
        // begitu cara tanggal bisnis dihitung berubah, nilai itu ikut jadi
        // SQL. Bentuk DB::raw dengan binding di dalam where() juga tidak
        // boleh: Laravel menyisipkan binding itu ke dalam teks SQL, bukan
        // mengirimnya sebagai parameter, sehingga jumlah placeholder tidak
        // lagi cocok ("Invalid parameter number").
        $chartStartDate = DB::selectOne('SELECT DATE_SUB(?, INTERVAL 6 DAY) as tgl', [$todayBusinessDate])->tgl;
        $chartQuery = DB::table('v_omset_harian')
            ->where('tanggal', '>=', $chartStartDate)
            ->where('tanggal', '<=', $todayBusinessDate);
        if ($selectedOutletId) {
            $chartQuery->where('outlet_id', $selectedOutletId);
        }
        $chartDataRaw = $chartQuery->groupBy('tanggal')
            ->selectRaw('tanggal, SUM(omset) as total_omset, SUM(jumlah_transaksi) as total_trx')
            ->orderBy('tanggal')
            ->get();

        // 3. Omset per Metode Pembayaran Hari Ini
        $metodeQuery = DB::table('v_omset_per_metode_harian')
            ->where('tanggal', $todayBusinessDate);
        if ($selectedOutletId) {
            $metodeQuery->where('outlet_id', $selectedOutletId);
        }
        $omsetPerMetode = $metodeQuery->selectRaw('metode_bayar, SUM(total) as total, SUM(jumlah_transaksi) as trx')
            ->groupBy('metode_bayar')
            ->get();

        // 4. Produk Terlaris Bulan Ini
        $currentMonth = TanggalBisnis::bulan();
        $topProductsQuery = DB::table('v_produk_terlaris')
            ->where('bulan', $currentMonth);
        if ($selectedOutletId) {
            $topProductsQuery->where('outlet_id', $selectedOutletId);
        }
        $topProducts = $topProductsQuery->selectRaw('nama_produk, SUM(jumlah_terjual) as terjual, SUM(omset) as total_omset')
            ->groupBy('nama_produk')
            ->orderByDesc('terjual')
            ->limit(5)
            ->get();

        // 5. Stok Bahan Kritis / Kurang / Habis
        $queryStokKritis = DB::table('v_stok_bahan')
            ->whereIn('status_stok', ['kurang', 'habis']);
        if ($selectedOutletId) {
            $queryStokKritis->where('outlet_id', $selectedOutletId);
        }
        $stokKritis = $queryStokKritis->orderBy('status_stok')->limit(6)->get();

        // Angka di beside "Stok Menipis" adalah jumlah BAHAN, bukan jumlah baris.
        // v_stok_bahan punya satu baris per (outlet, bahan), jadi count() polos
        // pada tampilan "Semua Outlet" menghitung bahan yang sama dua kali —
        // 4 bahan di 2 outlet terbaca "8 bahan". Distinct per bahan_id
        // supaya angkanya sama dengan yang diritten oleh kasir.
        $totalBahanMenipis = (clone $queryStokKritis)->distinct()->count('bahan_id');

        // 6. Transaksi Terbaru
        $latestOrdersQuery = Pesanan::with(['outlet', 'metodeBayar', 'kasir'])
            ->orderByDesc('waktu')
            ->limit(6);
        if ($selectedOutletId) {
            $latestOrdersQuery->where('outlet_id', $selectedOutletId);
        }
        $latestOrders = $latestOrdersQuery->get();

        // 7. Omset Kemarin & Pertumbuhan (PRD 12.2)
        $yesterdayDate = DB::selectOne('SELECT DATE_SUB(?, INTERVAL 1 DAY) as tgl', [$todayBusinessDate])->tgl;
        $queryOmsetYesterday = DB::table('v_omset_harian')->where('tanggal', $yesterdayDate);
        if ($selectedOutletId) {
            $queryOmsetYesterday->where('outlet_id', $selectedOutletId);
            $omsetYesterday = $queryOmsetYesterday->first();
            $totalOmsetYesterday = $omsetYesterday ? (float) $omsetYesterday->omset : 0;
        } else {
            $totalOmsetYesterday = (float) ($queryOmsetYesterday->sum('omset') ?? 0);
        }
        $growthOmset = $totalOmsetYesterday > 0 ? round((($totalOmsetToday - $totalOmsetYesterday) / $totalOmsetYesterday) * 100, 1) : 0;

        // 8. Selisih Stok Terbaru (PRD 12.2 / STK-09)
        $querySelisih = DB::table('v_selisih_stok');
        if ($selectedOutletId) {
            $querySelisih->where('outlet_id', $selectedOutletId);
        }
        $latestSelisih = $querySelisih->orderByDesc('tanggal')->limit(4)->get();

        // 9. Karyawan Terjadwal yang Belum Clock-in (PRD 12.2 "Perlu Perhatian")
        $belumClockIn = JadwalKaryawan::with(['karyawan', 'shift', 'outlet'])
            ->where('tanggal', $todayBusinessDate)
            ->when($selectedOutletId, fn ($q) => $q->where('outlet_id', $selectedOutletId))
            ->whereDoesntHave('karyawan.absensi', function ($q) use ($todayBusinessDate) {
                $q->where('tanggal', $todayBusinessDate);
            })
            ->limit(4)
            ->get();

        // 10. Financial Cash Flow & Biaya Hari Ini

        $queryBiaya = DB::table('biaya_operasional')
            ->where('tanggal', $todayBusinessDate);
        if ($selectedOutletId) {
            $queryBiaya->where('outlet_id', $selectedOutletId);
        }
        $biayaToday = (float) ($queryBiaya->sum('jumlah') ?? 0);
        $labaBersihToday = $labaKotorToday - $biayaToday;

        // 11. Monitoring Kehadiran Karyawan Hari Ini (Hadir vs Terjadwal)
        $queryJadwalCount = DB::table('jadwal_karyawan')->where('tanggal', $todayBusinessDate);
        if ($selectedOutletId) {
            $queryJadwalCount->where('outlet_id', $selectedOutletId);
        }
        $totalTerjadwalToday = $queryJadwalCount->count();

        $queryHadirCount = DB::table('absensi')->where('tanggal', $todayBusinessDate)->whereIn('status', ['hadir', 'telat']);
        if ($selectedOutletId) {
            $queryHadirCount->where('outlet_id', $selectedOutletId);
        }
        $totalHadirToday = $queryHadirCount->count();

        // 12. Rekonsiliasi Kas Shift Terbaru & Deteksi Selisih Kas
        $queryKasShift = DB::table('v_kas_shift');
        if ($selectedOutletId) {
            $queryKasShift->where('outlet_id', $selectedOutletId);
        } elseif (! empty($user->outlet_id)) {
            $queryKasShift->where('outlet_id', $user->outlet_id);
        }
        $latestKasShift = $queryKasShift->orderByDesc('tanggal')->orderByDesc('id')->limit(4)->get();
        $kasSelisihList = $latestKasShift->filter(function ($ks) {
            return ! is_null($ks->selisih) && abs((float) $ks->selisih) > 0;
        });

        return view('dashboard.index', compact(
            'outlets',
            'selectedOutletId',
            'todayBusinessDate',
            'totalOmsetToday',
            'totalTrxToday',
            'avgTrxToday',
            'labaKotorToday',
            'totalTunaiToday',
            'totalNonTunaiToday',
            'biayaToday',
            'labaBersihToday',
            'totalTerjadwalToday',
            'totalHadirToday',
            'latestKasShift',
            'kasSelisihList',
            'chartDataRaw',
            'omsetPerMetode',
            'topProducts',
            'stokKritis',
            'totalBahanMenipis',
            'latestOrders',
            'growthOmset',
            'totalOmsetYesterday',
            'latestSelisih',
            'belumClockIn'
        ));
    }
}
