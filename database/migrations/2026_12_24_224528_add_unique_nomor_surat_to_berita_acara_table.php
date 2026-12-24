<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nomor surat BA tidak boleh sama antar prodi maupun periode. Nomor kosong (NULL)
 * tetap boleh lebih dari satu karena draf baru belum bernomor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('berita_acara', function (Blueprint $table) {
            $table->unique('nomor_surat');
        });
    }

    public function down(): void
    {
        Schema::table('berita_acara', function (Blueprint $table) {
            $table->dropUnique(['nomor_surat']);
        });
    }
};
