<?php

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\BahanController;
use App\Http\Controllers\Web\BiayaOperasionalController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\KaryawanController;
use App\Http\Controllers\Web\KasbonController;
use App\Http\Controllers\Web\KasShiftController;
use App\Http\Controllers\Web\KunciOutletController;
use App\Http\Controllers\Web\LandingController;
use App\Http\Controllers\Web\LaporanController;
use App\Http\Controllers\Web\LogAktivitasController;
use App\Http\Controllers\Web\MemberController;
use App\Http\Controllers\Web\PembelianController;
use App\Http\Controllers\Web\PengaturanController;
use App\Http\Controllers\Web\PenjualanController;
use App\Http\Controllers\Web\ProdukController;
use App\Http\Controllers\Web\PromoController;
use App\Http\Controllers\Web\StokShiftController;
use App\Http\Controllers\Web\SupplierController;
use App\Http\Controllers\Web\TransferStokController;
use Illuminate\Support\Facades\Route;

// Halaman depan publik: menu, harga, outlet, jam buka. Tanpa login, karena
// yang membukanya adalah pelanggan. Owner/admin yang sudah masuk dialihkan
// ke dashboard dari dalam LandingController supaya "/" tetap menjadi pintu
// masuk kerja bagi mereka.
Route::get('/', [LandingController::class, 'index'])->name('web.beranda');

// Guest Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('web.login.post');
});

// Authenticated Base Routes
Route::middleware('auth')->group(function () {
    Route::match(['get', 'post'], '/logout', [AuthController::class, 'logout'])->name('web.logout');
});

// Authenticated Routes
// 'role' menjaga siapa yang boleh masuk ke aplikasi web (owner, admin, dan kasir);
// 'izin' menegakkan matriks hak akses per peran pada SETIAP rute di dalam grup ini.
// 'kunci-outlet' mewajibkan PIN outlet pada setiap operasi tulis.
Route::middleware(['auth', 'role:owner,admin,kasir', 'izin'])->group(function () {
    // Kunci outlet: DI LUAR gerbang PIN, karena membuktikan bisa memasukkan PIN
    // tidak mungkin diminta PIN dulu.
    Route::get('/kunci-outlet', [KunciOutletController::class, 'form'])->name('web.kunci.form');
    Route::post('/kunci-outlet/buka', [KunciOutletController::class, 'buka'])->name('web.kunci.buka');
    Route::post('/kunci-outlet/tutup', [KunciOutletController::class, 'tutup'])->name('web.kunci.tutup');
});

Route::middleware(['auth', 'role:owner,admin,kasir', 'izin', 'kunci-outlet'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('web.dashboard');

    // Menu & Resep
    Route::get('/produk', [ProdukController::class, 'index'])->name('web.produk.index');
    Route::get('/produk/data', [ProdukController::class, 'data'])->name('web.produk.data');
    Route::post('/produk', [ProdukController::class, 'store'])->name('web.produk.store');
    Route::put('/produk/{id}', [ProdukController::class, 'update'])->name('web.produk.update');
    Route::post('/produk/{id}/foto', [ProdukController::class, 'fotoStore'])->name('web.produk.foto');
    Route::delete('/produk/{id}', [ProdukController::class, 'destroy'])->name('web.produk.destroy');
    Route::post('/kategori-produk', [ProdukController::class, 'storeKategori'])->name('web.kategori.store');
    Route::put('/kategori-produk/{id}', [ProdukController::class, 'updateKategori'])->name('web.kategori.update');
    Route::delete('/kategori-produk/{id}', [ProdukController::class, 'destroyKategori'])->name('web.kategori.destroy');
    Route::get('/produk/{id}/resep', [ProdukController::class, 'resepIndex'])->name('web.produk.resep');
    Route::post('/produk/{id}/resep', [ProdukController::class, 'resepStore'])->name('web.produk.resep.store');
    Route::delete('/produk/{id}/resep/{bahanId}', [ProdukController::class, 'resepDestroy'])->name('web.produk.resep.destroy');
    Route::post('/produk/{id}/grup-opsi', [ProdukController::class, 'storeGrupOpsi'])->name('web.produk.grup-opsi.store');
    Route::put('/produk/{id}/grup-opsi/{grupId}', [ProdukController::class, 'updateGrupOpsi'])->name('web.produk.grup-opsi.update');
    Route::delete('/produk/{id}/grup-opsi/{grupId}', [ProdukController::class, 'destroyGrupOpsi'])->name('web.produk.grup-opsi.destroy');
    Route::post('/produk/{id}/grup-opsi/{grupId}/opsi', [ProdukController::class, 'storeOpsi'])->name('web.produk.opsi.store');
    Route::put('/produk/{id}/opsi/{opsiId}', [ProdukController::class, 'updateOpsi'])->name('web.produk.opsi.update');
    Route::delete('/produk/{id}/opsi/{opsiId}', [ProdukController::class, 'destroyOpsi'])->name('web.produk.opsi.destroy');
    Route::post('/produk/{id}/opsi/{opsiId}/bahan', [ProdukController::class, 'storeOpsiBahan'])->name('web.produk.opsi-bahan.store');
    Route::delete('/produk/{id}/opsi/{opsiId}/bahan/{bahanId}', [ProdukController::class, 'destroyOpsiBahan'])->name('web.produk.opsi-bahan.destroy');
    Route::put('/produk/{id}/outlet/{outletId}', [ProdukController::class, 'updateOutletPricing'])->name('web.produk.outlet.update');
    Route::post('/produk/{id}/komponen-paket', [ProdukController::class, 'storeKomponenPaket'])->name('web.produk.komponen.store');
    Route::delete('/produk/{id}/komponen-paket/{komponenId}', [ProdukController::class, 'destroyKomponenPaket'])->name('web.produk.komponen.destroy');

    // Bahan Baku & Stok
    Route::get('/bahan', [BahanController::class, 'index'])->name('web.bahan.index');
    Route::get('/bahan/data', [BahanController::class, 'data'])->name('web.bahan.data');
    Route::get('/bahan/mutasi', [BahanController::class, 'mutasi'])->name('web.bahan.mutasi');
    Route::get('/bahan/mutasi/data', [BahanController::class, 'dataMutasi'])->name('web.bahan.mutasi.data');
    Route::post('/bahan', [BahanController::class, 'store'])->name('web.bahan.store');
    // Rute bernama harus ditulis SEBELUM /bahan/{id}: kalau tidak, "stok-minimum"
    // dan "koreksi" ikut tertangkap sebagai {id} dan jawabannya 404 Not Found.
    Route::put('/bahan/stok-minimum', [BahanController::class, 'stokMinimum'])->name('web.bahan.stok-minimum');
    Route::post('/bahan/koreksi', [BahanController::class, 'koreksiStok'])->name('web.bahan.koreksi');
    Route::post('/bahan/rusak', [BahanController::class, 'catatRusak'])->name('web.bahan.rusak');
    Route::put('/bahan/{id}', [BahanController::class, 'update'])->name('web.bahan.update');
    Route::delete('/bahan/{id}', [BahanController::class, 'destroy'])->name('web.bahan.destroy');

    // Pembelian Bahan
    Route::get('/pembelian', [PembelianController::class, 'index'])->name('web.pembelian.index');
    Route::get('/pembelian/data', [PembelianController::class, 'data'])->name('web.pembelian.data');
    Route::get('/pembelian/create', [PembelianController::class, 'create'])->name('web.pembelian.create');
    Route::post('/pembelian', [PembelianController::class, 'store'])->name('web.pembelian.store');
    Route::get('/pembelian/{id}', [PembelianController::class, 'show'])->name('web.pembelian.show');
    Route::get('/pembelian/{id}/edit', [PembelianController::class, 'edit'])->name('web.pembelian.edit');
    Route::put('/pembelian/{id}', [PembelianController::class, 'update'])->name('web.pembelian.update');
    Route::post('/pembelian/{id}/terima', [PembelianController::class, 'terima'])->name('web.pembelian.terima');
    Route::delete('/pembelian/{id}', [PembelianController::class, 'destroy'])->name('web.pembelian.destroy');

    // Supplier (master pemasok — pembelian memilih dari sini)
    Route::get('/supplier', [SupplierController::class, 'index'])->name('web.supplier.index');
    Route::get('/supplier/data', [SupplierController::class, 'data'])->name('web.supplier.data');
    Route::post('/supplier', [SupplierController::class, 'store'])->name('web.supplier.store');
    Route::put('/supplier/{id}', [SupplierController::class, 'update'])->name('web.supplier.update');
    Route::delete('/supplier/{id}', [SupplierController::class, 'destroy'])->name('web.supplier.destroy');

    // Stok Shift Kasir (Inventori Bahan)
    Route::get('/stok-shift', [StokShiftController::class, 'index'])->name('web.stok-shift.index');
    Route::get('/stok-shift/data', [StokShiftController::class, 'data'])->name('web.stok-shift.data');
    Route::post('/stok-shift/buka', [StokShiftController::class, 'buka'])->name('web.stok-shift.buka');
    Route::get('/stok-shift/selisih', [StokShiftController::class, 'selisih'])->name('web.stok-shift.selisih');
    Route::get('/stok-shift/{id}', [StokShiftController::class, 'show'])->name('web.stok-shift.show');
    Route::put('/stok-shift/{id}', [StokShiftController::class, 'update'])->name('web.stok-shift.update');
    Route::post('/stok-shift/{id}/simpan-fisik', [StokShiftController::class, 'simpanFisik'])->name('web.stok-shift.simpan-fisik');
    Route::post('/stok-shift/{id}/tutup', [StokShiftController::class, 'tutup'])->name('web.stok-shift.tutup');
    Route::delete('/stok-shift/{id}', [StokShiftController::class, 'destroy'])->name('web.stok-shift.destroy');

    // Kas Laci Shift (Uang Laci Kasir)
    Route::get('/kas-shift', [KasShiftController::class, 'index'])->name('web.kas-shift.index');
    Route::get('/kas-shift/data', [KasShiftController::class, 'data'])->name('web.kas-shift.data');
    Route::post('/kas-shift', [KasShiftController::class, 'store'])->name('web.kas-shift.store');
    Route::put('/kas-shift/{id}', [KasShiftController::class, 'update'])->name('web.kas-shift.update');
    Route::post('/kas-shift/{id}/tutup', [KasShiftController::class, 'tutup'])->name('web.kas-shift.tutup');
    Route::delete('/kas-shift/{id}', [KasShiftController::class, 'destroy'])->name('web.kas-shift.destroy');

    // Penjualan / Pesanan & POS Kasir Web
    Route::get('/kasir', [PenjualanController::class, 'posIndex'])->name('web.pos.index');
    Route::post('/kasir/bayar', [PenjualanController::class, 'posBayar'])->name('web.pos.bayar');
    Route::get('/penjualan', [PenjualanController::class, 'index'])->name('web.penjualan.index');
    // Sumber data tabel (server-side). Harus SEBELUM /penjualan/{id} supaya
    // "data" tidak pernah tertangkap sebagai id pesanan.
    Route::get('/penjualan/data', [PenjualanController::class, 'data'])->name('web.penjualan.data');
    Route::get('/penjualan/{id}/edit', [PenjualanController::class, 'edit'])->name('web.penjualan.edit');
    Route::put('/penjualan/{id}', [PenjualanController::class, 'update'])->name('web.penjualan.update');
    Route::get('/penjualan/{id}/tiket', [PenjualanController::class, 'tiket'])->name('web.penjualan.tiket');
    Route::get('/penjualan/{id}', [PenjualanController::class, 'show'])->name('web.penjualan.show');
    Route::post('/penjualan/{id}/batalkan', [PenjualanController::class, 'batalkan'])->name('web.penjualan.batalkan');
    // Lunasi manual draf (mis. hasil antrean offline yang gagal autosync bayar).
    Route::post('/penjualan/{id}/lunasi', [PenjualanController::class, 'lunasi'])->name('web.penjualan.lunasi');

    // Transfer Stok Antar Outlet
    // Rute harfiah diletakkan sebelum /{id} supaya "create" dan "data" tidak
    // tertangkap sebagai id transfer, persis seperti /penjualan/data.
    Route::get('/transfer', [TransferStokController::class, 'index'])->name('web.transfer.index');
    Route::get('/transfer/data', [TransferStokController::class, 'data'])->name('web.transfer.data');
    Route::get('/transfer/create', [TransferStokController::class, 'create'])->name('web.transfer.create');
    Route::post('/transfer', [TransferStokController::class, 'store'])->name('web.transfer.store');
    Route::get('/transfer/{id}', [TransferStokController::class, 'show'])->name('web.transfer.show');
    Route::post('/transfer/{id}/proses', [TransferStokController::class, 'proses'])->name('web.transfer.proses');
    Route::post('/transfer/{id}/batal', [TransferStokController::class, 'batal'])->name('web.transfer.batal');

    // Jejak Audit (owner saja — lihat App\Support\Izin)
    Route::get('/log-aktivitas', [LogAktivitasController::class, 'index'])->name('web.log.index');
    Route::get('/log-aktivitas/data', [LogAktivitasController::class, 'data'])->name('web.log.data');

    // Karyawan & Absensi & Gaji
    Route::get('/karyawan', [KaryawanController::class, 'index'])->name('web.karyawan.index');
    Route::get('/karyawan/data', [KaryawanController::class, 'data'])->name('web.karyawan.data');
    Route::get('/karyawan/{id}', [KaryawanController::class, 'show'])->name('web.karyawan.show');
    Route::post('/karyawan', [KaryawanController::class, 'store'])->name('web.karyawan.store');
    Route::put('/karyawan/{id}', [KaryawanController::class, 'update'])->name('web.karyawan.update');
    Route::delete('/karyawan/{id}', [KaryawanController::class, 'destroy'])->name('web.karyawan.destroy');
    Route::get('/absensi', [KaryawanController::class, 'absensi'])->name('web.karyawan.absensi');
    Route::get('/absensi/data', [KaryawanController::class, 'dataAbsensi'])->name('web.karyawan.absensi.data');
    Route::post('/absensi/manual', [KaryawanController::class, 'storeAbsensiManual'])->name('web.karyawan.absensi.manual');
    Route::post('/absensi/tandai-alpha', [KaryawanController::class, 'tandaiAlpha'])->name('web.karyawan.absensi.alpha');
    Route::post('/absensi/jadwal', [KaryawanController::class, 'storeJadwal'])->name('web.karyawan.jadwal.store');
    Route::put('/absensi/jadwal/{id}', [KaryawanController::class, 'updateJadwal'])->name('web.karyawan.jadwal.update');
    Route::delete('/absensi/jadwal/{id}', [KaryawanController::class, 'destroyJadwal'])->name('web.karyawan.jadwal.destroy');
    Route::get('/penggajian', [KaryawanController::class, 'penggajian'])->name('web.karyawan.penggajian');
    Route::post('/penggajian', [KaryawanController::class, 'buatPenggajian'])->name('web.karyawan.penggajian.buat');
    Route::get('/penggajian/{id}', [KaryawanController::class, 'showPenggajian'])->name('web.karyawan.penggajian.show');
    Route::delete('/penggajian/{id}', [KaryawanController::class, 'destroyPenggajian'])->name('web.karyawan.penggajian.destroy');
    Route::post('/penggajian/{id}/detail/{detailId}', [KaryawanController::class, 'updateDetailPenggajian'])->name('web.karyawan.penggajian.detail.update');
    Route::get('/penggajian/{id}/slip/{detailId}', [KaryawanController::class, 'cetakSlipGaji'])->name('web.karyawan.penggajian.slip');
    Route::get('/penggajian/{id}/export-csv', [KaryawanController::class, 'exportCsvPenggajian'])->name('web.karyawan.penggajian.export');
    Route::post('/penggajian/{id}/hitung', [KaryawanController::class, 'hitungUlangPenggajian'])->name('web.karyawan.penggajian.hitung');
    Route::post('/penggajian/{id}/finalkan', [KaryawanController::class, 'finalkanPenggajian'])->name('web.karyawan.penggajian.finalkan');
    Route::post('/karyawan/bonus', [KaryawanController::class, 'storeBonus'])->name('web.karyawan.bonus.store');
    Route::delete('/karyawan/bonus/{id}', [KaryawanController::class, 'destroyBonus'])->name('web.karyawan.bonus.destroy');

    // Keuangan & Biaya Operasional
    Route::get('/biaya', [BiayaOperasionalController::class, 'index'])->name('web.biaya.index');
    Route::get('/biaya/data', [BiayaOperasionalController::class, 'data'])->name('web.biaya.data');
    Route::post('/biaya', [BiayaOperasionalController::class, 'store'])->name('web.biaya.store');
    Route::put('/biaya/{id}', [BiayaOperasionalController::class, 'update'])->name('web.biaya.update');
    Route::delete('/biaya/{id}', [BiayaOperasionalController::class, 'destroy'])->name('web.biaya.destroy');

    // Kasbon karyawan
    Route::get('/kasbon', [KasbonController::class, 'index'])->name('web.kasbon.index');
    Route::get('/kasbon/data', [KasbonController::class, 'data'])->name('web.kasbon.data');
    Route::post('/kasbon', [KasbonController::class, 'store'])->name('web.kasbon.store');
    Route::post('/kasbon/{id}/lunasi', [KasbonController::class, 'lunasi'])->name('web.kasbon.lunasi');
    Route::delete('/kasbon/{id}', [KasbonController::class, 'destroy'])->name('web.kasbon.destroy');

    // Promo & Member
    Route::get('/promo', [PromoController::class, 'index'])->name('web.promo.index');
    Route::get('/promo/data', [PromoController::class, 'data'])->name('web.promo.data');
    Route::post('/promo', [PromoController::class, 'store'])->name('web.promo.store');
    Route::put('/promo/{id}', [PromoController::class, 'update'])->name('web.promo.update');
    Route::delete('/promo/{id}', [PromoController::class, 'destroy'])->name('web.promo.destroy');
    Route::get('/member', [MemberController::class, 'index'])->name('web.member.index');
    Route::get('/member/data', [MemberController::class, 'data'])->name('web.member.data');
    Route::post('/member', [MemberController::class, 'store'])->name('web.member.store');
    Route::put('/member/{id}', [MemberController::class, 'update'])->name('web.member.update');
    Route::delete('/member/{id}', [MemberController::class, 'destroy'])->name('web.member.destroy');

    // Laporan & Analisis
    Route::get('/laporan', [LaporanController::class, 'index'])->name('web.laporan.index');
    Route::get('/laporan/export-csv', [LaporanController::class, 'exportCsv'])->name('web.laporan.export');
    Route::get('/laporan/export-excel', [LaporanController::class, 'exportExcel'])->name('web.laporan.excel');

    // Pengaturan Sistem & Master Data
    Route::get('/pengaturan', [PengaturanController::class, 'index'])->name('web.pengaturan.index');
    Route::post('/pengaturan/outlet', [PengaturanController::class, 'storeOutlet'])->name('web.pengaturan.outlet.store');
    Route::put('/pengaturan/outlet/{id}', [PengaturanController::class, 'updateOutlet'])->name('web.pengaturan.outlet.update');
    Route::post('/pengaturan/outlet/{id}/toggle', [PengaturanController::class, 'toggleOutlet'])->name('web.pengaturan.outlet.toggle');
    // PIN outlet: hanya owner, dan dikecualikan dari gerbang PIN (nama rute
    // ini dibaca middleware ButuhKunciOutlet).
    Route::post('/pengaturan/outlet/{id}/pin', [PengaturanController::class, 'updatePinOutlet'])->name('web.pengaturan.pin');
    Route::get('/pengaturan/outlet/{id}/jam-operasional', [PengaturanController::class, 'getJamOperasional'])->name('web.pengaturan.outlet.jam.get');
    Route::put('/pengaturan/outlet/{id}/jam-operasional', [PengaturanController::class, 'updateJamOperasional'])->name('web.pengaturan.outlet.jam.update');
    Route::delete('/pengaturan/outlet/{id}', [PengaturanController::class, 'destroyOutlet'])->name('web.pengaturan.outlet.destroy');
    Route::post('/pengaturan/shift', [PengaturanController::class, 'storeShift'])->name('web.pengaturan.shift.store');
    Route::put('/pengaturan/shift/{id}', [PengaturanController::class, 'updateShift'])->name('web.pengaturan.shift.update');
    Route::post('/pengaturan/shift/{id}/toggle', [PengaturanController::class, 'toggleShift'])->name('web.pengaturan.shift.toggle');
    Route::delete('/pengaturan/shift/{id}', [PengaturanController::class, 'destroyShift'])->name('web.pengaturan.shift.destroy');
    Route::post('/pengaturan/aturan-bonus', [PengaturanController::class, 'storeAturanBonus'])->name('web.pengaturan.bonus.store');
    Route::put('/pengaturan/aturan-bonus/{id}', [PengaturanController::class, 'updateAturanBonus'])->name('web.pengaturan.bonus.update');
    Route::delete('/pengaturan/aturan-bonus/{id}', [PengaturanController::class, 'destroyAturanBonus'])->name('web.pengaturan.bonus.destroy');
    Route::post('/pengaturan/sistem', [PengaturanController::class, 'updatePengaturan'])->name('web.pengaturan.sistem.update');
    Route::post('/pengaturan/metode', [PengaturanController::class, 'storeMetodeBayar'])->name('web.pengaturan.metode.store');
    Route::put('/pengaturan/metode/{id}', [PengaturanController::class, 'updateMetodeBayar'])->name('web.pengaturan.metode.update');
    Route::post('/pengaturan/metode/{id}/toggle', [PengaturanController::class, 'toggleMetodeBayar'])->name('web.pengaturan.metode.toggle');
    Route::delete('/pengaturan/metode/{id}', [PengaturanController::class, 'destroyMetodeBayar'])->name('web.pengaturan.metode.destroy');
    Route::post('/pengaturan/pengguna', [PengaturanController::class, 'storePengguna'])->name('web.pengaturan.pengguna.store');
    // Update harus didaftarkan SEBELUM /{id} supaya tidak tertelan route lain.
    Route::put('/pengaturan/pengguna/{id}', [PengaturanController::class, 'updatePengguna'])->name('web.pengaturan.pengguna.update');
    Route::post('/pengaturan/pengguna/{id}/password', [PengaturanController::class, 'updatePasswordPengguna'])->name('web.pengaturan.pengguna.password');
    Route::post('/pengaturan/pengguna/{id}/toggle', [PengaturanController::class, 'togglePengguna'])->name('web.pengaturan.pengguna.toggle');
    Route::delete('/pengaturan/pengguna/{id}', [PengaturanController::class, 'destroyPengguna'])->name('web.pengaturan.pengguna.destroy');

    // Galeri Menu Landing Page (owner-only)
    Route::post('/pengaturan/galeri', [PengaturanController::class, 'storeGaleri'])->name('web.pengaturan.galeri.store');
    Route::put('/pengaturan/galeri/{id}', [PengaturanController::class, 'updateGaleri'])->name('web.pengaturan.galeri.update');
    Route::post('/pengaturan/galeri/{id}/toggle', [PengaturanController::class, 'toggleGaleri'])->name('web.pengaturan.galeri.toggle');
    Route::delete('/pengaturan/galeri/{id}', [PengaturanController::class, 'destroyGaleri'])->name('web.pengaturan.galeri.destroy');
});
