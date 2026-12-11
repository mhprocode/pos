<?php

namespace Database\Seeders;

use App\Models\Bahan;
use App\Models\GrupOpsi;
use App\Models\Karyawan;
use App\Models\KategoriProduk;
use App\Models\OpsiBahan;
use App\Models\OpsiProduk;
use App\Models\Outlet;
use App\Models\OutletTime;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\ProdukOutlet;
use App\Models\ResepProduk;
use App\Models\Shift;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. OUTLETS
        $outlet1 = Outlet::firstOrCreate(
                ['kode' => 'KB1'],
                [
                    'nama' => 'Kebab Bang Amir - Rungkut',
                    'alamat' => 'Jl. Rungkut Madya No. 45, Surabaya',
                    'no_telepon' => '081234567890',
                    'footer_struk' => "Terima kasih atas kunjungan Anda!\nKebab Lezat, Rasa Mantap",
                    'latitude' => -7.3255123,
                    'longitude' => 112.7812345,
                    'radius_meter' => 100,
                    'aktif' => true,
                ]
            );

            $outlet2 = Outlet::firstOrCreate(
                ['kode' => 'KB2'],
                [
                    'nama' => 'Kebab Bang Amir - Merr',
                    'alamat' => 'Jl. Dr. Ir. H. Soekarno No. 88, Surabaya',
                    'no_telepon' => '081234567891',
                    'footer_struk' => "Terima kasih atas kunjungan Anda!\nKebab Lezat, Rasa Mantap",
                    'latitude' => -7.2912345,
                    'longitude' => 112.7788991,
                    'radius_meter' => 100,
                    'aktif' => true,
                ]
            );

            // 2. SHIFTS
            $shifts = [
                ['outlet_id' => $outlet1->id, 'nama' => 'Pagi', 'jam_mulai' => '09:00:00', 'jam_selesai' => '17:00:00', 'toleransi_telat_menit' => 10],
                ['outlet_id' => $outlet1->id, 'nama' => 'Malam', 'jam_mulai' => '16:30:00', 'jam_selesai' => '00:30:00', 'toleransi_telat_menit' => 10],
                ['outlet_id' => $outlet2->id, 'nama' => 'Pagi', 'jam_mulai' => '09:00:00', 'jam_selesai' => '17:00:00', 'toleransi_telat_menit' => 10],
                ['outlet_id' => $outlet2->id, 'nama' => 'Malam', 'jam_mulai' => '16:30:00', 'jam_selesai' => '00:30:00', 'toleransi_telat_menit' => 10],
            ];

            foreach ($shifts as $s) {
                Shift::firstOrCreate(
                    ['outlet_id' => $s['outlet_id'], 'nama' => $s['nama']],
                    $s
                );
            }

            // 2b. JAM BUKA OUTLET
            // Dipakai halaman depan publik untuk menampilkan papan jam buka dan
            // badge "buka sekarang". Tanpa baris di sini, halaman depan
            // menjanjikan jam buka tapi tidak menampilkannya. Nilai awalnya
            // bisa diubah lewat menu Pengaturan; di sini cukup yang wajar dan
            // konsisten dengan shift di atas (09:00-00:30).
            $jamOperasional = [
                'Senin' => ['09:00:00', '22:00:00'],
                'Selasa' => ['09:00:00', '22:00:00'],
                'Rabu' => ['09:00:00', '22:00:00'],
                'Kamis' => ['09:00:00', '22:00:00'],
                'Jumat' => ['09:00:00', '23:00:00'],
                'Sabtu' => ['09:00:00', '23:00:00'],
                'Minggu' => ['09:00:00', '22:00:00'],
            ];

            foreach ([$outlet1, $outlet2] as $outlet) {
                foreach ($jamOperasional as $hari => [$buka, $tutup]) {
                    OutletTime::firstOrCreate(
                        ['id_outlet' => $outlet->id, 'hari' => $hari],
                        [
                            'waktu_buka' => $buka,
                            'waktu_tutup' => $tutup,
                            'status' => true,
                        ]
                    );
                }
            }

            // 3. KARYAWAN & PENGGUNA
            // Owner (tanpa karyawan_id, outlet_id null)
            Pengguna::firstOrCreate(
                ['username' => 'owner'],
                [
                    'karyawan_id' => null,
                    'password_hash' => Hash::make('password123'),
                    'peran' => 'owner',
                    'outlet_id' => null,
                    'aktif' => true,
                    'wajib_ganti_password' => false,
                ]
            );

            // Admin Outlet 1
            $karyawanAdmin = Karyawan::firstOrCreate(
                ['nip' => 'ADM-001'],
                [
                    'outlet_id' => $outlet1->id,
                    'nama' => 'Budi Santoso',
                    'jabatan' => 'Admin Outlet',
                    'no_telepon' => '081234567801',
                    'tanggal_masuk' => '2026-01-01',
                    'status' => 'aktif',
                    'tipe_gaji' => 'bulanan',
                    'gaji_pokok' => 3500000,
                    'tarif_lembur_per_jam' => 25000,
                ]
            );

            Pengguna::firstOrCreate(
                ['username' => 'admin'],
                [
                    'karyawan_id' => $karyawanAdmin->id,
                    'password_hash' => Hash::make('password123'),
                    'peran' => 'admin',
                    'outlet_id' => $outlet1->id,
                    'aktif' => true,
                    'wajib_ganti_password' => false,
                ]
            );

            // Kasir Outlet 1
            $karyawanKasir1 = Karyawan::firstOrCreate(
                ['nip' => 'KAS-001'],
                [
                    'outlet_id' => $outlet1->id,
                    'nama' => 'Ani Wijaya',
                    'jabatan' => 'Kasir',
                    'no_telepon' => '081234567802',
                    'tanggal_masuk' => '2026-01-10',
                    'status' => 'aktif',
                    'tipe_gaji' => 'bulanan',
                    'gaji_pokok' => 2800000,
                    'tarif_lembur_per_jam' => 20000,
                ]
            );

            Pengguna::firstOrCreate(
                ['username' => 'kasir1'],
                [
                    'karyawan_id' => $karyawanKasir1->id,
                    'password_hash' => Hash::make('password123'),
                    'peran' => 'kasir',
                    'outlet_id' => $outlet1->id,
                    'aktif' => true,
                    'wajib_ganti_password' => false,
                ]
            );

            // Kasir Outlet 2
            $karyawanKasir2 = Karyawan::firstOrCreate(
                ['nip' => 'KAS-002'],
                [
                    'outlet_id' => $outlet2->id,
                    'nama' => 'Citra Lestari',
                    'jabatan' => 'Kasir',
                    'no_telepon' => '081234567803',
                    'tanggal_masuk' => '2026-02-01',
                    'status' => 'aktif',
                    'tipe_gaji' => 'bulanan',
                    'gaji_pokok' => 2800000,
                    'tarif_lembur_per_jam' => 20000,
                ]
            );

            Pengguna::firstOrCreate(
                ['username' => 'kasir2'],
                [
                    'karyawan_id' => $karyawanKasir2->id,
                    'password_hash' => Hash::make('password123'),
                    'peran' => 'kasir',
                    'outlet_id' => $outlet2->id,
                    'aktif' => true,
                    'wajib_ganti_password' => false,
                ]
            );

            // 4. PRODUK, RESEP, & VARIAN
            $bahanMap = Bahan::pluck('id_bahan', 'kode')->toArray();
            $katMap = KategoriProduk::pluck('id', 'nama')->toArray();

            // Produk 1: Kebab Sedang
            $p1 = Produk::firstOrCreate(
                ['kode' => 'KBB-01'],
                [
                    'nama' => 'Kebab Original Sedang',
                    'kategori_id' => $katMap['Kebab'] ?? 1,
                    'jenis' => 'racikan',
                    'harga_jual' => 15000,
                    'harga_online' => 18000,
                    'urutan' => 1,
                    'aktif' => true,
                ]
            );

            // Resep P1
            if (isset($bahanMap['B01'])) { // Tortilla Sedang
                ResepProduk::firstOrCreate(['produk_id' => $p1->id_produk, 'bahan_id' => $bahanMap['B01']], ['jumlah' => 1, 'wajib' => 1, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B07'])) { // Daging Kebab
                ResepProduk::firstOrCreate(['produk_id' => $p1->id_produk, 'bahan_id' => $bahanMap['B07']], ['jumlah' => 40, 'wajib' => 1, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B09'])) { // Saus Sambal
                ResepProduk::firstOrCreate(['produk_id' => $p1->id_produk, 'bahan_id' => $bahanMap['B09']], ['jumlah' => 15, 'wajib' => 0, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B10'])) { // Saus Tomat
                ResepProduk::firstOrCreate(['produk_id' => $p1->id_produk, 'bahan_id' => $bahanMap['B10']], ['jumlah' => 10, 'wajib' => 0, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B11'])) { // Mayonais
                ResepProduk::firstOrCreate(['produk_id' => $p1->id_produk, 'bahan_id' => $bahanMap['B11']], ['jumlah' => 15, 'wajib' => 0, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B12'])) { // Mentega
                ResepProduk::firstOrCreate(['produk_id' => $p1->id_produk, 'bahan_id' => $bahanMap['B12']], ['jumlah' => 5, 'wajib' => 1, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B17'])) { // Timun
                ResepProduk::firstOrCreate(['produk_id' => $p1->id_produk, 'bahan_id' => $bahanMap['B17']], ['jumlah' => 15, 'wajib' => 0, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B18'])) { // Bombay
                ResepProduk::firstOrCreate(['produk_id' => $p1->id_produk, 'bahan_id' => $bahanMap['B18']], ['jumlah' => 10, 'wajib' => 0, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B19'])) { // Sayur
                ResepProduk::firstOrCreate(['produk_id' => $p1->id_produk, 'bahan_id' => $bahanMap['B19']], ['jumlah' => 15, 'wajib' => 0, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B24'])) { // Kertas Kebab
                ResepProduk::firstOrCreate(['produk_id' => $p1->id_produk, 'bahan_id' => $bahanMap['B24']], ['jumlah' => 1, 'wajib' => 1, 'berlaku_untuk' => 'bungkus']);
            }

            // Grup Opsi P1
            $grupPedas = GrupOpsi::firstOrCreate(
                ['produk_id' => $p1->id_produk, 'nama' => 'Level Pedas'],
                ['tipe' => 'pilih_satu', 'wajib_pilih' => true, 'urutan' => 1]
            );
            OpsiProduk::firstOrCreate(['grup_id' => $grupPedas->id, 'nama' => 'Tidak Pedas'], ['harga_tambah' => 0, 'urutan' => 1]);
            OpsiProduk::firstOrCreate(['grup_id' => $grupPedas->id, 'nama' => 'Sedang'], ['harga_tambah' => 0, 'urutan' => 2]);
            OpsiProduk::firstOrCreate(['grup_id' => $grupPedas->id, 'nama' => 'Pedas Banget'], ['harga_tambah' => 0, 'urutan' => 3]);

            $grupExtra = GrupOpsi::firstOrCreate(
                ['produk_id' => $p1->id_produk, 'nama' => 'Extra / Tambahan'],
                ['tipe' => 'tambahan', 'wajib_pilih' => false, 'urutan' => 2]
            );
            $opsiKeju = OpsiProduk::firstOrCreate(['grup_id' => $grupExtra->id, 'nama' => 'Extra Keju Slice'], ['harga_tambah' => 3000, 'urutan' => 1]);
            if (isset($bahanMap['B13'])) {
                OpsiBahan::firstOrCreate(['opsi_id' => $opsiKeju->id, 'bahan_id' => $bahanMap['B13']], ['jumlah' => 1]);
            }
            $opsiDaging = OpsiProduk::firstOrCreate(['grup_id' => $grupExtra->id, 'nama' => 'Extra Daging (25g)'], ['harga_tambah' => 5000, 'urutan' => 2]);
            if (isset($bahanMap['B07'])) {
                OpsiBahan::firstOrCreate(['opsi_id' => $opsiDaging->id, 'bahan_id' => $bahanMap['B07']], ['jumlah' => 25]);
            }

            // Produk 2: Kebab Besar
            $p2 = Produk::firstOrCreate(
                ['kode' => 'KBB-02'],
                [
                    'nama' => 'Kebab Original Besar',
                    'kategori_id' => $katMap['Kebab'] ?? 1,
                    'jenis' => 'racikan',
                    'harga_jual' => 20000,
                    'harga_online' => 24000,
                    'urutan' => 2,
                    'aktif' => true,
                ]
            );
            if (isset($bahanMap['B02'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p2->id_produk, 'bahan_id' => $bahanMap['B02']], ['jumlah' => 1, 'wajib' => 1, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B07'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p2->id_produk, 'bahan_id' => $bahanMap['B07']], ['jumlah' => 60, 'wajib' => 1, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B09'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p2->id_produk, 'bahan_id' => $bahanMap['B09']], ['jumlah' => 20, 'wajib' => 0, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B10'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p2->id_produk, 'bahan_id' => $bahanMap['B10']], ['jumlah' => 15, 'wajib' => 0, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B11'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p2->id_produk, 'bahan_id' => $bahanMap['B11']], ['jumlah' => 20, 'wajib' => 0, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B12'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p2->id_produk, 'bahan_id' => $bahanMap['B12']], ['jumlah' => 7, 'wajib' => 1, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B17'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p2->id_produk, 'bahan_id' => $bahanMap['B17']], ['jumlah' => 20, 'wajib' => 0, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B18'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p2->id_produk, 'bahan_id' => $bahanMap['B18']], ['jumlah' => 15, 'wajib' => 0, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B19'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p2->id_produk, 'bahan_id' => $bahanMap['B19']], ['jumlah' => 20, 'wajib' => 0, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B24'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p2->id_produk, 'bahan_id' => $bahanMap['B24']], ['jumlah' => 1, 'wajib' => 1, 'berlaku_untuk' => 'bungkus']);
            }

            // Produk 3: Beef Burger
            $p3 = Produk::firstOrCreate(
                ['kode' => 'BGR-01'],
                [
                    'nama' => 'Beef Burger',
                    'kategori_id' => $katMap['Burger'] ?? 2,
                    'jenis' => 'racikan',
                    'harga_jual' => 16000,
                    'harga_online' => 19000,
                    'urutan' => 3,
                    'aktif' => true,
                ]
            );
            if (isset($bahanMap['B04'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p3->id_produk, 'bahan_id' => $bahanMap['B04']], ['jumlah' => 1, 'wajib' => 1, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B05'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p3->id_produk, 'bahan_id' => $bahanMap['B05']], ['jumlah' => 1, 'wajib' => 1, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B12'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p3->id_produk, 'bahan_id' => $bahanMap['B12']], ['jumlah' => 5, 'wajib' => 1, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B22'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p3->id_produk, 'bahan_id' => $bahanMap['B22']], ['jumlah' => 1, 'wajib' => 1, 'berlaku_untuk' => 'bungkus']);
            }

            // Produk 4: Roti Maryam Coklat
            $p4 = Produk::firstOrCreate(
                ['kode' => 'MYM-01'],
                [
                    'nama' => 'Roti Maryam Coklat',
                    'kategori_id' => $katMap['Roti Maryam'] ?? 3,
                    'jenis' => 'racikan',
                    'harga_jual' => 12000,
                    'harga_online' => 14000,
                    'urutan' => 4,
                    'aktif' => true,
                ]
            );
            if (isset($bahanMap['B03'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p4->id_produk, 'bahan_id' => $bahanMap['B03']], ['jumlah' => 1, 'wajib' => 1, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B12'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p4->id_produk, 'bahan_id' => $bahanMap['B12']], ['jumlah' => 5, 'wajib' => 1, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B21'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p4->id_produk, 'bahan_id' => $bahanMap['B21']], ['jumlah' => 20, 'wajib' => 1, 'berlaku_untuk' => 'semua']);
            }
            if (isset($bahanMap['B22'])) {
                ResepProduk::firstOrCreate(['produk_id' => $p4->id_produk, 'bahan_id' => $bahanMap['B22']], ['jumlah' => 1, 'wajib' => 1, 'berlaku_untuk' => 'bungkus']);
            }

            // 5. PRODUK OUTLET MAPPING
            $semuaProduk = [$p1, $p2, $p3, $p4];
            foreach ([$outlet1, $outlet2] as $ot) {
                foreach ($semuaProduk as $pr) {
                    ProdukOutlet::firstOrCreate(
                        ['produk_id' => $pr->id_produk, 'outlet_id' => $ot->id],
                        ['tersedia' => true, 'habis_manual' => false]
                    );
                }
            }

            // 6. STOK AWAL OUTLET (via sp_catat_mutasi_stok)
            $stokAwal = [
                'B01' => 150,    // Tortilla Sedang pcs
                'B02' => 100,    // Tortilla Besar pcs
                'B03' => 80,     // Roti Maryam pcs
                'B04' => 80,     // Roti Burger pcs
                'B05' => 80,     // Beef Burger pcs
                'B06' => 150,    // Nugget pcs
                'B07' => 15000,  // Daging Kebab gram (15kg)
                'B09' => 10000,  // Saus Sambal ml (10 botol)
                'B10' => 10000,  // Saus Tomat ml (10 botol)
                'B11' => 10000,  // Mayonais ml (10 botol)
                'B12' => 5000,   // Mentega gram (5kg)
                'B13' => 100,    // Keju Slice pcs
                'B14' => 2000,   // Keju Parut gram (2kg)
                'B17' => 5000,   // Timun gram
                'B18' => 5000,   // Bombay gram
                'B19' => 5000,   // Sayur gram
                'B20' => 5000,   // Gula Halus gram
                'B21' => 3000,   // SKM Coklat gram
                'B22' => 200,    // Mika pcs
                'B24' => 300,    // Kertas Kebab pcs
            ];

            foreach ([$outlet1->id, $outlet2->id] as $outId) {
                foreach ($stokAwal as $kodeBahan => $jumlah) {
                    if (isset($bahanMap[$kodeBahan])) {
                        $bahanId = $bahanMap[$kodeBahan];
                        // Cek apakah stok sudah ada
                        $ada = DB::table('stok_bahan')->where('outlet_id', $outId)->where('bahan_id', $bahanId)->exists();
                        if (!$ada) {
                            DB::statement('CALL sp_catat_mutasi_stok(?, ?, ?, ?, ?, ?, ?, ?)', [
                                $outId,
                                $bahanId,
                                'awal',
                                $jumlah,
                                null,
                                null,
                                1,
                                'Stok awal sistem',
                            ]);
                        }
                    }
                }
            }

            // 7. BIAYA OPERASIONAL CONTOH — hanya non-produksi.
            // Data master (outlet, shift, pengguna, produk, resep, stok awal)
            // di atas wajib ada di semua environment. Contoh transaksi di
            // bawah ini dummy bulan September 2026 untuk dev/testing saja;
            // instalasi produksi harus mulai dari buku kosong.
            if (! app()->isProduction()) {
            $daftarBiaya = [
                ['outlet_id' => $outlet1->id, 'tanggal' => '2026-09-05', 'kategori' => 'Listrik', 'jumlah' => 350000, 'keterangan' => 'Tagihan Listrik PLN September'],
                ['outlet_id' => $outlet1->id, 'tanggal' => '2026-09-08', 'kategori' => 'Gas LPG', 'jumlah' => 120000, 'keterangan' => 'Isi ulang tabung gas 3kg (6 tabung)'],
                ['outlet_id' => $outlet1->id, 'tanggal' => '2026-09-15', 'kategori' => 'Air / PDAM', 'jumlah' => 85000, 'keterangan' => 'Tagihan PDAM September'],
                ['outlet_id' => $outlet1->id, 'tanggal' => '2026-09-20', 'kategori' => 'Operasional', 'jumlah' => 50000, 'keterangan' => 'Beli plastik kresek & tissue tambahan'],
                ['outlet_id' => $outlet2->id, 'tanggal' => '2026-09-05', 'kategori' => 'Listrik', 'jumlah' => 400000, 'keterangan' => 'Tagihan Listrik PLN September'],
                ['outlet_id' => $outlet2->id, 'tanggal' => '2026-09-09', 'kategori' => 'Gas LPG', 'jumlah' => 140000, 'keterangan' => 'Isi ulang tabung gas 3kg (7 tabung)'],
                ['outlet_id' => $outlet2->id, 'tanggal' => '2026-09-16', 'kategori' => 'Air / PDAM', 'jumlah' => 90000, 'keterangan' => 'Tagihan PDAM September'],
                ['outlet_id' => $outlet1->id, 'tanggal' => '2026-10-01', 'kategori' => 'Gas LPG', 'jumlah' => 60000, 'keterangan' => 'Beli 3 tabung gas awal bulan'],
            ];

            foreach ($daftarBiaya as $b) {
                \App\Models\BiayaOperasional::firstOrCreate(
                    [
                        'outlet_id' => $b['outlet_id'],
                        'tanggal' => $b['tanggal'],
                        'kategori' => $b['kategori'],
                    ],
                    array_merge($b, ['dibuat_oleh' => 1])
                );
            }
            } // end non-produksi: contoh biaya

            // 8. ABSENSI BULAN SEPTEMBER 2026 — hanya non-produksi (dummy dev).
            if (! app()->isProduction()) {
            $karyawans = [
                ['karyawan' => $karyawanAdmin, 'shift' => Shift::where('outlet_id', $outlet1->id)->where('nama', 'Pagi')->first()],
                ['karyawan' => $karyawanKasir1, 'shift' => Shift::where('outlet_id', $outlet1->id)->where('nama', 'Pagi')->first()],
                ['karyawan' => $karyawanKasir2, 'shift' => Shift::where('outlet_id', $outlet2->id)->where('nama', 'Pagi')->first()],
            ];

            for ($d = 1; $d <= 26; $d++) {
                $tglStr = sprintf('2026-09-%02d', $d);
                // Lewati hari Minggu
                $dayOfWeek = date('N', strtotime($tglStr));
                if ($dayOfWeek == 7) continue;

                foreach ($karyawans as $idx => $kItem) {
                    $kar = $kItem['karyawan'];
                    $shf = $kItem['shift'];
                    if (!$shf) continue;

                    $jamIn = '08:55:00';
                    $jamOut = '17:05:00';
                    $telat = 0;
                    $status = 'hadir';

                    // Buat variasi sedikit: pada hari ke 5 dan 15 terlambat 15 menit
                    if ($d == 5 && $idx == 1) {
                        $jamIn = '09:25:00';
                        $telat = 15;
                        $status = 'telat';
                    } elseif ($d == 12 && $idx == 2) {
                        $jamIn = '09:20:00';
                        $telat = 10;
                        $status = 'telat';
                    }

                    \App\Models\Absensi::firstOrCreate(
                        [
                            'karyawan_id' => $kar->id,
                            'tanggal' => $tglStr,
                            'shift_id' => $shf->id,
                        ],
                        [
                            'outlet_id' => $kar->outlet_id,
                            'clock_in' => $tglStr . ' ' . $jamIn,
                            'clock_out' => $tglStr . ' ' . $jamOut,
                            'menit_telat' => $telat,
                            'menit_pulang_cepat' => 0,
                            'menit_lembur' => 0,
                            'status' => $status,
                            'diinput_oleh' => 1,
                        ]
                    );
                }
            }

            // 9. PENGGAJIAN SEPTEMBER 2026 — hanya non-produksi (dummy dev).
            $penggajianSep = \App\Models\Penggajian::firstOrCreate(
                [
                    'periode_mulai' => '2026-09-01',
                    'periode_selesai' => '2026-09-30',
                ],
                [
                    'keterangan' => 'Gaji Karyawan Periode September 2026',
                    'status' => 'draft',
                    'dibuat_oleh' => 1,
                ]
            );

            // Hitung otomatis via Stored Procedure
            try {
                DB::statement('CALL sp_hitung_penggajian(?)', [$penggajianSep->id]);
            } catch (\Exception $e) {
                // Jangan gagalkan seeder jika procedure sudah pernah dihitung atau ada notice
            }
            } // end non-produksi: contoh absensi + penggajian
    }
}
