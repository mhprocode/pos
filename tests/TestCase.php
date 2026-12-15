<?php

namespace Tests;

use App\Models\Absensi;
use App\Models\KasShift;
use App\Models\Pengguna;
use App\Models\Shift;
use App\Support\TanggalBisnis;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

/**
 * Basis semua tes.
 *
 * Database uji adalah database sungguhan, bukan database sementara, jadi setiap
 * tes harus mengembalikan apa pun yang ia sentuh. Tanpa itu, satu run yang gagal
 * meninggalkan sisa yang merusak tes berikutnya — gejalanya "nama sudah dipakai",
 * "duplicate entry", atau "outlet terkunci" yang muncul tiba-tiba.
 *
 * Kenapa bukan `DatabaseTransactions`? Stored procedure di skema v4
 * (`sp_bayar_pesanan`, `sp_nomor_struk`, dst.) memanggil START TRANSACTION dan
 * COMMIT sendiri. COMMIT di dalam transaksi tes menutup rollback-nya, sehingga
 * data tes tetap tertinggal. Karena itu pembersihannya eksplisit, dalam dua
 * bagian:
 *
 *   1. Tabel master dipulihkan utuh: nilai yang diubah dikembalikan, dan baris
 *      yang dihapus tes dikembalikan lagi. Perubahan seperti ini tidak bisa
 *      dibatalkan dengan sekadar membuang baris baru.
 *   2. Baris baru di tabel lain dibuang: baris yang identitasnya tidak ada
 *      sebelum tes. Daftar primary key diambil dari information_schema, jadi
 *      tabel baru dari migrasi berikutnya ikut terlindungi tanpa daftar manual.
 *
 * Tabel master tidak pernah dihapus lalu disisipkan ulang. Insert ulang mudah
 * gagal diam-diam (kolom DEFAULT_GENERATED, unique index) dan kalau gagal, data
 * master hilang tanpa jejak. Karena itu pemulihannya memakai UPDATE per baris
 * dan INSERT hanya untuk baris yang benar-benar hilang.
 */
abstract class TestCase extends BaseTestCase
{
    /**
     * Tabel master yang isinya dipulihkan utuh sebelum/sesudah setiap tes.
     *
     * Semuanya sengaja berupa daftar TABEL, bukan daftar KOLOM. Daftar kolom
     * pernah dipakai dan bocor: tes `WebAdminTest` menulis "Alamat Update
     * Testing" ke outlet, tapi hanya kolom PIN yang dikembalikan, jadi alamat
     * itu bertahan dan ikut tayang di halaman depan publik. Mendaftarkan kolom
     * satu per satu selalu bisa kelewatan.
     *
     * Yang paling berbahaya di daftar ini adalah `stok_bahan`: setiap
     * penjualan, pembelian, transfer, atau penutupan stok shift mengubah
     * angkanya, dan nilainya pernah sampai -3450 sementara buku mutasi masih
     * mencatat 150 — jadi HPP, laba, dan peringatan stok minimum ikut salah.
     *
     * @var list<string>
     */
    private const TABEL_MASTER = [
        'outlet',
        'outlet_time',
        'shift',
        'pengaturan',
        'pengguna',
        'karyawan',
        'kategori_produk',
        'produk',
        'produk_outlet',
        'bahan',
        'stok_bahan',
        'resep_produk',
        'grup_opsi',
        'opsi_produk',
        'metode_bayar',
        'aturan_bonus',
    ];

    /**
     * @var array<string,list<string>> nama tabel => kolom primary key (bisa komposit)
     */
    private array $primaryKey = [];

    /** @var array<string,list<string>> kolom biasa tiap tabel master */
    private array $kolomMaster = [];

    /** @var array<string,array<string,array<string,mixed>>> isi master sebelum tes */
    private array $isiMasterAwal = [];

    /** @var array<string,array<string,string>> identitas baris tiap tabel sebelum tes */
    private array $barisAwal = [];

    private int $batasTokenAwal = 0;

    /**
     * Siapkan syarat gerbang POS (absensi masuk aktif + kas shift terbuka)
     * untuk tes yang menyimulasikan kasir melakukan transaksi POS.
     */
    protected function siapkanGerbangPos(Pengguna $kasir): void
    {
        if (! $kasir->isKasir() || ! $kasir->outlet_id) {
            return;
        }

        $outletId = (int) $kasir->outlet_id;
        $shift = Shift::where('outlet_id', $outletId)->where('aktif', true)->first();
        if (! $shift) {
            return;
        }

        $tanggal = TanggalBisnis::tanggal();

        if ($kasir->karyawan_id) {
            Absensi::firstOrCreate(
                [
                    'karyawan_id' => $kasir->karyawan_id,
                    'tanggal' => $tanggal,
                    'shift_id' => $shift->id,
                ],
                [
                    'outlet_id' => $outletId,
                    'clock_in' => now(),
                    'clock_out' => null,
                    'status' => 'hadir',
                ]
            );
        }

        $kasAda = KasShift::where('outlet_id', $outletId)
            ->where('tanggal', $tanggal)
            ->whereNull('kas_fisik')
            ->exists();

        if (! $kasAda) {
            KasShift::create([
                'outlet_id' => $outletId,
                'tanggal' => $tanggal,
                'shift_id' => $shift->id,
                'kasir_id' => $kasir->id,
                'modal_awal' => 100000,
                'kas_fisik' => null,
            ]);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->primaryKey = $this->daftarPrimaryKey();

        foreach (self::TABEL_MASTER as $tabel) {
            if (! isset($this->primaryKey[$tabel])) {
                continue;
            }

            $this->isiMasterAwal[$tabel] = $this->snapshotIsi($tabel);
            $this->kolomMaster[$tabel] = $this->kolomNonPrimary($tabel, $this->primaryKey[$tabel]);
        }

        // Identitas baris semua tabel diambil sekaligus: dipakai untuk membuang
        // baris baru di tearDown, termasuk tabel berprimary key komposit seperti
        // `stok_bahan` (outlet_id + bahan_id).
        foreach ($this->primaryKey as $tabel => $pk) {
            $this->barisAwal[$tabel] = $this->snapshotIdentitas($tabel, $pk);
        }

        $this->batasTokenAwal = (int) DB::table('personal_access_tokens')->max('id');
    }

    protected function tearDown(): void
    {
        $this->kembalikanTabelMaster();
        $this->buangBarisTes();

        DB::table('personal_access_tokens')->where('id', '>', $this->batasTokenAwal)->delete();

        parent::tearDown();
    }

    /** Kembalikan isi setiap tabel master seperti sebelum tes. */
    private function kembalikanTabelMaster(): void
    {
        if ($this->isiMasterAwal === []) {
            return;
        }

        DB::statement('SET FOREIGN_KEY_CHECKS = 0');

        try {
            foreach ($this->isiMasterAwal as $tabel => $baris) {
                $pk = $this->primaryKey[$tabel] ?? ['id'];
                $kolom = $this->kolomMaster[$tabel] ?? [];

                foreach ($baris as $kunci => $isi) {
                    $query = $this->queryBaris($tabel, $pk, $kunci);

                    try {
                        if ($query->exists()) {
                            // Baris masih ada: kembalikan nilai yang diubah tes.
                            $nilai = array_intersect_key($isi, array_flip($kolom));

                            if ($nilai !== []) {
                                $this->queryBaris($tabel, $pk, $kunci)->update($nilai);
                            }
                        } else {
                            // Tes menghapus baris master: masukkan kembali.
                            $this->queryBaris($tabel, $pk, $kunci)->insert($isi);
                        }
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * Buang semua baris yang dibuat selama tes berjalan.
     *
     * Dicocokkan lewat primary key, bukan "id lebih besar dari batas", karena
     * beberapa tabel punya primary key komposit dan membandingkan satu kolom
     * saja akan menghapus baris master.
     */
    private function buangBarisTes(): void
    {
        if ($this->barisAwal === []) {
            return;
        }

        DB::statement('SET FOREIGN_KEY_CHECKS = 0');

        try {
            foreach ($this->barisAwal as $tabel => $identitas) {
                $pk = $this->primaryKey[$tabel] ?? ['id'];

                try {
                    $baru = $this->snapshotIdentitas($tabel, $pk);

                    foreach (array_keys(array_diff_key($baru, $identitas)) as $kunci) {
                        $this->queryBaris($tabel, $pk, (string) $kunci)->delete();
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * @return Builder
     */
    private function queryBaris(string $tabel, array $pk, string $kunci)
    {
        $query = DB::table($tabel);

        foreach (explode('|', $kunci) as $i => $nilai) {
            $query->where($pk[$i] ?? $pk[0], $nilai);
        }

        return $query;
    }

    /**
     * @return array<string,array<string,mixed>> kunci baris => seluruh isinya
     */
    private function snapshotIsi(string $tabel): array
    {
        try {
            $hasil = [];

            foreach (DB::table($tabel)->get() as $baris) {
                $isi = (array) $baris;
                $kunci = $this->kunciBaris($isi, $this->primaryKey[$tabel] ?? ['id']);

                if ($kunci !== null) {
                    $hasil[$kunci] = $isi;
                }
            }

            return $hasil;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  list<string>  $pk
     * @return array<string,string> kunci baris => representasi primary key
     */
    private function snapshotIdentitas(string $tabel, array $pk): array
    {
        try {
            $hasil = [];

            foreach (DB::table($tabel)->select($pk)->get() as $baris) {
                $kunci = $this->kunciBaris((array) $baris, $pk);

                if ($kunci !== null) {
                    $hasil[$kunci] = $kunci;
                }
            }

            return $hasil;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  list<string>  $pk
     * @return list<string>
     */
    private function kolomNonPrimary(string $tabel, array $pk): array
    {
        try {
            return array_values(array_diff(
                array_map(
                    fn ($c) => $c->COLUMN_NAME,
                    DB::select(
                        'SELECT COLUMN_NAME FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                          ORDER BY ORDINAL_POSITION',
                        [$tabel]
                    )
                ),
                $pk
            ));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  list<string>  $pk
     */
    private function kunciBaris(array $isi, array $pk): ?string
    {
        $bagian = [];

        foreach ($pk as $kolom) {
            if (! array_key_exists($kolom, $isi)) {
                return null;
            }

            $bagian[] = (string) $isi[$kolom];
        }

        return implode('|', $bagian);
    }

    /**
     * @return array<string,list<string>> nama tabel => kolom primary key
     */
    private function daftarPrimaryKey(): array
    {
        $hasil = [];

        foreach (DB::select(
            'SELECT TABLE_NAME, COLUMN_NAME
               FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE()
                AND COLUMN_KEY = "PRI"
                AND TABLE_NAME NOT LIKE "migrations%"
              ORDER BY TABLE_NAME, ORDINAL_POSITION'
        ) as $baris) {
            $hasil[$baris->TABLE_NAME][] = $baris->COLUMN_NAME;
        }

        return $hasil;
    }
}
