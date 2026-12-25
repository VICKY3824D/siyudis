<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Salinan template yang dikunci saat BA diajukan ke Kaprodi. BA yang sudah dalam
     * persetujuan langsung dikunci ke template prodinya saat ini.
     */
    public function up(): void
    {
        Schema::table('berita_acara', function (Blueprint $table) {
            $table->longText('template_html')->nullable()->after('template_versi');
        });

        $templateBawaan = file_get_contents(resource_path('views/berita-acara/default.blade.php'));

        DB::table('berita_acara')
            ->join('program_studi', 'program_studi.id', '=', 'berita_acara.program_studi_id')
            ->whereIn('berita_acara.status', ['diajukan', 'approved_kaprodi', 'approved_manit'])
            ->select('berita_acara.id', 'program_studi.berita_acara_template', 'program_studi.berita_acara_template_versi')
            ->get()
            ->each(fn (object $baris) => DB::table('berita_acara')->where('id', $baris->id)->update([
                'template_html' => $baris->berita_acara_template ?? $templateBawaan,
                'template_versi' => $baris->berita_acara_template_versi,
            ]));
    }

    public function down(): void
    {
        Schema::table('berita_acara', function (Blueprint $table) {
            $table->dropColumn('template_html');
        });
    }
};
