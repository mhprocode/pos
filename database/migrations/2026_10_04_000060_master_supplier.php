<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('supplier')) {
            Schema::create('supplier', function (Blueprint $table) {
                $table->increments('id');
                $table->string('nama', 100)->unique();
                $table->string('kontak', 50)->nullable();
                $table->string('alamat', 255)->nullable();
                $table->boolean('aktif')->default(true);
            });
        }

        // Benih dari nama_supplier bebas yang sudah terlanjur tercatat.
        $ada = DB::table('pembelian')->select('nama_supplier')
            ->whereNotNull('nama_supplier')
            ->where('nama_supplier', '<>', '')
            ->distinct()->pluck('nama_supplier');
        foreach ($ada as $nama) {
            $nama = trim((string) $nama);
            if ($nama === '') continue;
            DB::table('supplier')->updateOrInsert(['nama' => $nama], ['aktif' => true]);
        }

        if (Schema::hasTable('pembelian') && ! Schema::hasColumn('pembelian', 'supplier_id')) {
            Schema::table('pembelian', function (Blueprint $table) {
                $table->unsignedInteger('supplier_id')->nullable()->after('outlet_id');
                $table->foreign('supplier_id')->references('id')->on('supplier')->nullOnDelete();
            });
            // Petakan baris lama ke master baru berdasarkan nama.
            $map = DB::table('supplier')->pluck('id', 'nama');
            foreach (DB::table('pembelian')->select('id', 'nama_supplier')->get() as $row) {
                $nama = trim((string) ($row->nama_supplier ?? ''));
                if ($nama !== '' && isset($map[$nama])) {
                    DB::table('pembelian')->where('id', $row->id)->update(['supplier_id' => $map[$nama]]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pembelian') && Schema::hasColumn('pembelian', 'supplier_id')) {
            Schema::table('pembelian', function (Blueprint $table) {
                $table->dropForeign(['supplier_id']);
                $table->dropColumn('supplier_id');
            });
        }
        Schema::dropIfExists('supplier');
    }
};
