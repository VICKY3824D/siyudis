<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nama file asli dan waktu terakhir template BA prodi diganti, supaya FE bisa
 * menampilkan "<nama file> · diunggah <tanggal>" di semua perangkat (SA-09).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_studi', function (Blueprint $table) {
            $table->string('berita_acara_template_file_name')->nullable()->after('berita_acara_template_versi');
            $table->timestamp('berita_acara_template_updated_at')->nullable()->after('berita_acara_template_file_name');
        });
    }

    public function down(): void
    {
        Schema::table('program_studi', function (Blueprint $table) {
            $table->dropColumn(['berita_acara_template_file_name', 'berita_acara_template_updated_at']);
        });
    }
};
