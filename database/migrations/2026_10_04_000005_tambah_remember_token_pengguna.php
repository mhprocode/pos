<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('pengguna', 'remember_token')) {
            Schema::table('pengguna', function ($table) {
                $table->string('remember_token', 100)->nullable()->after('password_hash');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pengguna', 'remember_token')) {
            Schema::table('pengguna', function ($table) {
                $table->dropColumn('remember_token');
            });
        }
    }
};