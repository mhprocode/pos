# Audit Awal Codebase — Kebab Bang Amir (Web/API Laravel & Android POS)

- **Tanggal Audit:** 2026-12-15 20:40 WIB
- **Peran Auditor:** Senior System Analyst, Lead Software Architect, QA/Security Auditor
- **Mode:** Read-Only (tidak ada perubahan pada kode produksi aplikasi)
- **Cakupan Workspace:**
  1. **Backend, Web Backoffice, Landing Publik & REST API v1:** `c:\laragon\www\kebab-app\web` (branch `main`, commit `2e78a35`, working tree bersih)
  2. **Aplikasi Kasir Mobile (Android POS):** `d:\developer\android\kebab\android` (branch `main`, commit `a16abde`, 3 file modified belum di-commit: `StokShiftScreen.kt`, `FormatUtils.kt`, `FormatUtilsTest.kt`)

---

## 1. Konteks & Logika Bisnis

### 1.1 Tujuan Aplikasi
**Kebab Bang Amir** adalah sistem terpadu **Point of Sale (POS)** dan **ERP Operasional** untuk bisnis kuliner cepat saji (*Quick-Service Restaurant / QSR*) multi-cabang (*multi-outlet*). Ekosistem ini terdiri dari:
1. **Halaman Depan Publik (`/`):** Menampilkan daftar menu aktif, harga efektif, daftar outlet, dan jam operasional untuk pelanggan tanpa login.
2. **Web Backoffice & Web POS (`/dashboard`, `/kasir`, dst.):** Portal operasional & manajerial berbasis server-rendered Blade untuk owner, admin, dan kasir web.
3. **REST API v1 (`/api/v1/*`):** Backend terproteksi Laravel Sanctum untuk terminal kasir mobile.
4. **Aplikasi Android POS (`id.bang_amir.kebab`):** Aplikasi kasir lapangan (HP/tablet) dengan dukungan cetak struk Bluetooth thermal (ESC/POS & TSPL), absensi berbasis GPS, kontrol kas shift & stok shift, serta mode antrean offline (hingga 50 transaksi).

### 1.2 Aktor, Role & Batasan Wewenang

| Aktor / Peran | Platform | Batasan Wewenang Aktual di Kode | Catatan Audit |
|---|---|---|---|
| **Publik / Pelanggan** | Web (`/`) | Hanya melihat beranda publik (menu, harga, lokasi & jam buka outlet). | Tidak butuh autentikasi. |
| **Kasir (`kasir`)** | Web POS + Android POS | Di Web: wajib buka kunci PIN outlet sebelum akses halaman operasional (`/kasir`, `/penjualan` baca/lunasi, `/stok-shift` buka/simpan/tutup, `/kas-shift` buka/tutup, `/absensi` lihat). Dilarang mengakses dashboard, produk, bahan, pembelian, transfer, biaya, laporan, penggajian, pengaturan, log aktivitas (`App\Support\Izin`). Terbatas pada `outlet_id` miliknya (`Pengguna::canAccessOutlet`). | **Celah kritis ditemukan:** Di API (`routes/api.php`), tidak ada middleware `role`/`izin`; kasir secara teoretis bisa memanggil `POST /api/v1/pesanan/{id}/batal` (lihat Prioritas 1 & 2). |
| **Admin (`admin`)** | Web Backoffice (+ bisa login API) | Dapat mengelola operasional lintas semua outlet (`Pengguna::canAccessOutlet()` mengembalikan `true` untuk `owner` & `admin`): dashboard, produk/resep, bahan/stok, pembelian, supplier, transfer stok, promo, member, penjualan (termasuk ubah & batalkan), kas shift, stok shift, karyawan, absensi, kasbon, biaya operasional, laporan. Pada modul **Penggajian**, hanya **read-only** (lihat/cetak slip/ekspor). Dilarang total mengakses **Pengaturan** & **Log Aktivitas** (HTTP 403). | `[Perlu Konfirmasi]` Apakah memang disengaja `admin` bisa mengakses seluruh outlet tanpa batas per-cabang? |
| **Owner (`owner`)** | Web Backoffice (+ bisa login API) | Akses penuh seluruh modul termasuk Pengaturan (outlet, PIN outlet, jam buka, shift, aturan bonus, metode bayar, sistem, manajemen pengguna), eksekusi & finalisasi Penggajian, persetujuan diskon di atas plafon, dan Jejak Audit (`log_aktivitas`). | Tidak terikat ke satu `outlet_id`. |

### 1.3 Aturan Bisnis Krusial yang Berjalan di Kode
1. **BR-01 — Tanggal Bisnis Offset `-4 Jam`:** Operasional F&B melewati tengah malam; rumus `DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR))` memastikan transaksi pukul 00:00–03:59 WIB masuk ke tanggal bisnis hari sebelumnya. *(Audit menemukan banyak titik masih melanggar aturan ini karena `config/app.php` bertimezone `UTC` dan penggunaan `date('Y-m-d')` / `now()` polos).*
2. **BR-02 — Eksekusi Finansial & Stok via Stored Procedure MySQL:** Pembayaran pesanan (`sp_bayar_pesanan`), pembatalan (`sp_batalkan_pesanan`), penomoran struk (`sp_nomor_struk`), kalkulasi total (`sp_hitung_total_pesanan`), penerimaan pembelian (`sp_terima_pembelian`), transfer stok (`sp_proses_transfer`), stok shift (`sp_buka_stok_shift`, `sp_hitung_stok_shift`, `sp_tutup_stok_shift`), mutasi stok (`sp_catat_mutasi_stok`), absensi (`sp_clock_in`, `sp_clock_out`, `sp_tandai_alpha`), dan penggajian (`sp_hitung_penggajian`, `sp_finalkan_penggajian`) dieksekusi di MySQL InnoDB.
3. **BR-03 — Penanganan Deadlock via `DatabaseProcedureService`:** Pemanggilan SP wajib melalui `App\Services\DatabaseProcedureService::statement()` untuk retry otomatis (maks 3x backoff 100ms/200ms) pada MySQL error `1213` (Deadlock) & `1205` (Lock wait timeout) serta translasi pesan galat ke Bahasa Indonesia. *(Audit menemukan beberapa controller masih memanggil `DB::statement('CALL ...')` langsung).*
4. **BR-04 — Sanitasi Nominal Manusia (`cleanNumber` / `bersihkanNominal`):** Format angka Indonesia menggunakan titik sebagai pemisah ribuan (`"50.000"`). Wajib dibersihkan sebelum validasi `numeric` Laravel agar tidak terbaca sebagai `50`. *(Audit menemukan beberapa controller dan fungsi `lunasi` belum/salah menerapkannya).*
5. **BR-05 — Idempotensi Transaksi (`kunci_unik`) & Sync Offline:** Pesanan POS membawa UUID `kunci_unik` agar retry jaringan atau batch sync offline (`POST /api/v1/pesanan/bulk`) tidak menggandakan pesanan/pemotongan stok.
6. **BR-06 — Plafon Diskon Manual (`App\Support\Diskon`):** Diskon `< diskon_wajib_alasan_persen` (default 5%) bebas; `5%–10%` wajib mengisi alasan; `> diskon_maks_persen` (default 10%) khusus `owner`. *(Audit menemukan diskon promo resmi ikut digabung ke cek plafon kasir ini).*
7. **BR-07 — Matriks Hak Akses Rute (`App\Support\Izin`):** Otorisasi rute web dicek berdasarkan nama rute dan metode HTTP (`GET` vs `POST/PUT/PATCH/DELETE`). *(Audit menemukan pola default-allow yang berisiko bila rute baru lupa didaftarkan).*
8. **BR-08 — Gerbang PIN Kunci Outlet (`ButuhKunciOutlet`):** Mutasi data outlet di web (serta semua layar kasir web) membutuhkan sesi PIN outlet aktif (berlaku 15 menit via tabel `kunci_outlet`).
9. **BR-09 — BOM Resep, Pengecualian & Varian:** Pemotongan stok bahan baku dihitung per porsi dari `resep_produk`, ditambah bahan dari `opsi_bahan` (varian ekstra), dikurangi bahan di `pesanan_item_tanpa` (*tanpa bawang/sayur*), serta mendukung produk paket (`komponen_paket`) dan batas porsi per jenis pesanan (`sisa_bungkus` vs `sisa_makan_di_tempat` di `v_stok_produk`).
10. **BR-10 — Poin Member & Harga Multi-Channel:** Pembayaran pesanan member menambah `floor(total / 10000)` poin ke tabel `member`. Harga produk mendukung override per outlet (`produk_outlet.harga_jual`) dan harga khusus kanal online (`produk_outlet.harga_online`).

---

## 2. Arsitektur, Tech Stack & Alur End-to-End

### 2.1 Tech Stack Aktual (Terverifikasi dari Kode)

| Lapisan | Teknologi & Versi Aktual | File Bukti | Catatan Ketidaksesuaian Dokumentasi Lama (`AGENT.md`) |
|---|---|---|---|
| **Backend Runtime** | PHP `^8.3` (Laragon tersedia `8.1.10`, `8.3.13`, `8.4.1`; `php` belum di PATH sistem) | `composer.json:9`, `C:\laragon\bin\php` | — |
| **Backend Framework** | Laravel `^13.17`, Sanctum `^4.0`, Tinker `^3.0` | `composer.json:10-12` | `AGENT.md` mengklaim `barryvdh/laravel-dompdf` & `maatwebsite/excel` terpasang — **FAKTANYA TIDAK ADA** (ekspor pakai `fputcsv`, HTML `.xls`, & cetak HTML browser). |
| **Dev & QA Tools (Web)** | PHPUnit `^12.5.12`, Laravel Pint `^1.27`, Mockery, Pail, Pao, Collision, Node `v26.13.1` (`node --test`) | `composer.json:14-22`, `package.json:8-9` | Tidak ada Pest, PHPStan/Larastan, atau Playwright terpasang di repo. |
| **Database** | MySQL 8.x InnoDB (`kabab`), 43 tabel domain + 10 tabel sistem Laravel + 25 Views + 15 Stored Procedures | Inspeksi DB `kabab`, `phpunit.xml:26-27` | `.env.example:23` masih tertulis `DB_CONNECTION=sqlite`. |
| **Frontend Web** | Blade SSR, Tailwind CSS `^4.0` (`@tailwindcss/vite`), Vite `^8.0`, Vanilla ES Modules (`resources/js/modules/`), DataTables.net `^3.0.3`, Flatpickr `^4.6.13`, SweetAlert2 `^11.26.25`, TomSelect `^2.6.2`, FontAwesome Free `^7.3.1` | `package.json:11-28`, `resources/js/admin.js` | `AGENT.md` mengklaim Alpine.js 3.x & Chart.js 4.x terpasang — **FAKTANYA TIDAK ADA** (Alpine.js telah dicabut; grafik/UI pakai HTML/CSS/Vanilla JS). |
| **Mobile POS (Android)** | Kotlin `2.4.20`, AGP `9.4.1`, Gradle `9.6.0`, Java 17, `minSdk 26`, `compileSdk/targetSdk 37`, Jetpack Compose (BOM `2026.09.00`) + Material3, Navigation Compose `2.10.2`, ViewModel + `StateFlow`, Retrofit `3.0.0` + Gson + OkHttp `5.5.0` | `gradle/libs.versions.toml`, `app/build.gradle.kts` | Tidak memakai Room, DataStore, Hilt/Koin, Coil, atau FusedLocationProvider. |
| **Hardware & Storage Android** | Bluetooth SPP RFCOMM natif (ESC/POS & TSPL), `LocationManager` natif, `AndroidKeyStore` AES-256-GCM (`TokenAman.kt`), `SharedPreferences` (`SessionManager`, `PenyimpananLokal`) | `ThermalPrinterManager.kt`, `TokenAman.kt`, `AbsensiViewModel.kt` | — |
| **QA Tools (Android)** | JUnit 4.13.2, `kotlinx-coroutines-test 1.11.0`, Robolectric `4.17`, Compose UI Test JUnit4 | `app/build.gradle.kts:176-189` | `app/src/androidTest/` kosong (0 file). |

### 2.2 Pola Arsitektur & Alur Proses Utama End-to-End

```mermaid
flowchart LR
    subgraph Client
        A["Android POS (Compose MVVM)"]
        W["Web Backoffice & Web POS (Blade + Vanilla JS)"]
        P["Landing Publik (/)"]
    end

    subgraph Laravel["Laravel 13 Monolith + REST API v1"]
        MW["Middleware: auth / sanctum / role / izin / kunci-outlet"]
        CTRL["Controllers (Web/* & Api/*)"]
        SUP["Support & Services (DatabaseProcedureService, Izin, Diskon, KunciOutlet, ServerTable, JejakAudit)"]
    end

    subgraph DB["MySQL 8 InnoDB (kabab)"]
        SP["15 Stored Procedures (ACID, stok BOM, kas, absensi, payroll)"]
        VW["25 Database Views (v_stok_produk, v_kas_shift, v_laba_rugi_*, v_struk)"]
        TBL["43 Tabel Domain"]
    end

    A -->|"HTTPS Bearer Sanctum (/api/v1/*)"| MW
    W -->|"Session Cookie + CSRF"| MW
    P --> CTRL
    MW --> CTRL --> SUP --> SP
    CTRL --> VW
    SP --> TBL
    VW --> TBL
```

**Alur Inti Operasional:**
1. **Buka Hari/Shift:** Kasir login → buka kunci PIN (Web) / login Sanctum (Android) → Clock-In GPS (`sp_clock_in`) → Buka Kas Shift (`kas_shift`) → Buka Stok Shift bahan kritis (`sp_buka_stok_shift`).
2. **Transaksi Penjualan (POS):** Ambil menu + ketersediaan porsi (`v_stok_produk`) → buat draf (`sp_nomor_struk`, `sp_hitung_total_pesanan`, promo & `Diskon::proses`) → bayar (`sp_bayar_pesanan`: potong `stok_bahan` sesuai resep/opsi/tanpa, kunci HPP, catat `mutasi_stok`, tambah poin member) → cetak struk thermal / kirim WA. Jika Android offline: simpan di `PenyimpananLokal` (maks 50) lalu sync otomatis via `POST /api/v1/pesanan/bulk`.
3. **Supply Chain & Stok:** Owner/Admin buat PO Pembelian → Terima Pembelian (`sp_terima_pembelian` menambah stok & update `harga_beli_terakhir`) → Transfer Stok antar outlet (`sp_proses_transfer`) → Koreksi / catat bahan rusak (`sp_catat_mutasi_stok`).
4. **Tutup Shift & Rekonsiliasi:** Input sisa fisik bahan (`stok_shift_detail`) → tutup stok shift (`sp_tutup_stok_shift` / `sp_hitung_stok_shift` menghitung selisih sistem vs fisik) → hitung uang laci & tutup `kas_shift` (`v_kas_shift`) → Clock-Out (`sp_clock_out`).
5. **Backoffice Keuangan & SDM:** Catat Biaya Operasional & Kasbon → hitung & finalisasi Penggajian (`sp_hitung_penggajian`, `sp_finalkan_penggajian`) + cetak slip gaji → pantau Dashboard, Laporan Laba Rugi/Persediaan/Omset (CSV/Excel), dan Jejak Audit (`log_aktivitas`).

### 2.3 Integrasi Eksternal & Operasional
- **Endpoint Produksi yang Terlihat di Android:** `https://kebab.mhcode.biz.id/api/v1/` (`SessionManager.kt:56`) `[Perlu Konfirmasi]`.
- **Mail:** Konfigurasi `.env.example` masih `MAIL_MAILER=log`; belum ada class Mailable/Notification aktif di `app/` `[Perlu Konfirmasi]`.
- **Queue / Worker:** `.env.example` `QUEUE_CONNECTION=database`; belum ada Job aktif di `app/Jobs/` `[Perlu Konfirmasi]`.
- **Cron / Scheduler:** `routes/console.php` hanya berisi perintah bawaan `inspire`. Belum ada jadwal otomatis untuk `sp_tandai_alpha`, pembersihan sesi `kunci_outlet` kedaluwarsa, atau backup DB `[Perlu Konfirmasi]`.
- **Storage:** Upload foto produk disimpan di disk publik lokal setelah di-re-encode via PHP GD (`App\Support\FotoProduk`).
- **Perangkat Eksternal (Android):** Printer thermal Bluetooth SPP (ESC/POS & TSPL), GPS/Network LocationManager, WhatsApp share intent (`api.whatsapp.com/send`).

### 2.4 Status Git & Kebersihan Repositori
- **Repo Web (`c:\laragon\www\kebab-app\web`):** Branch `main` sinkron `origin/main` (`2e78a35`, 6 commit, working tree bersih). **Masalah:** `web.zip` (**39,69 MB**) dan seluruh folder `scratch/` (7 skrip ad-hoc) **ikut ter-track di Git**; `public/hot` masih ada di disk (untracked).
- **Repo Android (`d:\developer\android\kebab\android`):** Branch `main` (1 commit `a16abde`), ada **3 file modified belum di-commit** (`StokShiftScreen.kt`, `FormatUtils.kt`, `FormatUtilsTest.kt` — perbaikan presisi stok 3 desimal `HALF_UP`). **Masalah:** 5 file `build_*.log` dan **~50,6 MB biner APK/AAB** (`app/debug/app-debug.apk`, `app/release/app-release.apk`, `app/release/app-release.aab`) ikut ter-track di Git.

---

## 3. Struktur & Integritas Data

### 3.1 Entitas Utama (43 Tabel Domain MySQL `kabab`)
1. **POS & Pelanggan (8 tabel):** `pesanan`, `pesanan_item`, `pesanan_item_opsi`, `pesanan_item_tanpa`, `penomoran_struk`, `metode_bayar`, `promo`, `member`.
2. **Menu, Varian & Resep BOM (8 tabel):** `kategori_produk`, `produk`, `produk_outlet`, `resep_produk`, `grup_opsi`, `opsi_produk`, `opsi_bahan`, `komponen_paket`.
3. **Inventori & Supply Chain (8 tabel):** `bahan`, `stok_bahan` (PK komposit `outlet_id`, `bahan_id`), `mutasi_stok`, `supplier`, `pembelian`, `pembelian_item`, `transfer_stok`, `transfer_stok_item`.
4. **Outlet, Shift & Kontrol Keamanan (7 tabel):** `outlet`, `outlet_time`, `shift`, `kas_shift`, `stok_shift`, `stok_shift_detail`, `kunci_outlet`.
5. **SDM, Keuangan & Audit (12 tabel):** `karyawan`, `pengguna`, `jadwal_karyawan`, `absensi`, `aturan_bonus`, `bonus`, `kasbon`, `penggajian`, `penggajian_detail`, `biaya_operasional`, `pengaturan`, `log_aktivitas`.

**Tipe Data Numerik:** Uang konsisten `DECIMAL(14,2)` (omset bonus `DECIMAL(16,2)`), stok/resep `DECIMAL(14,3)` / `DECIMAL(10,3)`, persentase `DECIMAL(5,2)` / `DECIMAL(6,3)`, koordinat `DECIMAL(10,7)`. Tidak memakai `FLOAT/DOUBLE` di level database.

### 3.2 Mekanisme Transaksi, Validasi & Testing DB
- **Stored Procedures (15 SP):** Mengelola `START TRANSACTION`/`COMMIT` untuk pembayaran, pembatalan, penerimaan PO, absensi, stok shift, dan penggajian.
- **Laravel Transactions:** Dipakai pada pembuatan/ubah/hapus draf pesanan, CRUD tertentu, dan transfer.
- **Test Isolation (`tests/TestCase.php`):** Karena `phpunit.xml` mengarah langsung ke database MySQL riil `kabab` dan SP melakukan `COMMIT` internal (tidak kompatibel dengan `DatabaseTransactions`), `TestCase.php` membuat snapshot 16 tabel master + pemindaian PK `information_schema` lalu memulihkannya di `tearDown()` dengan `SET FOREIGN_KEY_CHECKS = 0`.

### 3.3 Celah Integritas Data yang Ditemukan
1. **41 dari 43 Tabel Domain Tidak Memiliki `FOREIGN KEY` Constraint:** Hanya `bonus.penggajian_id` dan `pembelian.diterima_oleh` yang punya FK aktif; sisanya hanya indeks biasa (`KEY fk_*`). Hapus parent di beberapa controller (`destroyOpsi`, `destroyGrupOpsi`, `PembelianController::destroy`, `buangDraf`) langsung meninggalkan **orphan rows** karena tidak ada `ON DELETE CASCADE`.
2. **Skema Migrasi Tidak Dapat Dibangun dari Nol:** Tidak ada migrasi tabel awal (bergantung dump eksternal `kabab_pos_v4.sql`), dan migrasi `2026_10_04_000120_upgrade_v_kas_shift_metrics.php:28-30` memiliki **syntax error SQL fatal** (hilang kata kunci `CASE WHEN`).
3. **Korupsi Stok Parsial di `sp_proses_transfer`:** Tidak dibungkus transaksi (item ke-1 tetap terpotong saat item ke-2 gagal) dan bug `DECLARE CONTINUE HANDLER FOR NOT FOUND` yang tertembak oleh `SELECT ... INTO v_sisa` sehingga `v_sisa` mewarisi nilai item sebelumnya dan menghentikan loop lebih awal.
4. **Nested Transaction + SP Internal `COMMIT`:** `Api\PesananController::buatDraf()` (`:394-458`) dan `update()` (`:509-580`) memanggil `sp_nomor_struk` & `sp_hitung_total_pesanan` di dalam `DB::beginTransaction()`. `COMMIT` implisit SP menutup transaksi luar sehingga `DB::rollBack()` gagal membatalkan baris yang sudah tersimpan jika validasi diskon/promo gagal belakangan.
5. **Distorsi Tanggal & Jam (Timezone `UTC` vs `+07:00`):** `config/app.php:68` memakai `UTC` sedangkan `config/database.php:62` memakai `+07:00` (selisih 7 jam).
6. **`v_kas_shift` Menyamarkan Kas Kosong (`kas_fisik = 0`):** `CASE WHEN k.kas_fisik IS NULL OR k.kas_fisik = 0 THEN NULL` membuat laci kas kosong/hilang (Rp 0) tampil sebagai selisih `NULL` / cocok.
7. **`v_nilai_persediaan_bulanan` Salah Batas Akhir Bulan:** Membandingkan `DATETIME` `m2.waktu > LAST_DAY(m.waktu)` (`00:00:00`), mengecualikan mutasi hari terakhir tiap bulan dan menilai historis dengan `harga_beli_terakhir` masa kini.
8. **Race Condition di SP Non-Locked:** `sp_finalkan_penggajian`, `sp_hitung_penggajian`, `sp_buka_stok_shift` mengecek kondisi sebelum `START TRANSACTION` tanpa `FOR UPDATE`; `sp_catat_mutasi_stok` tidak bertransaksi saat dipanggil langsung dari `BahanController`.
9. **Collation Mismatch:** `transfer_stok`, `transfer_stok_item`, dan `kunci_outlet` menggunakan `utf8mb4_0900_ai_ci`, sedangkan tabel lain `utf8mb4_unicode_ci`.
10. **Pengujian Berjalan pada DB Riil `kabab`:** Risiko kontaminasi data live/dev bila test terinterupsi di tengah jalan.

---

## 4. Inventaris Fitur (~90% yang Sudah Ada)

| No | Nama Fitur | Fungsi Utama | Aktor | File / Route Terkait |
|---|---|---|---|---|
| 1 | **Beranda Publik (Landing Page)** | Tampilkan katalog menu aktif, harga efektif, daftar outlet, jam buka (WIB), dan SEO JSON-LD | Publik | `GET /` · `Web\LandingController`, `resources/views/landing/index.blade.php` |
| 2 | **Autentikasi Web & API** | Login/logout session web, login/logout Bearer token Sanctum, profil & shift hari ini | Owner, Admin, Kasir | `GET/POST /login`, `/logout`, `POST /api/v1/auth/login`, `/logout`, `GET /api/v1/me` · `Web\AuthController`, `Api\AuthController`, `LoginScreen.kt` |
| 3 | **Kunci Layar Outlet (PIN)** | Verifikasi PIN outlet (sesi 15 menit) untuk melindungi operasi tulis & layar kasir web | Owner, Admin, Kasir | `GET /kunci-outlet`, `POST /kunci-outlet/{buka,tutup}` · `Web\KunciOutletController`, `Middleware\ButuhKunciOutlet`, `Support\KunciOutlet` |
| 4 | **Dashboard Operasional & Ringkasan** | KPI omset harian, transaksi, laba kotor, status kas laci, stok menipis, pesanan terbaru | Owner, Admin (Web); Kasir (API/Android) | `GET /dashboard`, `GET /api/v1/dashboard/ringkasan` · `Web\DashboardController`, `Api\DashboardController`, `HomeScreen.kt` |
| 5 | **POS Kasir (Web & Android)** | Pencarian menu, jenis pesanan (makan di tempat/bungkus/online), varian opsi, tanpa bahan, promo, member, diskon, bayar, cetak struk & share WA | Kasir, Admin, Owner | `GET /kasir`, `POST /kasir/bayar`, `/api/v1/produk`, `/metode-bayar`, `/pesanan/*` · `Web\PenjualanController`, `Api\PesananController`, `PosScreen.kt`, `PaymentScreen.kt`, `SuccessScreen.kt` |
| 6 | **Antrean Offline POS (Android)** | Cache menu lokal, simpan hingga 50 pesanan offline, auto-sync & manual sync via bulk endpoint | Kasir (Android) | `POST /api/v1/pesanan/bulk` · `PenyimpananLokal.kt`, `StatusJaringan.kt`, `PosViewModel.kt`, `Api\PesananController::bulk` |
| 7 | **Riwayat & Manajemen Penjualan** | Daftar server-side, detail, tiket dapur, edit draf, pelunasan manual draf, pembatalan pesanan + pengembalian stok | Owner, Admin (batal/ubah); Kasir (lihat/lunasi) | `/penjualan/*`, `/api/v1/pesanan/*` · `Web\PenjualanController`, `Api\PesananController`, `HistoryScreen.kt` |
| 8 | **Menu, Kategori, Resep BOM, Varian & Paket** | CRUD produk & kategori, upload foto WebP/JPEG, resep bahan, grup opsi & opsi bahan, harga per outlet, komponen paket | Owner, Admin | `/produk/*`, `/kategori-produk/*` · `Web\ProdukController`, `Support\FotoProduk` |
| 9 | **Bahan Baku, Stok Minimum & Mutasi** | Master bahan, konversi satuan stok↔resep, batas stok minimum per outlet, koreksi stok, catat bahan rusak, buku besar mutasi | Owner, Admin | `/bahan/*` · `Web\BahanController` |
| 10 | **Supplier & Pembelian (PO)** | Master pemasok, buat/edit/hapus PO pembelian bahan, terima PO (`sp_terima_pembelian`) + update HPP beli terakhir | Owner, Admin | `/supplier/*`, `/pembelian/*` · `Web\SupplierController`, `Web\PembelianController` |
| 11 | **Transfer Stok Antar Outlet** | Buat transfer bahan antar cabang, proses pemotongan/penambahan stok (`sp_proses_transfer`), batalkan draf | Owner, Admin | `/transfer/*` · `Web\TransferStokController` |
| 12 | **Stok Shift (Stock Opname Per Shift)** | Buka sesi stok shift, input sisa fisik bahan, hitung selisih sistem vs fisik, tutup sesi, laporan selisih, cetak slip stok thermal | Kasir (buka/isi/tutup), Admin & Owner (penuh + laporan selisih) | `/stok-shift/*`, `/api/v1/stok-shift/*` · `Web\StokShiftController`, `Api\StokShiftController`, `StokShiftScreen.kt` |
| 13 | **Kas Shift (Laci Uang Kasir)** | Buka laci kas (modal awal), pantau rekap tunai (`v_kas_shift`), input kas fisik & hitung selisih, tutup laci, cetak rekap thermal | Kasir (buka/tutup), Admin & Owner (penuh) | `/kas-shift/*`, `/api/v1/kas-shift/*` · `Web\KasShiftController`, `Api\KasShiftController`, `KasShiftScreen.kt` |
| 14 | **Karyawan, Jadwal & Absensi GPS** | CRUD karyawan, jadwal shift, clock-in/clock-out GPS (`sp_clock_in`/`sp_clock_out`), input absensi manual, tandai alpha | Owner, Admin (manajemen); Kasir (absensi sendiri) | `/karyawan/*`, `/absensi/*`, `/api/v1/absensi/*` · `Web\KaryawanController`, `Api\AbsensiController`, `AbsensiScreen.kt` |
| 15 | **Penggajian & Bonus** | Buat periode gaji, hitung otomatis berbasis absensi/telat/bonus (`sp_hitung_penggajian`), koreksi detail, finalisasi (`sp_finalkan_penggajian`), cetak slip gaji HTML, ekspor CSV | Owner (penuh); Admin (lihat/cetak/ekspor) | `/penggajian/*`, `/karyawan/bonus/*` · `Web\KaryawanController` |
| 16 | **Kasbon Karyawan** | Catat pinjaman karyawan, tandai pelunasan, hapus kasbon | Owner, Admin | `/kasbon/*` · `Web\KasbonController` |
| 17 | **Biaya Operasional (OPEX)** | Catat/ubah/hapus biaya operasional outlet & rasio terhadap omset | Owner, Admin | `/biaya/*` · `Web\BiayaOperasionalController` |
| 18 | **Promo & Member** | Master kode promo (persen/nominal, min belanja, tanggal berlaku), master member & akumulasi poin loyalitas | Owner, Admin (CRUD); Kasir (pakai di POS) | `/promo/*`, `/member/*`, `/api/v1/member/search`, `/api/v1/promo` · `Web\PromoController`, `Web\MemberController`, `Api\MemberController`, `WidgetMemberPromo.kt` |
| 19 | **Laporan Keuangan & Operasional** | Laporan laba rugi bulanan, omset harian/mingguan/bulanan/shift/metode, nilai persediaan, produk terlaris, ekspor CSV & Excel (.xls) | Owner, Admin | `/laporan`, `/laporan/export-csv`, `/laporan/export-excel` · `Web\LaporanController` |
| 20 | **Pengaturan Sistem & Master Data** | Outlet, PIN outlet, jam operasional, shift, aturan bonus, pengaturan sistem (diskon, dll.), metode bayar, manajemen akun pengguna & matriks izin | Owner saja | `/pengaturan/*` · `Web\PengaturanController` |
| 21 | **Jejak Audit (Log Aktivitas)** | Pencatatan dan penelusuran riwayat aksi sensitif (`log_aktivitas`) dengan diff sebelum/sesudah | Owner saja | `/log-aktivitas`, `/log-aktivitas/data` · `Web\LogAktivitasController`, `Support\JejakAudit` |
| 22 | **Pengaturan Printer Bluetooth (Android)** | Pairing Bluetooth (API < 31 & 31+), pilihan lebar kertas 58mm/80mm, protokol ESC/POS & TSPL, uji cetak | Kasir (Android) | `PrinterScreen.kt`, `ThermalPrinterManager.kt` |

---

## 5. Temuan Masalah, Bug, Keamanan & Utang Teknis

### Prioritas 1 — Blocker Rilis & Bug Inti

1. **`Api\PesananController::batalkan()` Selalu Crash & Tanpa Cek Peran (`web/app/Http/Controllers/Api/PesananController.php:754-805`)**
   - Urutan argumen `CALL sp_batalkan_pesanan(?, ?, ?, ?)` **terbalik**: mengirim `[$pesanan->id, $user->id, $validated['alasan'], ...]` padahal signature SP adalah `(p_pesanan_id, p_alasan, p_pengguna_id, p_kembalikan_stok)` → error SQL strict mode + membocorkan `$e->getMessage()` ke client.
   - Tidak membatasi peran ke `owner`/`admin` (kasir bisa void pesanan via Android, bertentangan dengan Web `Izin.php:37`).
2. **SQL Crash 500 pada Pencarian `/kas-shift/data` (`web/app/Http/Controllers/Web/KasShiftController.php:79-86`)**
   - Klausa `WHERE` memakai alias `v.outlet_nama` dan `v.kasir_nama`, padahal nama kolom asli view `v_kas_shift` adalah `v.outlet` dan `v.kasir`.
3. **Korupsi Stok pada `sp_proses_transfer` (`web/database/migrations/2026_10_04_000040_transfer_stok_antar_outlet.php:88-158`)**
   - Tidak ada `START TRANSACTION` / `ROLLBACK`, dan `NOT FOUND` handler tertembak saat baris `stok_bahan` belum ada → `v_sisa` memakai nilai item sebelumnya, stok dipotong jadi minus, dan item berikutnya tidak diproses.
4. **Migrasi Database Tidak Bisa Dijalankan dari Nol & Syntax Error Fatal (`web/database/migrations/2026_10_04_000120_upgrade_v_kas_shift_metrics.php:28-30`)**
   - Hilang kata kunci `CASE WHEN`, serta ketiadaan migrasi baseline untuk 40+ tabel inti (bergantung dump eksternal `kabab_pos_v4.sql`).
5. **Ketidakcocokan Timezone PHP `UTC` vs MySQL `+07:00` (`web/config/app.php:68` vs `web/config/database.php:62`)**
   - Menyebabkan pergeseran tanggal 7 jam pada pukul 00:00–06:59 WIB di dashboard, shift, absensi, penjualan, promo, jam buka outlet, dan melanggar BR-01 (Tanggal Bisnis `-4 jam`).
6. **Bug Parsing Nominal Rupiah (Nilai Menyusut 1000× atau Membesar 100× — Pelanggaran BR-04)**
   - `Web\PenjualanController::lunasi()` (`:959`): `str_replace([',', '.', ' '], ['.', '', ''], $uang)` mengubah `"50.000,50"` menjadi `5000050` dan tidak di-merge sebelum validasi.
   - `Web\PembelianController::validasi()` (`:250-264`), `Web\KasbonController::store()` (`:69-74`), `Web\KaryawanController::storeBonus()` (`:711-717`), `Web\TransferStokController::store()` (`:186,202`), dan `Api\KasShiftController` (`:53,99`) tidak/terlambat menerapkan `cleanNumber()`/`cleanDecimal()`.
7. **`v_kas_shift` Menyembunyikan Kas Fisik Rp 0 (`web/database/migrations/2026_10_05_000001_perbaiki_view_kas_shift.php:28`)**
   - `kas_fisik = 0` diperlakukan sebagai `NULL`, sehingga selisih uang laci kosong terbaca cocok/0.
8. **Bug Kritis di `Web\BahanController` (`:125-126,173,219,373,480,514`)**
   - Formula `nilai_kekurangan` salah total (kuadrat kuantitas resep tanpa dibagi `konversi`); filter mutasi memakai `'masuk'/'keluar'` yang tidak ada di ENUM; `stok_minimum_bawaan` terkonversi satu arah sehingga menyusut `1/konversi` setiap kali diedit.
9. **Promo > 10% Ditolak untuk Kasir/Admin (`Api\PesananController.php:447-453`, `Web\PenjualanController.php:272-283`)**
   - Diskon promo resmi digabung dengan diskon manual lalu dicek terhadap plafon diskon manual kasir (`Diskon::proses`), membuat promo resmi > 10% gagal dipakai kasir.
10. **Android POS — 5 Bug Transaksi Inti:**
    - **Startup 401 Storm & Kebocoran State Antar Akun** (`NavGraph.kt:39-42`, `HomeScreen.kt:330`): 4 ViewModel memicu ~7 API call sebelum login → banner palsu *"Sesi berakhir"*; logout tidak mereset state ViewModel & cache lokal.
    - **Harga Online Salah di Keranjang & Offline Queue** (`Models.kt:434-438`): `CartItem.hargaSatuanItem` hardcoded memakai `produk.harga` bukan `produk.hargaUntuk(jenisPesanan)`.
    - **Grup Opsi `tambahan` Tidak Bisa Multi-Select & Harga Modal Tidak Update** (`PosScreen.kt:843,860-862`).
    - **Default `platformOnline = "Offline"`** (`PaymentScreen.kt:29,60`) dan tombol Bayar tidak mengecek `isUangCukup` (`PaymentScreen.kt:202`).
    - **Antrean Offline Membuang Diskon Manual, Retry Counter Rusak & Drop Diam-Diam > 50 Item** (`PosViewModel.kt:673-674,720-733`, `PenyimpananLokal.kt:53-55`), plus **Stale Struk di `HistoryScreen`** (`:218-228`) & **Draf Yatim saat Lanjutkan Pembayaran** (`PosViewModel.kt:417-437`).
11. **Bug Web Fungsional Lain yang Berdampak Langsung ke Operasional:**
    - `Web\ProdukController::update()` (`:259-262`) menimpa harga kustom seluruh outlet.
    - `Web\KaryawanController::dataAbsensi()` (`:149,165-170`) mengabaikan status `'telat'` & `'cuti'`; `buatPenggajian()` crash 500 pada periode duplikat; `storeAbsensiManual()` durasi negatif untuk shift lewat tengah malam.
    - `Web\LaporanController::index()` (`:67,123,170`) memakai `limit(12)` tanpa `GROUP BY bulan` sehingga tampilan multi-outlet memotong jumlah bulan.
    - `Web\DashboardController::index()` (`:58`) tidak mengurangi diskon & potongan platform pada `labaKotorToday`.
    - `Web\KasShiftController::tutup()` & `Api\KasShiftController::tutup()` mengizinkan penimpaan `kas_fisik` berulang kali setelah shift ditutup.
    - `KasShiftScreen.kt:189-194` tombol *"Muat Ulang Data"* tidak memanggil `loadStatus()`; `KasShiftScreen.kt:200` mengirim `modalAwal = 0L` diam-diam jika input tidak valid; `WidgetMemberPromo.kt:192` memformat promo persen sebagai `"Rp ..."`.

---

### Prioritas 2 — Keamanan, IDOR, Auth, XSS & Integritas Data

1. **Pencabutan/Ganti PIN Outlet Tidak Menutup Sesi Pengguna Lain (`web/app/Http/Controllers/Web/PengaturanController.php:575,606`)**
   - `KunciOutlet::tutup($request->user())` hanya menghapus sesi milik owner sendiri, bukan seluruh sesi `kunci_outlet` untuk `$outlet->id`.
2. **Nonaktifkan Pengguna / Reset Password Tidak Mencabut Token Sanctum & Session (`web/app/Http/Controllers/Web/PengaturanController.php:703-728`, `config/sanctum.php:53`)**
   - Tidak memanggil `$pengguna->tokens()->delete()` / hapus session; middleware `auth` & `auth:sanctum` tidak mengecek `$user->aktif`; `sanctum.expiration = null` → akun nonaktif tetap punya akses API selamanya.
3. **Zero Rate Limiting pada Login Web, Login API, dan PIN Outlet (`routes/web.php:34,50`, `routes/api.php:18`)**
   - Tidak ada `throttle` middleware; PIN outlet (min 4 digit angka) sangat rentan brute-force.
4. **Open Redirect di `KunciOutletController::buka()` & `ButuhKunciOutlet` (`web/app/Http/Controllers/Web/KunciOutletController.php:96-117`, `ButuhKunciOutlet.php:146`)**
   - `str_starts_with($redirect, url('/'))` dapat dibypass dengan subdomain prefix seperti `http://domain.com.evil.com/`.
5. **IDOR & Tampering Data:**
   - **Idempotensi `kunci_unik` lintas outlet** (`Api\PesananController.php:168,301`, `Web\PenjualanController.php:452`): tanpa cek `canAccessOutlet`; di `bulk()` berpotensi memicu pembayaran draf outlet lain.
   - **`Web\PenjualanController::bersihkanDrafKunci()` (`:465`):** `where('status', '!=', 'dibayar')` bisa menghapus rekaman pesanan `'batal'`.
   - **Tampering `opsi_ids` lintas produk** (`Api\PesananController.php:432,543`, `Web\PenjualanController.php:238,854`): tidak memvalidasi bahwa opsi milik `produk_id` tersebut & aktif.
   - **IDOR Slip Gaji antar periode** (`Web\KaryawanController::cetakSlipGaji()` `:575`): tidak memverifikasi `$detail->penggajian_id == $id`.
   - **Poin Member Farming:** Poin member bertambah saat bayar tetapi tidak dikurangi saat pesanan dibatalkan.
6. **41 Tabel Domain Tanpa Foreign Key Constraint di MySQL `kabab`:** Memicu orphan rows pada `opsi_bahan`, `opsi_produk`, `pembelian_item`, `pesanan_item_opsi`, `pesanan_item_tanpa`.
7. **CWE-209 (Kebocoran Pesan Exception Mentah):** `Api\PesananController.php:805`, `Api\StokShiftController.php:160,260`, `Web\KaryawanController.php:683`, dan di Android `AppRepositoryImpl.kt:305` (raw HTML error body ditampilkan ke UI).
8. **HTTP Header Injection & CSV Formula Injection pada Ekspor:** `Web\LaporanController.php:260,384` (parameter `$type` langsung ke `Content-Disposition` tanpa whitelist) dan `fputcsv()` di `LaporanController` & `KaryawanController` tanpa sanitasi awalan `=`, `+`, `-`, `@`.
9. **Keamanan Android Build & Storage:**
   - `isMinifyEnabled = false` pada release (`app/build.gradle.kts:117`) + konflik laten ProGuard untuk `TutupStokShiftRequestApi` tanpa `@SerializedName`.
   - Fallback token plaintext Base64 `fb_...` bila Keystore gagal (`TokenAman.kt:54-56`).
   - Password login tercetak di logcat debug (`ApiClient.kt:81-92`, `Level.BODY` hanya menyensor header `Authorization`).
   - Release `network_security_config.xml:16-19` masih mengizinkan cleartext HTTP ke `10.0.2.2` & `0.0.0.0`.
   - Dialog ubah URL server terbuka di APK release (`LoginScreen.kt:65-76`).
   - `kebab_pos_lokal.xml` (antrean pesanan & data pelanggan) belum dikecualikan dari `allowBackup="true"` (`backup_rules.xml`, `data_extraction_rules.xml`).
10. **Keamanan Web Konfigurasi & Middleware:**
    - `GET /logout` (`routes/web.php:39`) rentan Logout CSRF.
    - `trustProxies(at: '*')` (`bootstrap/app.php:16`) memungkinkan spoofing IP audit log.
    - `ButuhKunciOutlet.php:84` melewati gerbang PIN pada mutasi `/penggajian/*`, `/kasbon/*`, `/absensi/*`, `/pengaturan/*` bila owner/admin tidak sedang membuka kunci outlet.
    - `App\Support\Izin` bersifat default-allow (rute baru yang lupa didaftarkan otomatis bisa diakses `kasir`).
    - `DatabaseSeeder.php` memasang password default `password123` tanpa guard `!app()->isProduction()`.
    - Audit trail belum lengkap: aksi `pembelian.terima`, `stok-shift.tutup`, `kas-shift.tutup`, `pengaturan.outlet/pengguna`, CRUD `biaya`/`kasbon` belum memanggil `JejakAudit::catat()`, dan `KaryawanController::updateDetailPenggajian()` (`:559`) menyimpan `sebelum = NULL` karena cast `(array) $model`.
    - Minor DOM HTML Injection pada `datatables-server.js:408` dan `modal-fields.js:273` (`innerHTML` pesan error tanpa `escapeHtml`).

---

### Prioritas 3 — Performa, Utang Teknis, Test Coverage & Dead Code

1. **Test Database Masih Mengarah ke DB Riil `kabab` (`phpunit.xml:27`):** Harus dipisah ke DB dedicated (misal `kabab_testing`) agar nol risiko korup data live/dev.
2. **Biner & Artefak Sampah Ter-track di Git:**
   - Web: `web.zip` (39,69 MB) dan `scratch/` (7 file skrip ad-hoc).
   - Android: `app/debug/app-debug.apk`, `app/release/app-release.apk`, `app/release/app-release.aab` (~50,6 MB) dan 5 file `build_*.log`.
3. **Pelanggaran BR-03 & Concurrency:**
   - Pemanggilan `DB::statement("CALL sp_...")` langsung (tanpa `DatabaseProcedureService` retry deadlock) di `Web\PenjualanController`, `Web\PembelianController`, `Web\StokShiftController`, `Api\StokShiftController`, `Web\TransferStokController`.
   - `TransferStok::kodeBerikutnya()` rusak format (`TRF26-10-001`) dan tanpa `lockForUpdate()`.
   - Android: tidak ada guard double-tap di aksi ViewModel & cetak Bluetooth; `LocationListener` bocor saat coroutine dibatalkan (`AbsensiViewModel.kt:173-193`); `NetworkCallback` tidak di-unregister (`StatusJaringan.kt:48-58`); `catch (Exception)` menelan `CancellationException` (`AppRepositoryImpl.kt:287`, `ThermalPrinterManager.kt:181`); `ApiClient` & `PenyimpananLokal` belum thread-safe.
4. **Performa & Query Berat:**
   - Tanpa pagination/chunking pada `Api\PesananController::index()`, `LaporanController::exportCsv/exportExcel()`, `PengaturanController::index()`.
   - `TransferStokController::create()` memuat seluruh `stok_bahan` semua outlet ke HTML JSON.
   - `PengaturanController::index()` menjalankan query tulis `ensureOutletTimesExist()` di dalam request `GET`.
   - `v_nilai_persediaan_bulanan` punya bug batas akhir bulan & valuasi historis.
5. **Ketidaksesuaian Dokumentasi & Dead Code:**
   - `web/AGENT.md` lama usang (mengklaim Alpine.js, Chart.js, DomPDF, Maatwebsite Excel, dan path `file:///d:/laragon/...`).
   - `web/database/database.sqlite` & tabel `users` bawaan tidak terpakai; `database/factories/` kosong; `log_aktivitas` punya 2 indeks duplikat; `ServerTable.php:90` memanggil `DB::raw($expr, $binding)` dengan argumen ke-2 yang diabaikan; `JejakAudit::catatUbah()` (`:61`) mengirim `[]` untuk `$sebelum`; `Izin.php:32` punya key mati `'web.karyawan.absensi.jadwal'`.
   - Android: `NominalKontrakTest.generated.kt` di-`.gitignore` sehingga hilang di fresh checkout; `material:1.14.0` & plugin `kotlin-android` tidak dipakai di `libs.versions.toml`; dead variables (`KasShiftScreen.kt:70`, `StokShiftScreen.kt:71`, `PosScreen.kt:57`, `PaymentScreen.kt:32`); duplikasi `bagikanStrukWA`; `StokShiftScreen.kt:132` menahan cetak 4 detik karena `showSnackbar` sinkron; `AbsensiScreen.kt:116,388-392` tampilan jam terbalik & pesan clock-out selalu klaim pulang awal.
6. **Celah Test Coverage:**
   - Web (33 file, ~317 test): belum menguji `POST /api/v1/pesanan/{id}/batal`, pencabutan PIN/token lintas user, rate limiting/open redirect, transaksi jam 00:00–06:59 WIB, kegagalan parsial `sp_proses_transfer`, `kas_fisik = 0`, nominal manusia di pembelian/kasbon/bonus/lunasi, promo > 10% oleh kasir, dan `LaporanController` multi-outlet.
   - Android (12 unit test, 0 `androidTest`): belum ada test untuk `PosViewModel`, `AuthViewModel`, `AbsensiViewModel`, `AppRepositoryImpl`, `ApiClient` (401), `SessionManager`, `TokenAman`, maupun `ThermalPrinterManager`; 2 test (`KasShiftUangTest`, `StokShiftUangTest`) masih memicu panggilan HTTP nyata ke server produksi `kebab.mhcode.biz.id`.

---

## 6. Hal yang Tidak Tertulis di Kode `[Perlu Konfirmasi]`

1. **Profil Server Produksi & Deployment `[Perlu Konfirmasi]`:** Domain `kebab.mhcode.biz.id` terlihat di Android, namun tidak ada `deploy.sh`, konfigurasi server, user Linux/permission, panel (aaPanel/cPanel/Forge/VPS manual), maupun strategi backup database di repositori.
2. **Strategi Branching (`main` vs `dev`/`staging`) `[Perlu Konfirmasi]`:** Saat ini kedua repo hanya memiliki satu branch `main`. Perlu konfirmasi apakah `main` langsung menjadi branch deploy produksi atau akan dipisah (`develop`/`staging` vs `main`).
3. **Jadwal Cron & Otomasi Operasional `[Perlu Konfirmasi]`:** Apakah `sp_tandai_alpha` (penandaan karyawan alpha otomatis), pembersihan `kunci_outlet`, dan backup MySQL harian dijalankan lewat cron VPS eksternal atau belum dikonfigurasi sama sekali.
4. **Integrasi Mail / Notifikasi / Queue `[Perlu Konfirmasi]`:** Apakah memang tidak dibutuhkan di v1.0 atau ada rencana notifikasi email/WA otomatis.
5. **Ruang Lingkup Akses Role `admin` `[Perlu Konfirmasi]`:** Di kode saat ini `admin` dapat mengakses semua outlet (`canAccessOutlet` = `true`), apakah ini sesuai kebijakan bisnis atau `admin` seharusnya dibatasi per outlet tertentu.
6. **Kebijakan Pembatalan Pesanan dari Android `[Perlu Konfirmasi]`:** Di Android `HistoryScreen` menyediakan tombol Batalkan Pesanan, sementara di Web `Izin.php` melarang kasir membatalkan pesanan. Apakah kasir memang dilarang batal di Android juga, atau perlu otorisasi PIN/Owner?
7. **Status Uncommitted Changes Android (`FormatUtils.kt`, `StokShiftScreen.kt`, `FormatUtilsTest.kt`) `[Perlu Konfirmasi]`:** Apakah perubahan presisi stok 3 desimal ini siap dilanjut untuk dilengkapi (`KPI Ada Selisih`, `ThermalPrinterManager.angkaStok`, guard `NaN/Infinite`) lalu di-commit dalam siklus workflow berikutnya.
8. **Nasib `AGENT.md` Lama & Mirror `AGENTS.md` di Repo Android `[Perlu Konfirmasi]`:** Apakah `web/AGENT.md` lama ingin dihapus setelah `AGENTS.md` + `.agents/AGENTS.md` aktif, dan apakah repo Android (`d:\developer\android\kebab\android`) perlu `AGENTS.md` khusus atau cukup mengacu pada pusat `.agents/` di repo `web`.
