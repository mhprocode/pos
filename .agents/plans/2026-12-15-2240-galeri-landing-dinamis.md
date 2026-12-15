# Plan — Galeri Menu Landing Page Dinamis & CRUD Owner

- **Spec:** `.agents/specs/2026-12-15-2240-galeri-landing-dinamis.md`
- **Slug:** `2026-12-15-2240-galeri-landing-dinamis`

---

## Checklist Implementasi

- [x] **Langkah 1 — Migrasi `galeri_landing`, Model `GaleriLanding`, & Dukungan `FotoProduk`**
  - Buat forward-only migration `database/migrations/2026_12_15_000003_buat_tabel_galeri_landing.php` + seed 6 foto awal; jalankan `php artisan migrate --force`.
  - Buat `app/Models/GaleriLanding.php`.
  - Perluas `App\Support\FotoProduk::simpan()` agar mendukung parameter `$dir = self::DIR` dan `hapus()` mengabaikan `brand/`.

- [x] **Langkah 2 — Rute, `PengaturanController` CRUD & Tab UI di `/pengaturan`**
  - Tambah rute `web.pengaturan.galeri.{store,update,toggle,destroy}` di `routes/web.php`.
  - Tambah method `storeGaleri`, `updateGaleri`, `toggleGaleri`, `destroyGaleri` di `PengaturanController.php` + kirim `$galeriList` dari `index()`.
  - Tambah tab **Galeri Landing** (`tabGaleri`) beserta form tambah, daftar kartu/tabel, modal edit, toggle, dan hapus di `resources/views/pengaturan/index.blade.php`.

- [x] **Langkah 3 — Sambungkan `LandingController` & `landing/index.blade.php`**
  - Kirim `$galeriMenu` dari `LandingController::index()`.
  - Hapus array hardcoded `@php $galeriMenu = [...] @endphp` di `resources/views/landing/index.blade.php` dan gunakan `$foto->foto_url`, `$foto->judul`, `$foto->kategori`, `$foto->crop`.

- [x] **Langkah 4 — Testing, Pint, Audit Diff & Handoff Log**
  - Buat `tests/Feature/GaleriLandingTest.php` dan jalankan PHPUnit + `vendor/bin/pint --dirty`.
  - Tulis Handoff Log di `.agents/logs/2026-12-15-2240-galeri-landing-dinamis.md`.
