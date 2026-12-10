<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Atribut penilaian tambahan untuk BA (STF-12): predikat diketik manual (K-48), jenis tes
 * bahasa Inggris, judul PA, penerbit sertifikat kompetensi, sertifikat kegiatan (K-21),
 * status pemeriksaan kode etik, dan status skorsing (efeknya menunggu T-24).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_berita_acara_mahasiswa', function (Blueprint $table) {
            $table->string('predikat')->nullable()->after('sks_ditempuh');
            $table->string('jenis_tes_bahasa_inggris')->nullable()->after('similarity_index');
            $table->string('judul_pa', 500)->nullable()->after('status_judul_pa');
            $table->string('penerbit_sertifikat_kompetensi')->nullable()->after('sertifikat_kompetensi');
            $table->json('sertifikat_kegiatan')->nullable()->after('penerbit_sertifikat_kompetensi');
            $table->string('status_kode_etik')->nullable()->after('sertifikat_kegiatan');
            $table->boolean('is_skorsing')->default(false)->after('status_bebas_pelanggaran');
        });
    }

    public function down(): void
    {
        Schema::table('data_berita_acara_mahasiswa', function (Blueprint $table) {
            $table->dropColumn([
                'predikat', 'jenis_tes_bahasa_inggris', 'judul_pa', 'penerbit_sertifikat_kompetensi',
                'sertifikat_kegiatan', 'status_kode_etik', 'is_skorsing',
            ]);
        });
    }
};
