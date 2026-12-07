<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usulan T-21: saat periode dibuat, form template disalin menjadi snapshot
 * yang dipakai periode itu. Form lama yang sudah dipakai periode tetap seperti adanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->boolean('is_snapshot')->default(false)->after('deskripsi');
            $table->foreignId('sumber_form_id')->nullable()->after('is_snapshot')->constrained('forms')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sumber_form_id');
            $table->dropColumn('is_snapshot');
        });
    }
};
