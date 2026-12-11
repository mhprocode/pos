# 🤖 AGENT.md — Panduan Resmi Pengembangan & Konteks Sistem Kebab Bang Amir
**Dokumen Referensi Arsitektur, Logika Bisnis, & Panduan Agen AI (Antigravity / Coding Assistant)**

---

## 📌 1. OVERVIEW & MISI SISTEM

**Kebab Bang Amir** adalah sistem terpadu *Point of Sale (POS)* dan *Enterprise Resource Planning (ERP)* operasional untuk jaringan bisnis kuliner cepat saji (*Quick-Service Restaurant / QSR*) berbasis multi-cabang (*multi-outlet*).

### Misi Inti Sistem:
1. **Pencegahan Kebocoran (Loss & Fraud Prevention)**: Rekonsiliasi ganda setiap shift kerja (laci kas tunai & fisik bahan baku resep).
2. **Otomatisasi HPP & Inventori Resep (BOM)**: Pemotongan stok bahan mentah otomatis per porsi pesanan berdasarkan resep standar, varian tambahan (*extra cheese*), dan pengecualian bahan (*tanpa sayur*).
3. **Sentralisasi Operasional Multi-Outlet**: Pengawasan performa konsolidasi seluruh cabang vs pemantauan mikro cabang mandiri.
4. **Siklus Penggajian Berbasis Kehadiran**: Perhitungan gaji otomatis yang menghubungkan absensi staf, toleransi keterlambatan, kasbon, dan bonus penjualan.
5. **Integritas Finansial**: Laporan Laba Rugi riil (Pendapatan Kotor - HPP Resep - OPEX = Laba Bersih) berbasis aturan khusus **Tanggal Bisnis** F&B.

---

## 🛠️ 2. TECH STACK & LINGKUNGAN PENGEMBANGAN

| Komponen | Teknologi | Keterangan & Konfigurasi Utama |
|---|---|---|
| **Bahasa Pemrograman** | PHP 8.3+ | Menggunakan fitur *strict types*, *constructor promotion*, dan *match expressions*. |
| **Framework Backend** | Laravel 12.x / 13.x | Arsitektur MVC Monolith + API Sanctum. |
| **Basis Data** | MySQL 8.x (InnoDB) | Mengandalkan *Stored Procedures, Triggers, & Views* untuk integritas ACID. |
| **Autentikasi** | Laravel Sanctum & Session | Web Session untuk portal manajemen; Sanctum Token untuk terminal POS / tablet. |
| **Frontend Styling** | Tailwind CSS v4 | `@tailwindcss/vite` dengan konfigurasi palet POS ramah layar sentuh. |
| **UI Interaktivitas** | Alpine.js 3.x | Manajemen state reaktif ringan tanpa beban Single Page Application (SPA). |
| **Komponen Data** | DataTables.net (Server-Side) | `App\Support\ServerTable` untuk paginasi & filter dataset transaksi besar. |
| **Ekspor Dokumen** | DomPDF & PhpSpreadsheet | `barryvdh/laravel-dompdf` (Slip Gaji PDF) & `maatwebsite/excel` (Laporan CSV/Excel). |
| **Visualisasi Metrik** | Chart.js 4.x | Grafik tren omset harian 7 hari di Dashboard. |
| **Build Tools** | Vite 8.x | Kompilasi aset frontend via `npm run dev` / `npm run build`. |

---

## 📂 3. PETA ARSITEKTUR DIREKTORI (Repository Layout)

```
kebab-app/web/
├── app/
│   ├── Console/Commands/       # Perintah CLI Artisan & otomasi cron
│   ├── Enums/                  # Enumerasi status (PesananStatus, JenisBiaya)
│   ├── Exports/                # Driver ekspor Maatwebsite Excel/CSV
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Api/            # ⚠️ REST API v1 untuk Tablet/Terminal POS Kasir
│   │   │   └── Web/            # ⚠️ Portal Web Backoffice untuk Owner & Supervisor
│   │   └── Middleware/         # Gerbang Keamanan (Auth, Role, Izin, ButuhKunciOutlet)
│   ├── Models/                 # 42 Entitas Data Domain Bisnis Eloquent
│   ├── Services/               # DatabaseProcedureService (Deadlock retry & translasi pesan)
│   └── Support/                # Kelas Utilitas Bisnis: Izin, Diskon, JejakAudit, Angka, ServerTable
├── config/                     # Konfigurasi aplikasi Laravel
├── database/
│   ├── migrations/             # Migrasi skema tabel, stored procedures, & database views
│   └── seeders/                # Master Seeder (Outlet default, Shift, Bahan, Resep, Akun awal)
├── public/                     # Web root publik & aset terkompilasi
├── resources/
│   ├── css/                    # Tailwind CSS v4 & theme.css
│   ├── js/                     # Modul JS: format.js, pos.js, thermal-printer.js
│   └── views/                  # Blade templates modular per modul bisnis
├── routes/
│   ├── api.php                 # Rute API v1 terproteksi Sanctum (Prefix: /api/v1)
│   └── web.php                 # Rute Web Backoffice terproteksi Role & Izin Matrix
├── tests/
│   ├── Feature/                # 27 Berkas Pengujian Fitur Komprehensif (Pest / PHPUnit)
│   └── TestCase.php            # Basis pengujian dengan restorasi baris database master
└── .docs/
    ├── manual/                 # Seri Buku Panduan Pengguna Resmi (.md)
    └── images/                 # Screenshot antarmuka asli per peran pengguna
```

---

## 📖 4. KAMUS DOMAIN BISNIS & ENTITAS DATABASE

Gunakan istilah domain Bahasa Indonesia berikut secara konsisten saat membaca atau menulis kode:

### A. Entitas Transaksi & POS
* `pesanan`: Header transaksi penjualan (nomor struk, jenis pesanan, status: `draft`, `dibayar`, `batal`).
* `pesanan_item`: Item produk yang dibeli (harga satuan, subtotal, jumlah).
* `pesanan_item_opsi`: Modifikasi varian ekstra (*add-on* berbayar, misal: *Extra Cheese*).
* `pesanan_item_tanpa`: Pengecualian bahan (*exclusion*, misal: *Tanpa Bawang*). Menginstruksikan sistem agar **tidak memotong** stok bahan tersebut.
* `kunci_unik`: UUID unik idempotensi transaksi untuk mencegah order ganda saat jaringan putus.

### B. Entitas Resep & Inventori
* `bahan`: Master bahan mentah (nama, satuan unit, harga modal rata-rata HPP).
* `stok_bahan`: Saldo persediaan bahan per cabang (`outlet_id` + `bahan_id`).
* `resep_produk`: Komposisi bahan baku (*Bill of Materials/BOM*) per porsi menu produk.
* `mutasi_stok`: Buku besar kronologis arus keluar-masuk bahan (`penjualan`, `pembelian`, `transfer`, `koreksi`, `rusak`).
* `transfer_stok` & `transfer_stok_item`: Mutasi pemindahan bahan antar cabang outlet.

### C. Entitas Rekonsiliasi Shift & Loss Prevention
* `shift`: Master jam kerja cabang (*Pagi: 09:00-17:00*, *Malam: 16:30-00:30*).
* `kas_shift`: Pertanggungjawaban uang laci kasir (modal awal, total penjualan tunai, kas fisik tutup, selisih kas).
* `stok_shift` & `stok_shift_detail`: *Stock opname* bahan kritis per shift (stok awal, mutasi masuk/keluar, sisa fisik, selisih bahan).

### D. Entitas SDM, Payroll, & Keamanan
* `karyawan`: Profil staf (jabatan: kasir, cook, supervisor, upah pokok, status aktif).
* `absensi`: Catatan kehadiran kerja (*clock-in*, *clock-out*, status: `hadir`, `terlambat`, `alpha`).
* `kasbon`: Buku besar pinjaman darurat karyawan & riwayat angsuran.
* `aturan_bonus`: Target omset cabang untuk memicu bonus insentif staf.
* `penggajian` & `penggajian_detail`: Rekapitulasi gaji bulanan & slip gaji resmi.
* `kunci_outlet`: Rekaman status gembok layar cabang & master PIN 6-digit.
* `log_aktivitas`: Jejak audit forensik (siapa, kapan, aksi apa, nilai lama vs baru).

---

## ⚖️ 5. ATURAN BISNIS INVARIAN (CRITICAL BUSINESS RULES)

Setiap agen AI atau pengembang yang memodifikasi sistem ini **WAJIB MEMATUHI** aturan berikut:

### BR-01: Aturan Tanggal Bisnis (Offset -4 Jam) — PRD 13, BR-10
* Jam operasional kuliner berlangsung hingga larut malam (misal tutup pukul 00:30 atau 02:00 WIB).
* **Rumus Mutlak**:
  $$\text{Tanggal Bisnis} = \text{DATE}(\text{DATE\_SUB}(\text{NOW}(), \text{INTERVAL } 4 \text{ HOUR}))$$
* Transaksi yang terjadi antara pukul 00:00 hingga 03:59 subuh **HARUS DIANGGAP** sebagai omset dan tanggal bisnis hari sebelumnya. Jangan pernah menggunakan `now()->toDateString()` polos untuk query filter penjualan/omset!

### BR-02: Eksekusi Transaksi Finansial via Stored Procedure
* Modifikasi data menyangkut uang dan stok (pembayaran, pembatalan, terima PO, transfer stok, hitung stok shift) dieksekusi oleh Stored Procedure MySQL InnoDB (`sp_bayar_pesanan`, `sp_batalkan_pesanan`, `sp_terima_pembelian`, `sp_proses_transfer`, `sp_hitung_stok_shift`).
* **PENTING**: SP mengelola `START TRANSACTION` dan `COMMIT` sendiri di level database.

### BR-03: Penanganan Deadlock via `DatabaseProcedureService`
* Saat jam sibuk (*rush hour*), kasir simultan dapat memperebutkan kunci baris (*row lock*) pada tabel `stok_bahan`.
* Jangan memanggil raw `DB::statement()` secara sembarangan untuk transaksi pembayaran POS.
* **Gunakan selalu**:
  ```php
  use App\Services\DatabaseProcedureService;
  DatabaseProcedureService::statement('CALL sp_bayar_pesanan(?, ?, ?, ?)', [$id, $metode, $uang, $userId]);
  ```
  Layanan ini memiliki fitur *exponential backoff retry* otomatis untuk menangani MySQL Error `1213` (Deadlock) dan `1205` (Lock timeout), serta menerjemahkan pesan galat database ke Bahasa Indonesia.

### BR-04: Sanitasi Format Angka Manusia (`cleanNumber` / `bersihkanNominal`)
* Pengguna di Indonesia sering mengetik nominal dengan titik ribuan (misal: `"50.000"`).
* Jika langsung divalidasi dengan aturan Laravel `'uang_diterima' => 'numeric'`, string `"50.000"` akan dipotong menjadi angka **50** (lima puluh rupiah)!
* **Wajib**: Panggil `$this->bersihkanNominal($request)` sebelum menjalankan `$request->validate()` pada controller transaksi/pembayaran/diskon.

### BR-05: Idempotensi Transaksi (`kunci_unik`)
* Setiap permintaan pembuatan/pembayaran pesanan dari API POS menyertakan `kunci_unik` (UUID).
* Jika terjadi *network timeout* atau kasir menekan tombol bayar berulang kali, tangkap exception pelanggaran indeks unik `pesanan_kunci_unik_unique` dan kembalikan data pesanan yang sudah berhasil tanpa melempar error 500.

### BR-06: Kontrol Plafon Diskon Kasir & Otorisasi Owner
* Kasir dan Admin Outlet hanya berhak memberikan diskon manual maksimal **10%** dan wajib mengisi alasan.
* Diskon di atas 10% memerlukan otorisasi Owner atau input Master PIN. Seluruh pemberian diskon dicatat ke `log_aktivitas`. Divalidasi ketat oleh [App\Support\Diskon](file:///d:/laragon/www/kebab-app/web/app/Support/Diskon.php).

### BR-07: Matriks Otorisasi Rute (`App\Support\Izin`)
* Pintu masuk web diproteksi oleh middleware `role:owner,admin` dan `izin`.
* Menu **Pengaturan** (`web.pengaturan.*`) dan **Jejak Audit** (`web.log.*`) adalah **KHUSUS OWNER**. Admin yang mencoba mengakses wajib menerima respon HTTP **403 Forbidden**.
* Menu **Penggajian** (`web.karyawan.penggajian.*`): Admin hanya boleh melihat (*read-only*), hanya Owner yang boleh mengeksekusi hitung/finalisasi.

### BR-08: Proteksi Kunci Layar Outlet (`ButuhKunciOutlet`)
* Operasi tulis di backoffice web (koreksi stok, tambah bahan, ubah pesanan) diproteksi oleh status kunci outlet.
* Kunci terbuka selama **15 menit** setelah 6-digit PIN dimasukkan di layar `/kunci-outlet`.

---

## 🧪 6. ARSITEKTUR TESTING & KEAMANAN BASIS DATA UJI

Pengujian di repositori ini (`tests/TestCase.php`) berjalan di atas **basis data riil MySQL**, bukan SQLite *in-memory* palsu, karena fitur sistem sangat bergantung pada Stored Procedure dan Views MySQL.

### ⚠️ PERINGATAN KRITIS SAAT MENULIS TEST BARU:
1. **JANGAN GUNAKAN `DatabaseTransactions`**:
   Karena Stored Procedure (`sp_bayar_pesanan`) memanggil `COMMIT` sendiri, transaksi pembungkus rollback Laravel akan tertutup dan data tes akan bocor mengotori database!
2. **Mekanisme Restorasi Otomatis `TestCase.php`**:
   - `TestCase.php` mengambil *snapshot* isi tabel master (`stok_bahan`, `outlet`, `pengaturan`, dll.) sebelum tes dijalankan.
   - Pada `tearDown()`, tabel master dikembalikan ke kondisi awal per baris, dan baris-baris baru yang dibuat tes dibuang berdasarkan pemindaian primary key `information_schema`.
3. **Waspadai Nilai `stok_bahan`**:
   Jika menulis tes seputar checkout atau penerimaan pembelian, pastikan penambahan/pengurangan stok tidak merusak saldo bahan riil.

---

## 💻 7. COMMANDS & DEVELOPER WORKFLOW

### Persiapan Awal (Setup)
```bash
# Menyiapkan environment, database, migrasi, dan build frontend
composer run setup
```

### Menjalankan Server Lokal (Dev Mode)
```bash
# Menjalankan PHP artisan serve + Vite server secara konkuren
composer run dev
```

### Menjalankan Pengujian (Test Suite)
```bash
# Menjalankan seluruh pengujian unit & fitur
composer run test

# Menjalankan tes spesifik
php artisan test --filter=MatriksPeranTest
php artisan test --filter=IntegritasKeuanganStokTest
php artisan test --filter=ApiPosTest
```

### Standar Kerapian Kode (Linter & Formatting)
```bash
# Memeriksa & memperbaiki formatting kode PHP sesuai standar PSR-12 / Laravel Pint
vendor/bin/pint

# Memeriksa audit penggunaan CSS
npm run audit:css
```

---

## 🧭 8. GUIDELINES UNTUK AGEN AI (AGENT OPERATING RULES)

Saat Anda (Agen AI) diminta memperbaiki *bug*, membuat fitur baru, atau mengubah kode di proyek ini, patuhi instruksi berikut:
1. **Preserve Documentation & Comments**: Pertahankan komentar penjelas yang ada di kode. Komentar di repositori ini memuat alasan historis mengapa sebuah fungsi ditulis sedemikian rupa.
2. **Jangan Hapus Stored Procedures**: Seluruh logika bisnis inti pemotongan bahan dan perhitungan keuangan bertumpu pada Stored Procedure. Jangan mengganti pemanggilan SP dengan query Eloquent biasa kecuali diminta secara eksplisit.
3. **Pertahankan Bahasa Domain**: Jangan menerjemahkan nama model/kolom database menjadi Bahasa Inggris (tetap gunakan `pesanan`, `bahan`, `stok_shift`, `outlet`, `karyawan`).
4. **Validasi Setiap Input Nominal**: Gunakan helper `cleanNumber` atau `bersihkanNominal` untuk semua input angka rupiah.
5. **Jaga Konsistensi UI/UX**: Gunakan tema warna kustom Tailwind dan komponen tombol/badge yang ada pada [resources/css/theme.css](file:///d:/laragon/www/kebab-app/web/resources/css/theme.css) (`pos-btn`, `pos-badge`, `pos-card`).
6. **Periksa Matriks Izin**: Jika menambah rute web baru di `routes/web.php`, periksa apakah rute tersebut perlu didaftarkan di [App\Support\Izin](file:///d:/laragon/www/kebab-app/web/app/Support/Izin.php).
