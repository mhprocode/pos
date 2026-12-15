# Spec — Galeri Menu Landing Page Dinamis & CRUD Owner

- **Slug:** `2026-12-15-2240-galeri-landing-dinamis`
- **Tanggal:** 2026-12-15 22:40 WIB
- **Repo:** `c:\laragon\www\kebab-app\web`

---

## 1. Tujuan
Mengubah bagian **"Sajian kami — Galeri menu"** di halaman depan publik (`/`) dari array statis di Blade menjadi dinamis dari tabel `galeri_landing`, lengkap dengan CRUD khusus **Owner** di tab baru pada halaman **Pengaturan** (`/pengaturan`).

---

## 2. Desain & Aturan
1. **Tabel `galeri_landing` (Forward-Only Migration):**
   - Kolom: `id`, `judul` (`varchar(100)`), `kategori` (`varchar(60)`), `foto` (`varchar(255)`), `crop` (`boolean default false`), `urutan` (`integer default 0`), `aktif` (`boolean default true`), `dibuat_pada`, `diubah_pada`.
   - Saat migrasi berjalan, 6 item default (`brand/galeri/...`) langsung di-seed bila tabel masih kosong agar halaman depan tetap tampil utuh.
2. **Keamanan & Akses:**
   - Seluruh rute `web.pengaturan.galeri.*` berada di dalam grup `pengaturan` yang otomatis `owner-only` oleh `App\Support\Izin` (`admin` & `kasir` mendapat HTTP `403`).
   - Upload foto memakai `App\Support\FotoProduk::simpan($file, $id, 'galeri')` yang memvalidasi `image|mimes:jpg,jpeg,png,webp|max:4096` dan me-re-encode aman ke WebP/JPEG.
   - `FotoProduk::hapus()` hanya menghapus file di `storage/public` (tidak menghapus asset bawaan `brand/...`).
   - Setiap aksi CRUD dicatat ke `JejakAudit::catat()`.
3. **Landing Page (`LandingController` & `landing/index.blade.php`):**
   - Mengambil `GaleriLanding::where('aktif', true)->orderBy('urutan')->orderBy('id')->get()`.

---

## 3. Acceptance Criteria
1. Tabel `galeri_landing` ada di DB dengan 6 data awal.
2. `owner` dapat melihat tab **Galeri Landing** di `/pengaturan`, menambah, mengedit (termasuk ganti foto), toggle aktif/nonaktif, dan menghapus item galeri.
3. `admin` dan `kasir` ditolak (`403`) saat mencoba mengakses endpoint CRUD galeri.
4. Halaman depan `/` menampilkan daftar dari `galeri_landing` yang `aktif = true` sesuai urutan.
5. `GaleriLandingTest` + `BerandaPublikTest` + `MatriksPeranTest` lulus dan `vendor/bin/pint --dirty` bersih.
