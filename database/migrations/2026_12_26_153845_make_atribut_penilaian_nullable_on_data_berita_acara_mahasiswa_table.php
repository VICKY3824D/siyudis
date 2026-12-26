<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saat verifikasi staf cukup mengisi predikat (alur FE). Atribut lain diisi staf di draft BA
 * dan baru wajib lengkap sebelum draft dikirim ke mahasiswa dan BA diajukan ke Kaprodi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_berita_acara_mahasiswa', function (Blueprint $table) {
            $table->decimal('ipk', 3, 2)->nullable()->change();
            $table->decimal('persen_nilai_d', 5, 2)->nullable()->change();
            $table->integer('sks_ditempuh')->nullable()->change();
            $table->decimal('similarity_index', 5, 2)->nullable()->change();
            $table->integer('skor_bahasa_inggris')->nullable()->change();
            $table->string('status_judul_pa')->nullable()->change();
            $table->boolean('status_bebas_pelanggaran')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('data_berita_acara_mahasiswa', function (Blueprint $table) {
            $table->decimal('ipk', 3, 2)->nullable(false)->change();
            $table->decimal('persen_nilai_d', 5, 2)->nullable(false)->change();
            $table->integer('sks_ditempuh')->nullable(false)->change();
            $table->decimal('similarity_index', 5, 2)->nullable(false)->change();
            $table->integer('skor_bahasa_inggris')->nullable(false)->change();
            $table->string('status_judul_pa')->nullable(false)->change();
            $table->boolean('status_bebas_pelanggaran')->nullable(false)->change();
        });
    }
};
