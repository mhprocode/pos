<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kunci outlet: PIN per outlet + sesi buka.
 *
 * Setiap outlet punya PIN sendiri yang hanya owner yang bisa
 * tetapkan. Sebelum mengisi data atau menjual, pengguna harus membuka outlet
 * itu dengan PIN-nya. Membuka berlaku 15 menit, jadi kasir tidak perlu
 * mengetik PIN untuk tiap struk — tapi outlet berikutnya tetap butuh PIN baru.
 *
 * PIN DISIMPAN SEBAGAI HASH, sama seperti password. Satu alasan saja sudah
 * cukup: kolom ini dibaca lewat satu query bocor, dan hash membuat tabel
 * curian tidak langsung jadi daftar PIN semua outlet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlet', function ($t) {
            if (! Schema::hasColumn('outlet', 'pin_outlet')) {
                $t->string('pin_outlet', 255)->nullable()->after('radius_meter');
            }
            if (! Schema::hasColumn('outlet', 'pin_ditetapkan_pada')) {
                $t->dateTime('pin_ditetapkan_pada')->nullable()->after('pin_outlet');
            }
            if (! Schema::hasColumn('outlet', 'pin_diubah_oleh')) {
                $t->unsignedInteger('pin_diubah_oleh')->nullable()->after('pin_ditetapkan_pada');
            }
        });

        $ada = DB::select(
            "SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'outlet'
               AND CONSTRAINT_NAME = 'fk_outlet_pin_diubah_oleh'"
        );
        if ($ada === []) {
            DB::statement('ALTER TABLE outlet ADD CONSTRAINT fk_outlet_pin_diubah_oleh
                FOREIGN KEY (pin_diubah_oleh) REFERENCES pengguna(id) ON DELETE SET NULL');
        }

        if (! Schema::hasTable('kunci_outlet')) {
            DB::statement('
                CREATE TABLE kunci_outlet (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    pengguna_id INT UNSIGNED NOT NULL,
                    outlet_id INT UNSIGNED NOT NULL,
                    dibuka_pada DATETIME NOT NULL,
                    kedaluwarsa_pada DATETIME NOT NULL,
                    ip VARCHAR(45) NULL,
                    PRIMARY KEY (id),
                    KEY idx_kunci_pengguna (pengguna_id, kedaluwarsa_pada),
                    KEY idx_kunci_outlet (outlet_id),
                    CONSTRAINT fk_kunci_pengguna FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE,
                    CONSTRAINT fk_kunci_outlet FOREIGN KEY (outlet_id) REFERENCES outlet(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kunci_outlet');

        Schema::table('outlet', function ($t) {
            DB::statement('ALTER TABLE outlet DROP FOREIGN KEY IF EXISTS fk_outlet_pin_diubah_oleh');

            foreach (['pin_diubah_oleh', 'pin_ditetapkan_pada', 'pin_outlet'] as $kolom) {
                if (Schema::hasColumn('outlet', $kolom)) {
                    $t->dropColumn($kolom);
                }
            }
        });
    }
};
