# AGENTS.md — Standar Kerja AI, Arsitektur & Keselamatan Proyek Kebab Bang Amir

> **Dokumen ini adalah sumber kebenaran tunggal (Single Source of Truth) untuk seluruh Agen AI dan pengembang.**
> File `AGENTS.md` (root repo) dan `.agents/AGENTS.md` **WAJIB selalu identik byte-for-byte**. Setiap perubahan harus disinkronkan ke kedua file sekaligus.
> *(Catatan: `AGENT.md` lama di root repo bersifat usang/legacy; acuan resmi adalah `AGENTS.md` ini.)*

---

## 1. Gambaran Proyek & Tech Stack Riil

**Kebab Bang Amir** adalah sistem terpadu **POS (Point of Sale)** dan **ERP Operasional** multi-outlet yang mencakup dua repositori dalam ekosistem yang sama:

### A. Backend, Web Backoffice, Landing Publik & REST API v1 (`c:\laragon\www\kebab-app\web`)
- **Runtime & Framework:** PHP `^8.3` (Laragon lokal: `C:\laragon\bin\php\php-8.3.13-Win32-vs16-x64\php.exe` / `php-8.4.1-nts-Win32-vs17-x64\php.exe`), Laravel `^13.17`, Laravel Sanctum `^4.0`, Tinker `^3.0`.
- **Database:** MySQL 8.x InnoDB (`kabab`) dengan **43 tabel domain**, **25 Database Views**, dan **15 Stored Procedures** (0 Triggers). Tipe data finansial `DECIMAL(14,2)` dan stok `DECIMAL(14,3)`.
- **Frontend Web:** Blade SSR, Tailwind CSS `^4.0` (`@tailwindcss/vite`), Vite `^8.0`, Vanilla JS ES Modules (`resources/js/admin.js` + `resources/js/modules/`), DataTables.net `^3.0` Server-Side (`App\Support\ServerTable`), Flatpickr, SweetAlert2, TomSelect, FontAwesome Free 7.
  - *Catatan penting:* **Tidak memakai** Alpine.js, Chart.js, DomPDF, maupun Maatwebsite Excel (ekspor menggunakan `fputcsv`, HTML `.xls`, dan print HTML browser).
- **Testing & Linting:** PHPUnit `^12.5`, Laravel Pint `^1.27`, Node built-in test runner (`npm test`), audit CSS (`npm run audit:css`).

### B. Aplikasi Kasir Mobile — Android POS (`d:\developer\android\kebab\android`)
- **Toolchain:** Kotlin `2.4.20`, AGP `9.4.1`, Gradle `9.6.0`, Java 17, `minSdk 26`, `compileSdk/targetSdk 37`, `applicationId: id.bang_amir.kebab`.
- **Arsitektur & Library:** Jetpack Compose (Material3) + Navigation Compose, MVVM (`AndroidViewModel` + `StateFlow`) + Repository (`AppRepository` / `AppRepositoryImpl`), Retrofit `3.0` + Gson + OkHttp `5.5`.
- **Hardware & Penyimpanan:** `AndroidKeyStore` AES-256-GCM (`TokenAman`), `SharedPreferences` (`SessionManager`, `PenyimpananLokal` antrean offline maks 50), Bluetooth SPP RFCOMM ESC/POS & TSPL (`ThermalPrinterManager`), `LocationManager` natif (GPS absensi).
- **Testing:** JUnit 4, `kotlinx-coroutines-test`, Robolectric `4.17`, Compose UI Test.

---

## 2. Aturan Bisnis Invarian & Konvensi Domain (WAJIB DIPATUHI)

1. **Bahasa Domain Indonesia:** Pertahankan istilah domain di database, model, route, dan kode (`pesanan`, `bahan`, `stok_bahan`, `stok_shift`, `kas_shift`, `outlet`, `karyawan`, `pengguna`, `penggajian`, `kasbon`, `mutasi_stok`, `transfer_stok`). Jangan menerjemahkan nama tabel/kolom ke Bahasa Inggris.
2. **BR-01 — Tanggal Bisnis Offset `-4 Jam`:** Operasional F&B melewati tengah malam. Rumus mutlak: `DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR))`. Transaksi pukul 00:00–03:59 WIB masuk tanggal bisnis hari sebelumnya. Jangan gunakan `now()->toDateString()` atau `date('Y-m-d')` polos untuk query omset/shift/penjualan, dan pastikan timezone aplikasi selaras dengan WIB (`Asia/Jakarta` / `+07:00`).
3. **BR-02 — Stored Procedures untuk Mutasi Finansial & Stok:** Logika kritis (`sp_bayar_pesanan`, `sp_batalkan_pesanan`, `sp_nomor_struk`, `sp_hitung_total_pesanan`, `sp_terima_pembelian`, `sp_proses_transfer`, `sp_buka_stok_shift`, `sp_hitung_stok_shift`, `sp_tutup_stok_shift`, `sp_catat_mutasi_stok`, `sp_clock_in`, `sp_clock_out`, `sp_tandai_alpha`, `sp_hitung_penggajian`, `sp_finalkan_penggajian`) berada di MySQL InnoDB. Jangan menghapus atau mengganti SP dengan Eloquent mentah tanpa Spec & persetujuan user.
4. **BR-03 — Wajib `DatabaseProcedureService` untuk SP:** Selalu panggil SP melalui `App\Services\DatabaseProcedureService::statement()` agar mendapat retry otomatis pada Deadlock (`1213`) & Lock Timeout (`1205`) serta translasi error Bahasa Indonesia. Hindari `DB::statement('CALL ...')` langsung dan hindari membungkus SP yang memiliki `START TRANSACTION/COMMIT` internal di dalam `DB::beginTransaction()` luar.
5. **BR-04 — Sanitasi Nominal Manusia (`cleanNumber` / `bersihkanNominal`):** Input angka format Indonesia (`"50.000"`, `"2,5"`) wajib dibersihkan sebelum `$request->validate()` pada semua controller keuangan/stok/pembelian/kasbon/bonus/POS.
6. **BR-05 — Idempotensi `kunci_unik`:** Setiap transaksi POS (online maupun antrean offline `/api/v1/pesanan/bulk`) memakai UUID `kunci_unik` dan wajib terikat pada `outlet_id` yang sah.
7. **BR-06 — Plafon Diskon & Promo:** Diskon manual divalidasi oleh `App\Support\Diskon` (ambang alasan default 5%, plafon kasir/admin default 10%, di atas plafon khusus `owner`). Promo resmi yang ditetapkan owner tidak boleh terhambat oleh plafon diskon manual kasir.
8. **BR-07 — Matriks Otorisasi (`App\Support\Izin`) & Konsistensi Web vs API:** Setiap rute web baru wajib didaftarkan eksplisit di `App\Support\Izin` (`BACA` & `TULIS`). Endpoint API sensitif (mis. pembatalan pesanan) wajib menegakkan batasan peran yang konsisten dengan Web serta memverifikasi `canAccessOutlet()` dan status `$user->aktif`.
9. **BR-08 — Gerbang PIN Outlet (`ButuhKunciOutlet`):** Mutasi data cabang & layar kasir web memerlukan sesi `kunci_outlet` aktif (15 menit). Perubahan/pencabutan PIN wajib memutus seluruh sesi aktif outlet terkait.
10. **Kontrak Lintas Repo (Web ↔ Android):** Setiap perubahan payload/response `/api/v1/*` atau format nominal/presisi stok wajib memeriksa dampak pada `ApiService.kt`, `Models.kt`, dan `FormatUtils.kt` di repo Android.

---

## 3. Continuation Rule & Aturan Audit Trail (WAJIB DI AWAL SESI)

### A. Continuation Rule
Sebelum memulai task apa pun (analisis, perbaikan bug, atau fitur baru), **SELALU** lakukan langkah berikut terlebih dahulu:
1. Periksa file terbaru di `.agents/logs/` untuk memahami riwayat keputusan, audit, dan backlog terakhir.
2. Periksa `.agents/plans/` dan `.agents/specs/` apakah ada rencana yang belum selesai.
3. Jalankan `git status -sb` dan `git log -n 10 --oneline` pada repo yang relevan (`web` dan/atau `android`) agar tidak mengulang pekerjaan dari nol atau menimpa perubahan yang sedang berlangsung.

### B. Path Override & Audit Trail
- **Path Override:** Seluruh dokumen kerja AI **WAJIB** disimpan di folder berikut — **BUKAN** di folder default skill lain (`docs/plans/`, `.docs/`, `scratch/`, dll.):
  - Spec: `.agents/specs/<YYYY-MM-DD-HHMM>-<nama-task>.md`
  - Plan: `.agents/plans/<YYYY-MM-DD-HHMM>-<nama-task>.md`
  - Handoff / Audit Log: `.agents/logs/<YYYY-MM-DD-HHMM>-<nama-task>.md`
- **Append-Only (Immutability):** **JANGAN PERNAH menghapus atau menimpa file lama** di `.agents/specs/`, `.agents/plans/`, maupun `.agents/logs/`. Setiap task baru wajib memakai slug tanggal-waktu konsisten `<YYYY-MM-DD-HHMM>-<nama-task>.md` di ketiga folder.

---

## 4. Mandatory 7-Stage Workflow

Setiap fitur baru, refactor, atau perbaikan bug non-trivial **WAJIB** mengikuti 7 tahap berurutan berikut:

1. **Tahap 1 — Brainstorming:**
   - Rumuskan ringkasan masalah berbasis fakta kode.
   - Ajukan **minimal 2 opsi solusi** lengkap dengan trade-off (kompleksitas, risiko regresi, dampak DB/API/Android) + **1 rekomendasi**.
   - **Tanyakan dan tunggu konfirmasi user** sebelum menebak keputusan arsitektur atau aturan bisnis.
2. **Tahap 2 — Menulis Spec (`.agents/specs/<slug>.md`):**
   - Muat: Tujuan, Scope In / Scope Out, Backlog opsi yang ditunda, Asumsi, Dampak DB/API/Android, dan Acceptance Criteria terukur.
   - Spec harus cukup jelas sehingga **fresh agent** yang belum tahu konteks sebelumnya dapat memahaminya utuh.
3. **Tahap 3 — Menulis Plan (`.agents/plans/<slug>.md`):**
   - Pecah implementasi menjadi langkah-langkah atomik berformat checklist `- [ ]`.
   - Sertakan **testing plan inline** (unit/feature/regression test) dan **perintah verifikasi** pada setiap langkah.
4. **Tahap 4 — Eksekusi Plan:**
   - Kerjakan satu langkah demi satu langkah secara berurutan.
   - Perbarui checklist `- [ ]` menjadi `- [x]` di file plan saat tiap langkah tuntas dan terverifikasi.
   - Ikuti konvensi codebase yang ada; jangan membuat perubahan di luar scope spec.
5. **Tahap 5 — Testing:**
   - Tulis dan jalankan automated test yang **non-destruktif terhadap data live**.
   - Jalankan test suite yang relevan (`phpunit`, `npm test`, `gradlew testDebugUnitTest`) untuk memastikan **nol regresi**.
6. **Tahap 6 — Audit & Review Independen:**
   - Lakukan review menyeluruh terhadap `git diff` dibandingkan dengan Spec & Plan.
   - Periksa edge case, OWASP Top 10, IDOR, Broken Access Control, XSS, SQLi, CWE-209, race condition, integritas transaksi, dan Prinsip Ponytail.
7. **Tahap 7 — Serah Terima / Handoff Log (`.agents/logs/<slug>.md`):**
   - Catat: ringkasan yang dikerjakan, file yang diubah, keputusan penting, hasil verifikasi/test, hal yang perlu direview / backlog masa depan, status `git status`/`git diff --stat`, dan catatan Prinsip Ponytail.

*(Pengecualian micro-fix trivial seperti typo 1 baris tetap wajib diverifikasi dan dicatat singkat bila menyentuh logika bisnis.)*

---

## 5. Prinsip Ponytail (Anti-Overengineering)

> *"The best code is the code you never wrote."*

Saat merancang solusi, terapkan **Tangga Solusi** dari atas ke bawah — berhenti di anak tangga paling awal yang menyelesaikan masalah secara aman:
1. **YAGNI:** Apakah fitur/abstraksi ini benar-benar dibutuhkan sekarang? Jika tidak, catat di backlog Spec dan jangan bangun dulu.
2. **Kode Eksisting:** Manfaatkan helper/service yang sudah ada (`DatabaseProcedureService`, `ServerTable`, `Izin`, `Diskon`, `KunciOutlet`, `JejakAudit`, `FotoProduk`, `cleanNumber`, `FormatUtils`).
3. **Fitur Bawaan Framework:** Gunakan fitur bawaan Laravel (`throttle`, `FormRequest`, `DB::transaction`, `lockForUpdate`, `ValidationException`) atau Jetpack Compose / Kotlin stdlib.
4. **Package Terpasang:** Gunakan library yang sudah ada di `composer.json`, `package.json`, atau `libs.versions.toml` sebelum menambah dependensi baru.
5. **Solusi Minimum Aman:** Tulis kode baru seminimal mungkin, mudah dibaca, tanpa lapisan abstraksi spekulatif (hindari service/repository/interface berlapis yang hanya dipakai 1 tempat).

**Batas Tegas Kesederhanaan:** Prinsip Ponytail **TIDAK PERNAH** menjadi alasan untuk mengurangi:
- Validasi input & sanitasi nominal (`cleanNumber` / `bersihkanNominal`),
- Integritas transaksi database (`DB::transaction`, `lockForUpdate`, SP + `DatabaseProcedureService`),
- Kontrol keamanan (RBAC/`Izin`, cek peran API, IDOR `canAccessOutlet`, pencegahan XSS/SQLi/CWE-209/Open Redirect, rate limiting, jejak audit).

---

## 6. Pemisahan Peran Multi-Agent (Standar Operasional)

Untuk menjaga objektivitas audit dan mencegah *confirmation bias*, proyek ini menerapkan pemisahan peran (dapat dijalankan pada sesi/chat terpisah):

| Peran | Tanggung Jawab | Batasan Tegas |
|---|---|---|
| **Chat Planner / Auditor / Analyst** | Brainstorming, menyusun Spec (`.agents/specs/`), menyusun Plan (`.agents/plans/`), Re-Audit, dan **Audit Independen** pasca-eksekusi. | Tidak mengeksekusi perubahan kode produksi sekaligus mengaudit pekerjaannya sendiri pada task besar. |
| **Chat Eksekutor** | Mengeksekusi Plan langkah demi langkah, update checklist `- [x]`, menjalankan formatter/linter & test suite, dan menulis Handoff Log (`.agents/logs/`). | **DILARANG `git commit`, `git push`, atau `git merge`** sebelum hasil kerja diaudit secara independen dan disetujui user. |
| **QA Browser Agent (Playwright)** | Menjalankan uji E2E non-destruktif terhadap alur kritis web (login, PIN outlet, POS kasir, stok shift, kas shift, laporan, RBAC 403) sebelum rilis. | Hanya gunakan data uji terisolasi/non-destruktif; dilarang memodifikasi data transaksi produksi riil. |

---

## 7. Standar Formatting, Testing, Keamanan & Tooling

### A. Formatting & Linting
- **PHP (Laravel Web):** Jalankan `vendor/bin/pint` (atau `vendor/bin/pint --dirty` untuk file yang disentuh) sebelum menyelesaikan eksekusi.
- **CSS / Frontend:** Jalankan `npm run audit:css` dan pastikan `npm run build` sukses tanpa error bila menyentuh `resources/css/` atau `resources/js/`.
- **Android (Kotlin):** Pertahankan style idiomatik Kotlin/Compose, hindari `!!` (force-unwrap), dan pastikan kompilasi debug bersih (`.\gradlew compileDebugKotlin`).

### B. Testing
- **Web PHPUnit:**
  ```powershell
  # Contoh menggunakan PHP Laragon (sesuaikan jika php sudah di PATH)
  & "C:\laragon\bin\php\php-8.3.13-Win32-vs16-x64\php.exe" artisan test
  & "C:\laragon\bin\php\php-8.3.13-Win32-vs16-x64\php.exe" artisan test --filter=MatriksPeranTest
  ```
  - **PERINGATAN KRITIS:** **JANGAN gunakan trait `DatabaseTransactions`** pada test yang memanggil Stored Procedure (karena SP melakukan `COMMIT` internal dan akan membocorkan data tes).
  - Semua Feature/Unit test wajib mewarisi `Tests\TestCase` yang memiliki mekanisme pemulihan snapshot — dan **sangat diprioritaskan** memisahkan `phpunit.xml` ke database khusus testing (`kabab_testing`) agar terisolasi total dari DB `kabab`.
- **Web JS Unit Test:** `npm test` (`node --test "tests/js/*.test.mjs"`).
- **Android Unit Test:** `.\gradlew testDebugUnitTest` (di `d:\developer\android\kebab\android`). Setiap ViewModel test **WAJIB** menyuntikkan `RepositoryPalsu` (dilarang memicu panggilan HTTP nyata ke server produksi saat unit test!).

### C. Checklist Keamanan Wajib (Audit Gate)
1. **Akses & IDOR:** Verifikasi peran (`Izin` + role check API), `canAccessOutlet()`, kepemilikan relasi parent-child (`detail->penggajian_id == $id`, `opsi` milik `produk_id`, `kunci_unik` milik outlet sah), dan status `$user->aktif`.
2. **Auth & Sesi:** Rate limiting (`throttle`) pada login & PIN; pencabutan token Sanctum & session saat reset password/nonaktifkan akun; pencabutan seluruh sesi `kunci_outlet` untuk outlet saat PIN diubah; logout hanya `POST`.
3. **Input & Output:** Validasi ketat + `cleanNumber`; larang `{!! !!}` tak tersanitasi di Blade; gunakan `escapeHtml()` di manipulasi DOM JS; sanitasi karakter formula CSV (`=`, `+`, `-`, `@`); whitelist nama file pada header `Content-Disposition`; validasi host/origin ketat pada redirect.
4. **CWE-209:** Dilarang mengembalikan `$e->getMessage()`, stack trace, atau raw SQL/HTML error ke response API/UI. Catat detail ke `Log::error/warning` dan tampilkan pesan Bahasa Indonesia yang aman.
5. **Android Security:** Pastikan `isMinifyEnabled = true` (+ keep rules lengkap) untuk rilis, tidak ada cleartext HTTP di release `network_security_config`, tidak ada log password di OkHttp, dan `kebab_pos_lokal.xml` masuk aturan exclude backup.

### D. Integrasi `graphify`
- Status saat audit awal (`2026-12-15`): **`graphify` belum terpasang** di environment lokal.
- Jika di kemudian hari `graphify` dipasang, jalankan indeksasi graf sebelum melakukan refactor lintas-modul agar seluruh pemanggil (controller, SP, view, API consumer) terpetakan sebelum pengeditan.

---

## 8. Aturan Keselamatan Data & Deployment (KRITIS — Proyek ~90% / Pra-Produksi)

### A. Larangan Mutlak pada Database Berisi Data Riil
**DILARANG KERAS** menjalankan perintah berikut terhadap database dev/staging/produksi yang menyimpan data riil:
- `php artisan migrate:fresh`
- `php artisan migrate:reset`
- `php artisan migrate:refresh`
- `php artisan db:wipe`
- `php artisan db:seed` yang bersifat destruktif atau menulis akun default (`password123`) ke produksi
- `DROP TABLE`, `TRUNCATE TABLE`, atau `ALTER TABLE` yang menghapus kolom/data tanpa backup terverifikasi dan migrasi aman (*forward-only migration*).

Aturan tambahan keselamatan:
- Jangan pernah menghentikan paksa (`Ctrl+C` / kill) proses `php artisan test` selama `phpunit.xml` masih mengarah ke DB `kabab` agar `tearDown()` tuntas memulihkan snapshot.
- Pastikan `public/hot` tidak pernah ikut terunggah ke server produksi.
- Jangan commit file biner besar (`web.zip`, `*.apk`, `*.aab`), file log (`build_*.log`), skrip sementara (`scratch/`), maupun file `.env`.

### B. Profil Server Produksi & Deployment `[Perlu Konfirmasi User]`

> **Instruksi:** Lengkapi bagian ini setelah konfirmasi dari user; jangan berasumsi sebelum dikonfirmasi.

| Parameter | Nilai / Konfigurasi |
|---|---|
| **Domain / URL Produksi** | `[Perlu Konfirmasi User]` *(terdeteksi di Android: `https://kebab.mhcode.biz.id/api/v1/`)* |
| **Branch Produksi (Deploy) vs Development** | `[Perlu Konfirmasi User]` *(saat ini hanya `main` di kedua repo)* |
| **Lingkungan Server (VPS / Panel: aaPanel, cPanel, Forge, Nginx/Apache)** | `[Perlu Konfirmasi User]` *(terlihat `nginx-kebab.conf` di folder parent `c:\laragon\www\kebab-app`)* |
| **User Linux, Group & Permission (`storage/`, `bootstrap/cache/`)** | `[Perlu Konfirmasi User]` |
| **Lokasi Database Produksi & Mekanisme Backup (`mysqldump` / jadwal)** | `[Perlu Konfirmasi User]` |
| **Alur Deployment (`deploy.sh`, git pull, migrate, optimize, queue restart)** | `[Perlu Konfirmasi User]` |
| **Jadwal Cron / Laravel Scheduler (`sp_tandai_alpha`, pembersihan sesi)** | `[Perlu Konfirmasi User]` |
| **Distribusi APK / AAB Android (Play Store / Sideload internal)** | `[Perlu Konfirmasi User]` |

---

## 9. Peta Skill (`.agents/skills/`)

Status pemeriksaan awal (`2026-12-15`): Direktori `.agents/skills/` belum ada di repo proyek dan `$env:USERPROFILE\.agents\skills` masih kosong.

### A. Skill Metodologi Inti (Wajib Dipasang)
1. `using-superpowers` — Orkestrasi pemakaian skill secara disiplin sebelum eksekusi.
2. `brainstorming` — Eksplorasi opsi solusi, trade-off, dan konfirmasi keputusan sebelum coding.
3. `writing-plans` — Penyusunan Spec & Plan atomik di `.agents/{specs,plans}/`.
4. `executing-plans` — Eksekusi langkah demi langkah sesuai checklist Plan tanpa scope creep.
5. `subagent-driven-development` — Delegasi paralel/terisolasi untuk audit dan tugas besar.
6. `test-driven-development` — Tulis test gagal lebih dulu sebelum perbaikan bug/fitur baru.
7. `testing-best-practices` — Desain test isolatif, non-destruktif, tanpa ketergantungan jaringan/DB live.
8. `systematic-debugging` — Investigasi akar masalah berbasis bukti sebelum menambal gejala.
9. `verification-before-completion` — Bukti konkret (test pass, pint clean, diff audit) sebelum klaim selesai.
10. `requesting-code-review` — Persiapan diff & checklist review independen antar peran.
11. `ponytail` — Anti-overengineering sesuai Tangga Solusi.
12. `ponytail-review` — Audit kesederhanaan & penghapusan abstraksi tidak perlu pada diff.
13. `security-audit` — Audit OWASP, IDOR, Broken Access Control, XSS, CWE-209, dan konfigurasi rilis.
14. `finishing-a-development-branch` — Finalisasi bersih (verifikasi akhir, handoff log, kesiapan merge/rilis).

### B. Skill Teknis Stack-Spesifik (Direkomendasikan Sesuai Hasil Audit Fase 1)
1. **Laravel 13 & Sanctum Security/Architecture** (`laravel-best-practices` / `laravel-sanctum-auth`): Pola middleware, FormRequest, rate limiting, token lifecycle, dan RBAC/Policy.
2. **MySQL 8 Stored Procedures, Views & Data Integrity** (`mysql-stored-procedures-integrity`): Penanganan transaksi InnoDB, `FOR UPDATE`, cursor `NOT FOUND` handler, FK constraints, dan optimasi view laporan.
3. **Tailwind CSS v4, Blade & Vanilla JS / DataTables** (`tailwind-blade-frontend`): Sanitasi DOM (`escapeHtml`), konsistensi desain `theme.css` (`pos-btn`, `pos-badge`, `pos-card`), dan server-side DataTables.
4. **Kotlin, Jetpack Compose & Offline-First Android POS** (`android-compose-offline-pos`): State management `StateFlow`, coroutines structured concurrency, Android Keystore, R8/ProGuard, dan integrasi Bluetooth ESC/POS.
5. **QA Browser E2E Non-Destruktif** (`playwright-e2e-qa`): Otomasi verifikasi alur kasir, kunci PIN, dan matriks 403 lintas peran sebelum rilis.
6. **Codebase Dependency Mapping** (`graphify`, opsional): Pemetaan graf dependensi saat melakukan refactor lintas-modul besar.
