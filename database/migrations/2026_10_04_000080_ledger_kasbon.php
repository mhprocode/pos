<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kasbon')) {
            Schema::create('kasbon', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('karyawan_id');
                $table->date('tanggal');
                $table->decimal('jumlah', 14, 2);
                $table->string('keterangan', 255)->nullable();
                $table->enum('status', ['belum_lunas', 'lunas'])->default('belum_lunas');
                $table->unsignedInteger('penggajian_id')->nullable();
                $table->unsignedInteger('dibuat_oleh')->nullable();
                $table->foreign('karyawan_id')->references('id')->on('karyawan');
                $table->foreign('dibuat_oleh')->references('id')->on('pengguna')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kasbon');
    }
};
