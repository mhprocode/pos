<?php

use App\Http\Controllers\Api\AbsensiController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MetodeBayarController;
use App\Http\Controllers\Api\PesananController;
use App\Http\Controllers\Api\ProdukController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - V1 (PRD 9.2 & 15)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    // Autentikasi Publik
    Route::post('/auth/login', [AuthController::class, 'login']);

    // Endpoint Terproteksi Sanctum
    Route::middleware('auth:sanctum')->group(function () {
        // Auth & Profil
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        // POS & Menu Produk
        Route::get('/produk', [ProdukController::class, 'index']);
        Route::get('/metode-bayar', [MetodeBayarController::class, 'index']);
        Route::get('/member/search', [\App\Http\Controllers\Api\MemberController::class, 'search']);
        Route::get('/promo', [\App\Http\Controllers\Api\MemberController::class, 'promo']);

        // Absensi Kasir
        Route::get('/absensi/hari-ini', [AbsensiController::class, 'hariIni']);
        Route::post('/absensi/clock-in', [AbsensiController::class, 'clockIn']);
        Route::post('/absensi/clock-out', [AbsensiController::class, 'clockOut']);

        // Dashboard & Ringkasan Hari Ini
        Route::get('/dashboard/ringkasan', [\App\Http\Controllers\Api\DashboardController::class, 'ringkasan']);

        // Transaksi Pesanan (POS)
        Route::get('/pesanan', [PesananController::class, 'index']);
        Route::post('/pesanan', [PesananController::class, 'store']);
        Route::post('/pesanan/bulk', [PesananController::class, 'bulk']);
        Route::put('/pesanan/{id}', [PesananController::class, 'update']);
        Route::delete('/pesanan/{id}', [PesananController::class, 'destroy']);
        Route::post('/pesanan/{id}/bayar', [PesananController::class, 'bayar']);
        Route::post('/pesanan/{id}/batal', [PesananController::class, 'batalkan']);
        Route::get('/pesanan/{id}/struk', [PesananController::class, 'struk']);

        // Kas Shift Laci
        Route::get('/kas-shift/status', [\App\Http\Controllers\Api\KasShiftController::class, 'status']);
        Route::post('/kas-shift/buka', [\App\Http\Controllers\Api\KasShiftController::class, 'buka']);
        Route::post('/kas-shift/tutup', [\App\Http\Controllers\Api\KasShiftController::class, 'tutup']);

        // Stok Shift Bahan
        Route::get('/stok-shift/aktif', [\App\Http\Controllers\Api\StokShiftController::class, 'aktif']);
        Route::post('/stok-shift/buka', [\App\Http\Controllers\Api\StokShiftController::class, 'buka']);
        Route::post('/stok-shift/simpan-fisik', [\App\Http\Controllers\Api\StokShiftController::class, 'simpanFisik']);
        Route::post('/stok-shift/tutup', [\App\Http\Controllers\Api\StokShiftController::class, 'tutup']);
    });
});

