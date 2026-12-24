<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skorsing tidak lagi ditandai di data penilaian, tapi lewat tombol di draft BA (STF-19).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_berita_acara_mahasiswa', function (Blueprint $table) {
            $table->dropColumn('is_skorsing');
        });
    }

    public function down(): void
    {
        Schema::table('data_berita_acara_mahasiswa', function (Blueprint $table) {
            $table->boolean('is_skorsing')->default(false)->after('status_bebas_pelanggaran');
        });
    }
};
