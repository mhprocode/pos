<?php

namespace Tests\Concerns;

use App\Models\KunciOutlet as KunciOutletModel;
use App\Models\Outlet;
use App\Models\Pengguna;
use App\Support\KunciOutlet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Membuka kunci outlet untuk kelas tes yang menguji aturan bisnis.
 *
 * Semua operasi tulis sekarang melewati gerbang PIN outlet, jadi tes yang
 * menulis (POS, pembelian, transfer, pengaturan) harus punya outlet terbuka
 * lebih dulu. Kelas yang memang menguji gerbang itu sendiri
 * (KunciOutletTest) TIDAK memakai trait ini — kalau tidak, ia akan menguji
 * kebetulan, bukan aturan.
 *
 * Sesi dibuat langsung di tabel, bukan lewat KunciOutlet::buka(), supaya tes
 * tidak bergantung pada alur verifikasi PIN yang sudah diuji terpisah.
 */
trait BukaKunciOutlet
{
    /** PIN yang dipasang untuk outlet saat tes berjalan. */
    protected int $pinTes = 1234;

    /** Id pesanan tertinggi sebelum tes berjalan — penanda baris uji. */
    private int $batasPesanan = 0;

    /** Beri PIN ke semua outlet aktif. */
    protected function pasangPinSemuaOutlet(): void
    {
        DB::table('outlet')->update([
            'pin_outlet' => Hash::make((string) $this->pinTes),
            'pin_ditetapkan_pada' => now(),
        ]);
    }

    /**
     * Beri PIN ke semua outlet aktif dan buka kunci outlet untuk setiap akun
     * yang diberikan.
     */
    protected function tanpaKunciUntukSemua(array $penggunaList): void
    {
        $this->pasangPinSemuaOutlet();

        DB::table('kunci_outlet')->delete();

        $outletIds = DB::table('outlet')->where('aktif', 1)->pluck('id')->all();

        foreach ($penggunaList as $pengguna) {
            foreach ($outletIds as $outletId) {
                KunciOutletModel::create([
                    'pengguna_id' => $pengguna->id,
                    'outlet_id' => $outletId,
                    'dibuka_pada' => now(),
                    'kedaluwarsa_pada' => now()->addMinutes(KunciOutlet::MASA_MENIT),
                    'ip' => '127.0.0.1',
                ]);
            }
        }
    }

    /**
     * Outcomekan semua outlet aktif: punya PIN, dan kunci dibuka untuk
     * $pengguna bila diberikan.
     *
     * Catatan: jangan memanggil ini berulang dalam satu setUp. Setiap
     * panggilan MENGHAPUS seluruh baris kunci dulu, jadi akun yang diproses
     * lebih awal akan kehilangan kuncinya lagi.
     */
    protected function tanpaKunci(?Pengguna $pengguna = null): void
    {
        $this->tanpaKunciUntukSemua($pengguna === null ? [] : [$pengguna]);
    }

    /** Outcomekan outlet tertentu saja, untuk tes lintas outlet. */
    protected function tanpaKunciUntuk(array $outletIds, ?Pengguna $pengguna = null): void
    {
        $this->pasangPinSemuaOutlet();

        DB::table('kunci_outlet')->delete();

        foreach ($outletIds as $id) {
            if ($pengguna === null) {
                continue;
            }

            KunciOutletModel::create([
                'pengguna_id' => $pengguna->id,
                'outlet_id' => $id,
                'dibuka_pada' => now(),
                'kedaluwarsa_pada' => now()->addMinutes(KunciOutlet::MASA_MENIT),
                'ip' => '127.0.0.1',
            ]);
        }
    }

    /** Bersihkan semua kunci — dipakai tearDown. */
    protected function bersihkanKunci(): void
    {
        DB::table('kunci_outlet')->delete();
    }

    /**
     * Snapshot stok bahan sebelum tes, supaya bisa dikembalikan setelahnya.
     *
     * Tanpa ini, setiap `php artisan test` menjual stok NYATA di database
     * pengembangan tanpa mengembalikannya. Setelah beberapa kali jalan,
     * bahan ikut resep kehabisan dan `sisa_porsi` turun ke angka yang membuat
     * tes berikutnya gagal bukan karena kodenya salah, tapi karena datanya
     * sudah habis — dan dua bahan bahkan jadi negatif.
     *
     * @var array<int,array{outlet_id:int,bahan_id:int,jumlah:string}>
     */
    private array $snapStok = [];

    /** Simpan kondisi stok saat ini. */
    protected function simpanStok(): void
    {
        $this->snapStok = DB::table('stok_bahan')
            ->get(['outlet_id', 'bahan_id', 'jumlah'])
            ->map(fn ($r) => [
                'outlet_id' => (int) $r->outlet_id,
                'bahan_id' => (int) $r->bahan_id,
                'jumlah' => $r->jumlah,
            ])
            ->all();
    }

    /**
     * Kembalikan stok ke kondisi sebelum tes.
     *
     * Mutasi yang dibuat tes ikut dibuang di sini. Memulihkan angka stok
     * tanpa menghapus mutasinya membuat buku mutasi tidak cocok dengan stok
     * — dan laporan laba berbasis inventori ikut salah, karena HPP dihitung
     * dari mutasi.
     */
    protected function pulihkanStok(): void
    {
        if ($this->snapStok === []) {
            return;
        }

        foreach ($this->snapStok as $baris) {
            DB::table('stok_bahan')
                ->where('outlet_id', $baris['outlet_id'])
                ->where('bahan_id', $baris['bahan_id'])
                ->update(['jumlah' => $baris['jumlah']]);
        }

        $this->snapStok = [];

        $this->bersihkanPembelianUji();
        $this->bersihkanMutasiUji();
    }

    /**
     * Buang pembelian yang dibuat tes beserta itemnya.
     *
     * Tes memakai nomor faktur berawalan INV-TEST / INV-UJI sebagai penanda.
     * Kalau pembeliannya bertahan sementara stok dikembalikan snapshot, buku
     * mutasi jadi tidak cocok dengan stok_bahan — laporan pembelian dan HPP
     * ikut melenceng setiap kali test suite dijalankan.
     */
    protected function bersihkanPembelianUji(): void
    {
        $ids = DB::table('pembelian')
            ->where('no_faktur', 'like', 'INV-TEST%')
            ->orWhere('no_faktur', 'like', 'INV-UJI%')
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        DB::table('pembelian_item')->whereIn('pembelian_id', $ids)->delete();
        DB::table('pembelian')->whereIn('id', $ids)->delete();
    }

    /**
     * Buang mutasi stok yang dibuat tes.
     *
     * Dua jenis: mutasi yang induknya sudah dihapus tes (pembelian, transfer)
     * sehingga tidak ada struk yang bisa ditunjuk lagi tapi angkanya masih
     * menambah saldo; dan mutasi manual yang catatannya memakai penanda tes.
     */
    protected function bersihkanMutasiUji(): void
    {
        foreach (['pesanan' => 'pesanan', 'pembelian' => 'pembelian', 'transfer_stok' => 'transfer_stok'] as $tipe => $tabel) {
            DB::table('mutasi_stok')
                ->where('referensi_tipe', $tipe)
                ->whereNotIn('referensi_id', DB::table($tabel)->select('id'))
                ->delete();
        }

        // Koreksi dan catat rusak menulis referensi_tipe 'manual', bukan NULL —
        // filter hanya yang NULL akan membiarkan semuanya menumpuk.
        DB::table('mutasi_stok')
            ->where(function ($q) {
                $q->whereNull('referensi_tipe')->orWhere('referensi_tipe', 'manual');
            })
            ->where(function ($q) {
                $q->where('catatan', 'like', '%[UJI-AUDIT]%')
                    ->orWhere('catatan', 'like', '%testing%')
                    ->orWhere('catatan', 'like', '%uji coba%');
            })
            ->delete();
    }

    /**
     * Bersihkan jejak audit yang ditulis tes.
     *
     * Jejak audit dipakai bersama dengan test suite yang sudah ada (koreksi
     * stok, catat rusak, ubah pengaturan), dan test-test itu tidak membersihkannya.
     * Tanpa ini, setiap `php artisan test` menambah puluhan baris ke pusat audit
     * produksi. Aman dihapus semua: database pengujian tidak pernah punya jejak
     * audit asli — tabel itu mulai kosong dan hanya tes yang mengisinya.
     */
    protected function bersihkanJejakAudit(): void
    {
        DB::table('log_aktivitas')->delete();
    }

    /**
     * Tandai batas pesanan sebelum tes berjalan.
     *
     * Dipakai bersama bersihkanPesananUji(). Memakai id terbesar — bukan
     * nama/kunci unik — karena beberapa tes membuat pesanan lewat jalur web dan
     * lewat API dengan penanda yang berbeda.
     */
    protected function tandaiBatasPesanan(): void
    {
        $this->batasPesanan = (int) (DB::table('pesanan')->max('id') ?? 0);
    }

    /**
     * Hapus pesanan yang dibuat tes beserta item dan mutasinya.
     *
     * Snapshot stok hanya mengembalikan ANGKA stok_bahan. Baris pesanan dan
     * mutasi yang tersisa membuat laporan penjualan, laba, dan buku mutasi
     * menampilkan transaksi fiktif — dan `saldo_setelah` pada mutasi pun lalu
     * tidak cocok dengan stok yang dipulihkan.
     */
    protected function bersihkanPesananUji(): void
    {
        $ids = DB::table('pesanan')
            ->where('id', '>', $this->batasPesanan)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        DB::table('mutasi_stok')
            ->where('referensi_tipe', 'pesanan')
            ->whereIn('referensi_id', $ids)
            ->delete();

        $itemIds = DB::table('pesanan_item')->whereIn('pesanan_id', $ids)->pluck('id');

        if ($itemIds->isNotEmpty()) {
            DB::table('pesanan_item_opsi')->whereIn('pesanan_item_id', $itemIds)->delete();
            DB::table('pesanan_item_tanpa')->whereIn('pesanan_item_id', $itemIds)->delete();
            DB::table('pesanan_item')->whereIn('id', $itemIds)->delete();
        }

        DB::table('pesanan')->whereIn('id', $ids)->delete();
    }
}
