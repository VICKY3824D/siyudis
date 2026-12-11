<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Field Tempat/Tanggal Lahir tidak dipakai lagi, jadi dihapus dari semua form termasuk
 * snapshot periode berjalan. Sama seperti FormBuilderService::hapusField: field yang sudah
 * punya isian mahasiswa di-soft delete agar isiannya tetap tersimpan, sisanya dihapus permanen.
 */
return new class extends Migration
{
    private const FIELD_NAME = 'Tempat/Tanggal Lahir';

    public function up(): void
    {
        $fieldIds = DB::table('form_fields')
            ->where('field_name', self::FIELD_NAME)
            ->whereNull('deleted_at')
            ->pluck('id');

        $fieldIdsBerisi = DB::table('pengajuan_field_values')
            ->whereIn('form_field_id', $fieldIds)
            ->distinct()
            ->pluck('form_field_id');

        DB::table('form_fields')
            ->whereIn('id', $fieldIdsBerisi)
            ->update(['deleted_at' => now()]);

        DB::table('form_fields')
            ->whereIn('id', $fieldIds->diff($fieldIdsBerisi))
            ->delete();
    }

    /**
     * Field yang dihapus permanen tidak bisa dipulihkan. Jalankan FormFieldSeeder versi
     * sebelumnya kalau field ini perlu dibuat ulang.
     */
    public function down(): void {}
};
