<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('promo')) {
            Schema::create('promo', function (Blueprint $table) {
                $table->increments('id');
                $table->string('kode', 30)->unique();
                $table->string('nama', 100);
                $table->enum('tipe', ['persen', 'nominal'])->default('persen');
                $table->decimal('nilai', 14, 2)->default(0);
                $table->decimal('min_belanja', 14, 2)->default(0);
                $table->decimal('maks_diskon', 14, 2)->nullable();
                $table->date('berlaku_mulai')->nullable();
                $table->date('berlaku_sampai')->nullable();
                $table->boolean('aktif')->default(true);
            });
        }

        if (! Schema::hasTable('member')) {
            Schema::create('member', function (Blueprint $table) {
                $table->increments('id');
                $table->string('nama', 100);
                $table->string('no_telepon', 20)->unique();
                $table->string('alamat', 255)->nullable();
                $table->integer('poin')->default(0);
                $table->boolean('aktif')->default(true);
            });
        }

        if (Schema::hasTable('pesanan') && ! Schema::hasColumn('pesanan', 'member_id')) {
            Schema::table('pesanan', function (Blueprint $table) {
                $table->unsignedInteger('member_id')->nullable()->after('no_telepon_pelanggan');
                $table->foreign('member_id')->references('id')->on('member')->nullOnDelete();
            });
        }

        if (Schema::hasTable('pesanan') && ! Schema::hasColumn('pesanan', 'promo_kode')) {
            Schema::table('pesanan', function (Blueprint $table) {
                $table->string('promo_kode', 30)->nullable()->after('member_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pesanan')) {
            if (Schema::hasColumn('pesanan', 'promo_kode')) {
                Schema::table('pesanan', fn (Blueprint $t) => $t->dropColumn('promo_kode'));
            }
            if (Schema::hasColumn('pesanan', 'member_id')) {
                Schema::table('pesanan', function (Blueprint $table) {
                    $table->dropForeign(['member_id']);
                    $table->dropColumn('member_id');
                });
            }
        }
        Schema::dropIfExists('promo');
        Schema::dropIfExists('member');
    }
};
