<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aturan form builder (SA-06): field inti dikunci (is_system), section identitas/dokumen
 * (K-38), dokumen khusus angkatan tertentu, dan dokumen khusus alih program (K-40).
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $fieldInti = [
        'Nama Lengkap',
        'NIM',
        'Program Studi',
        'Dosen Pembimbing',
        'No. WA',
        'Tautan (Link) Video Presentasi Tugas Akhir',
    ];

    public function up(): void
    {
        Schema::table('form_fields', function (Blueprint $table) {
            $table->boolean('is_system')->default(false)->after('data_type');
            $table->string('section', 20)->default('identitas')->after('is_system');
            $table->json('angkatan')->nullable()->after('program_studi_id');
            $table->boolean('khusus_alih_program')->default(false)->after('angkatan');
        });

        DB::table('form_fields')->whereIn('data_type', ['pdf', 'image'])->update(['section' => 'dokumen']);
        DB::table('form_fields')->whereIn('field_name', $this->fieldInti)->update(['is_system' => true]);
    }

    public function down(): void
    {
        Schema::table('form_fields', function (Blueprint $table) {
            $table->dropColumn(['is_system', 'section', 'angkatan', 'khusus_alih_program']);
        });
    }
};
