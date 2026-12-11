<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak audit yang bisa dibaca + kontrol diskon manual.
 *
 * PRD 6 menyebut "diskon manual" sebagai aksi sensitif yang harus tercatat
 * siapa dan kenapa, dan PRD bagian 2 minta jejak audit. Dua hal yang ada di
 * sini menjawab keduanya:
 *
 * 1. `log_aktivitas` sudah ada tapi tidak pernah diisi, dan kolomnya cuma
 *    punya satu `keterangan` varchar(255) — tidak cukup untuk menjawab "nilai
 *    lama dan nilai baru" ketika ada sengketa. Ditambah `sebelum`/`sesudah` (JSON),
 *    `ip`, dan index supaya halaman log tidak jadi scan tabel.
 *
 * 2. Diskon di `pesanan` tidak pernah menyimpan BERAPA persen, siapa yang
 *    memberi, alasan apa, dan apakah perlu persetujuan atasan. Tanpa itu,
 *    diskon penuh Rp 50.000 terlihat sama sahnya dengan pembayaran biasa.
 */
return new class extends Migration
{
    public function up(): void
    {
        // --- 1. log_aktivitas:simpan sebelum/sesudah + indeks baca ----------
        if (! Schema::hasTable('log_aktivitas')) {
            DB::statement('
                CREATE TABLE log_aktivitas (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    pengguna_id INT UNSIGNED NULL,
                    aksi VARCHAR(60) NOT NULL,
                    tabel VARCHAR(60) NULL,
                    referensi_id VARCHAR(40) NULL,
                    keterangan VARCHAR(255) NULL,
                    dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ');
        }

        Schema::table('log_aktivitas', function ($t) {
            if (! Schema::hasColumn('log_aktivitas', 'sebelum')) {
                $t->json('sebelum')->nullable()->after('keterangan');
            }
            if (! Schema::hasColumn('log_aktivitas', 'sesudah')) {
                $t->json('sesudah')->nullable()->after('sebelum');
            }
            if (! Schema::hasColumn('log_aktivitas', 'ip')) {
                $t->string('ip', 45)->nullable()->after('sesudah');
            }
        });

        foreach ([
            'idx_log_aktivitas_waktu' => 'dibuat_pada',
            'idx_log_aktivitas_pengguna' => 'pengguna_id',
            'idx_log_aktivitas_aksi' => 'aksi',
            'idx_log_aktivitas_tabel' => 'tabel, referensi_id',
        ] as $nama => $kolom) {
            $ada = DB::select(
                "SELECT 1 FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'log_aktivitas' AND INDEX_NAME = ?",
                [$nama]
            );
            if ($ada === []) {
                DB::statement("ALTER TABLE log_aktivitas ADD INDEX {$nama} ({$kolom})");
            }
        }

        // --- 2. Diskon pada pesanan: persen, alasan, dan persetujuan -------
        Schema::table('pesanan', function ($t) {
            if (! Schema::hasColumn('pesanan', 'diskon_persen')) {
                $t->decimal('diskon_persen', 5, 2)->nullable()->after('diskon');
            }
            if (! Schema::hasColumn('pesanan', 'diskon_alasan')) {
                $t->string('diskon_alasan', 255)->nullable()->after('diskon_persen');
            }
            if (! Schema::hasColumn('pesanan', 'diskon_oleh')) {
                $t->unsignedInteger('diskon_oleh')->nullable()->after('diskon_alasan');
            }
            if (! Schema::hasColumn('pesanan', 'diskon_disetujui_oleh')) {
                $t->unsignedInteger('diskon_disetujui_oleh')->nullable()->after('diskon_oleh');
            }
            if (! Schema::hasColumn('pesanan', 'diskon_disetujui_pada')) {
                $t->dateTime('diskon_disetujui_pada')->nullable()->after('diskon_disetujui_oleh');
            }
        });

        foreach ([
            'fk_pesanan_diskon_oleh' => 'diskon_oleh',
            'fk_pesanan_diskon_disetujui' => 'diskon_disetujui_oleh',
        ] as $nama => $kolom) {
            $ada = DB::select(
                "SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
                 WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan' AND CONSTRAINT_NAME = ?",
                [$nama]
            );
            if ($ada === []) {
                DB::statement("ALTER TABLE pesanan ADD CONSTRAINT {$nama} FOREIGN KEY ({$kolom}) REFERENCES pengguna(id) ON DELETE SET NULL");
            }
        }

        // --- 3. Pengaturan kontrol diskon -----------------------------------
        foreach ([
            'diskon_maks_persen' => ['10', 'Batas diskon yang boleh diberikan tanpa persetujuan atasan (persen).'],
            'diskon_wajib_alasan_persen' => ['5', 'Diskon mulai dari persen ini wajib menulis alasan.'],
        ] as $kunci => [$nilai, $keterangan]) {
            $ada = DB::table('pengaturan')->where('kunci', $kunci)->exists();
            if (! $ada) {
                DB::table('pengaturan')->insert([
                    'kunci' => $kunci,
                    'nilai' => $nilai,
                    'keterangan' => $keterangan,
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (['fk_pesanan_diskon_disetujui', 'fk_pesanan_diskon_oleh'] as $fk) {
            DB::statement("ALTER TABLE pesanan DROP FOREIGN KEY IF EXISTS {$fk}");
        }

        Schema::table('pesanan', function ($t) {
            foreach ([
                'diskon_disetujui_pada', 'diskon_disetujui_oleh', 'diskon_oleh',
                'diskon_alasan', 'diskon_persen',
            ] as $kolom) {
                if (Schema::hasColumn('pesanan', $kolom)) {
                    $t->dropColumn($kolom);
                }
            }
        });

        Schema::table('log_aktivitas', function ($t) {
            foreach (['ip', 'sesudah', 'sebelum'] as $kolom) {
                if (Schema::hasColumn('log_aktivitas', $kolom)) {
                    $t->dropColumn($kolom);
                }
            }
        });
    }
};
