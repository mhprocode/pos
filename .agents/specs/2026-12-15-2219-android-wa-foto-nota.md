# Spec — Kirim Nota Foto (PNG) atau Teks ke WhatsApp di Android POS

- **Slug:** `2026-12-15-2219-android-wa-foto-nota`
- **Tanggal:** 2026-12-15 22:19 WIB
- **Repo:** `d:\developer\android\kebab\android`

---

## 1. Tujuan
Menambahkan pilihan format **Kirim Foto Nota (PNG)** di samping **Kirim Teks (Langsung ke Nomor WA)** saat kasir menekan tombol kirim WhatsApp di `SuccessScreen` dan `HistoryScreen`.

---

## 2. Desain & Aturan
1. **Opsi B (Pilih Format):** Saat kasir menekan **Kirim WA** (`SuccessScreen`) atau **WhatsApp** (`HistoryScreen`), tampilkan dialog pemilihan:
   - **Foto Nota (Gambar PNG):** Render teks struk thermal (`ThermalPrinterManager.buildReceiptText`) menjadi gambar PNG putih-hitam bersih via `android.graphics.Canvas` (font monospace), simpan ke `cacheDir/struk/`, lalu bagikan via `FileProvider` (`Intent.ACTION_SEND`, `image/png`). Jika nomor HP pelanggan ada, salin nomor ternormalisasi (`62...`) ke clipboard agar kasir mudah mem-paste di WA.
   - **Teks (Langsung ke Nomor WA):** Pertahankan perilaku eksisting (`api.whatsapp.com/send?phone=...&text=...` atau fallback chooser `text/plain`).
2. **Prinsip Ponytail:** Pakai `android.graphics.Canvas` + `FileProvider` (`androidx.core.content.FileProvider` yang sudah ada di `androidx.core`) tanpa dependensi library eksternal baru, dan satukan logika share yang sebelumnya terduplikasi antara `SuccessScreen` dan `HistoryScreen` ke `StrukShareHelper.kt`.

---

## 3. Acceptance Criteria
1. `FileProvider` terdaftar di `AndroidManifest.xml` dengan `res/xml/file_paths.xml` menunjuk ke `cache-path` `struk/`.
2. `StrukShareHelper.renderStrukBitmap()` menghasilkan `Bitmap` putih-hitam valid dan `simpanStrukPng()` menghasilkan file PNG non-kosong + `Uri` `content://` yang valid.
3. `SuccessScreen` dan `HistoryScreen` menampilkan dialog pilih format (Foto Nota vs Teks) dan tidak lagi menduplikasi kode share WA.
4. `.\gradlew.bat testDebugUnitTest --no-daemon` lulus 100% termasuk `StrukShareHelperTest`.
