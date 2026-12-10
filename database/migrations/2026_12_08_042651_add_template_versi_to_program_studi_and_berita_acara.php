<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versi template BA per prodi dan versi yang dipakai BA saat terbit (SA-09, K-23,
 * usulan K-19: template masih HTML sampai T-03 terjawab).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_studi', function (Blueprint $table) {
            $table->unsignedInteger('berita_acara_template_versi')->default(0)->after('berita_acara_template');
        });

        Schema::table('berita_acara', function (Blueprint $table) {
            $table->unsignedInteger('template_versi')->nullable()->after('terbit_at');
        });
    }

    public function down(): void
    {
        Schema::table('berita_acara', function (Blueprint $table) {
            $table->dropColumn('template_versi');
        });

        Schema::table('program_studi', function (Blueprint $table) {
            $table->dropColumn('berita_acara_template_versi');
        });
    }
};
