<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Memperkuat relasi tabel yang menyangkut uang dan stok.
 *
 * Tiga hal yang sebelumnya hilang:
 *
 *  1. `bonus.penggajian_id` tidak punya foreign key DAN tidak punya indeks.
 *     Tanpa FK, bonus bisa menunjuk periode gaji yang tidak ada — dan jumlah
 *     gaji bersih di slip ikut salah. Tanpa indeks, `sp_hitung_penggajian`
 *     memindai seluruh tabel setiap kali dihitung ulang.
 *
 *  2. `stok_shift.mutasi_id_awal` adalah penanda "batas perhitungan stok
 *     sejak form dibuka". Tanpa indeks, riwayat mutasi per shift makin lambat
 *     saat tabel mutasi tumbuh; FK-nya memastikan batas itu benar-benar
 *     menunjuk catatan mutasi.
 *
 *  3. `pembelian.diterima_pada` mencatat KAPAN barang masuk, tapi tidak ada
 *     kolom penerimanya. Untuk pengadaan bahan (uang keluar + stok masuk),
 *     jejak siapa yang menerima adalah bagian dari kontrol internal.
 *
 * Migrasi ini juga memastikan kolom/tabel yang hanya ada di database
 * pengembangan (hasil migrasi yang berkasnya sudah tidak ada) ikut terbentuk
 * saat aplikasi dipasang dari nol. Semua pemeriksaan bersifat "tambah kalau
 * kurang", jadi aman dijalankan berulang di database yang sudah terisi.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->pastikanKolomHilang();
        $this->pastikanRelasiKeuangan();
        $this->pastikanRelasiStok();
        $this->perbaruiProcedureTerimaPembelian();
    }

    public function down(): void
    {
        // Relasi & kolom dibiarkan terpasang: membuangnya akan menghapus jejak
        // audit pada database yang sudah berjalan. Turunkan lewat SQL manual
        // bila memang perlu.
    }

    /** Kolom/tabel yang hilang dari dump SQL `kabab_pos_v4.sql`. */
    private function pastikanKolomHilang(): void
    {
        if (Schema::hasTable('pesanan') && ! Schema::hasColumn('pesanan', 'kunci_unik')) {
            Schema::table('pesanan', function (Blueprint $table) {
                $table->string('kunci_unik', 36)->nullable()->after('no_struk');
            });

            DB::statement('CREATE UNIQUE INDEX pesanan_kunci_unik_unique ON pesanan (kunci_unik)');
        }

        if (Schema::hasTable('pengguna')) {
            if (! Schema::hasColumn('pengguna', 'wajib_ganti_password')) {
                Schema::table('pengguna', function (Blueprint $table) {
                    $table->boolean('wajib_ganti_password')->default(false)->after('aktif');
                });
            }
            if (! Schema::hasColumn('pengguna', 'remember_token')) {
                Schema::table('pengguna', function (Blueprint $table) {
                    $table->string('remember_token', 100)->nullable()->after('password_hash');
                });
            }
        }

        if (Schema::hasTable('outlet')) {
            Schema::table('outlet', function (Blueprint $table) {
                if (! Schema::hasColumn('outlet', 'latitude')) {
                    $table->decimal('latitude', 10, 7)->nullable();
                }
                if (! Schema::hasColumn('outlet', 'longitude')) {
                    $table->decimal('longitude', 10, 7)->nullable();
                }
                if (! Schema::hasColumn('outlet', 'radius_meter')) {
                    $table->unsignedInteger('radius_meter')->nullable();
                }
            });
        }

        if (! Schema::hasTable('log_aktivitas')) {
            Schema::create('log_aktivitas', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('pengguna_id')->nullable();
                $table->string('aksi', 60);
                $table->string('tabel', 60)->nullable();
                $table->string('referensi_id', 40)->nullable();
                $table->string('keterangan', 255)->nullable();
                $table->dateTime('dibuat_pada')->useCurrent();
                $table->index(['tabel', 'referensi_id']);
                $table->foreign('pengguna_id')->references('id')->on('pengguna')->nullOnDelete();
            });
        }
    }

    /**
     * Bonus harus selalu menunjuk periode gaji yang benar-benar ada.
     * ON DELETE SET NULL: menghapus draft penggajian mengembalikan bonusnya
     * menjadi bonus manual yang belum dibayar — bukan ikut terhapus, dan bukan
     * menahan penghapusan draft.
     */
    private function pastikanRelasiKeuangan(): void
    {
        if (! Schema::hasTable('bonus') || ! Schema::hasTable('penggajian')) {
            return;
        }

        if (Schema::hasColumn('bonus', 'penggajian_id') && ! $this->adaIndeks('bonus', 'idx_bonus_penggajian')) {
            DB::statement('CREATE INDEX idx_bonus_penggajian ON bonus (penggajian_id)');
        }

        if (! $this->adaForeign('bonus', 'fk_bonus_penggajian') && $this->kolomSamaTipe('bonus', 'penggajian_id', 'penggajian', 'id')) {
            DB::statement(
                'ALTER TABLE bonus ADD CONSTRAINT fk_bonus_penggajian
                 FOREIGN KEY (penggajian_id) REFERENCES penggajian (id) ON DELETE SET NULL'
            );
        }

        if (! Schema::hasColumn('pembelian', 'diterima_oleh')) {
            Schema::table('pembelian', function (Blueprint $table) {
                $table->unsignedInteger('diterima_oleh')->nullable()->after('diterima_pada');
            });
        }

        if (! $this->adaForeign('pembelian', 'fk_pembelian_penerima') && $this->kolomSamaTipe('pembelian', 'diterima_oleh', 'pengguna', 'id')) {
            DB::statement(
                'ALTER TABLE pembelian ADD CONSTRAINT fk_pembelian_penerima
                 FOREIGN KEY (diterima_oleh) REFERENCES pengguna (id) ON DELETE SET NULL'
            );
        }
    }

    /**
     * Batas hitung stok shift harus menunjuk catatan mutasi yang sah.
     * FK hanya dipasang bila seluruh baris lama sudah valid — kalau ada sisa
     * data yang menunjuk id mutasi terhapus, indeksnya saja yang dipasang
     * supaya migrasi tidak gagal di tengah jalan.
     */
    private function pastikanRelasiStok(): void
    {
        if (! Schema::hasTable('stok_shift') || ! Schema::hasTable('mutasi_stok')) {
            return;
        }
        if (! Schema::hasColumn('stok_shift', 'mutasi_id_awal')) {
            return;
        }

        if (! $this->adaIndeks('stok_shift', 'idx_stok_shift_mutasi_awal')) {
            DB::statement('CREATE INDEX idx_stok_shift_mutasi_awal ON stok_shift (mutasi_id_awal)');
        }

        if ($this->adaForeign('stok_shift', 'fk_ss_mutasi_awal')) {
            return;
        }
        if ($this->kolomSamaTipe('stok_shift', 'mutasi_id_awal', 'mutasi_stok', 'id')) {
            $yatim = DB::table('stok_shift as s')
                ->leftJoin('mutasi_stok as m', 'm.id', '=', 's.mutasi_id_awal')
                ->whereNull('m.id')
                ->count();

            if ($yatim === 0) {
                DB::statement(
                    'ALTER TABLE stok_shift ADD CONSTRAINT fk_ss_mutasi_awal
                     FOREIGN KEY (mutasi_id_awal) REFERENCES mutasi_stok (id)'
                );
            }
        }
    }

    /**
     * sp_terima_pembelian: catat siapa yang menerima barang.
     *
     * Body lain tidak diubah — hanya menambah satu kolom pada UPDATE terakhir,
     * supaya stok, harga beli terakhir, dan total tetap dihitung dengan cara
     * yang sama persis seperti sebelumnya.
     */
    private function perbaruiProcedureTerimaPembelian(): void
    {
        if (! Schema::hasColumn('pembelian', 'diterima_oleh')) {
            return;
        }

        DB::statement('DROP PROCEDURE IF EXISTS sp_terima_pembelian');

        DB::statement(<<<'SQL'
CREATE PROCEDURE sp_terima_pembelian(IN p_pembelian_id BIGINT UNSIGNED, IN p_pengguna_id INT UNSIGNED)
BEGIN
  DECLARE v_outlet INT UNSIGNED;
  DECLARE v_status VARCHAR(20);
  DECLARE v_done INT DEFAULT 0;
  DECLARE v_bahan INT UNSIGNED;
  DECLARE v_dasar DECIMAL(14,3);
  DECLARE v_harga DECIMAL(14,2);

  DECLARE cur CURSOR FOR
    SELECT pi.bahan_id, pi.jumlah * b.konversi, pi.harga_satuan
    FROM pembelian_item pi JOIN bahan b ON b.id_bahan = pi.bahan_id
    WHERE pi.pembelian_id = p_pembelian_id
    ORDER BY pi.bahan_id;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;

  SELECT outlet_id, status INTO v_outlet, v_status FROM pembelian WHERE id = p_pembelian_id FOR UPDATE;
  IF v_status IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pembelian tidak ditemukan';
  END IF;
  IF v_status <> 'draft' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pembelian sudah diterima';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pembelian_item WHERE pembelian_id = p_pembelian_id) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pembelian belum punya item';
  END IF;

  SET v_done = 0;
  OPEN cur;
  baca: LOOP
    FETCH cur INTO v_bahan, v_dasar, v_harga;
    IF v_done = 1 THEN
      LEAVE baca;
    END IF;
    CALL sp_catat_mutasi_stok(v_outlet, v_bahan, 'pembelian', v_dasar, 'pembelian', p_pembelian_id, p_pengguna_id, NULL);
    UPDATE bahan SET harga_beli_terakhir = v_harga WHERE id_bahan = v_bahan;
  END LOOP;
  CLOSE cur;

  UPDATE pembelian
  SET status = 'diterima', diterima_pada = NOW(), diterima_oleh = p_pengguna_id,
      total = COALESCE((SELECT SUM(subtotal) FROM pembelian_item WHERE pembelian_id = p_pembelian_id), 0)
  WHERE id = p_pembelian_id;

  COMMIT;
END
SQL);
    }

    private function adaForeign(string $tabel, string $nama): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $tabel)
            ->where('CONSTRAINT_NAME', $nama)
            ->where('CONSTRAINT_TYPE', 'FOREIGN KEY')
            ->exists();
    }

    private function adaIndeks(string $tabel, string $nama): bool
    {
        return DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $tabel)
            ->where('INDEX_NAME', $nama)
            ->exists();
    }

    /** FK hanya bisa dipasang bila tipe kedua kolom identik. */
    private function kolomSamaTipe(string $tabel, string $kolom, string $tabelAcuan, string $kolomAcuan): bool
    {
        $a = DB::selectOne(
            'SELECT COLUMN_TYPE t FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$tabel, $kolom]
        );
        $b = DB::selectOne(
            'SELECT COLUMN_TYPE t FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$tabelAcuan, $kolomAcuan]
        );

        return $a !== null && $b !== null && $a->t === $b->t;
    }
};
