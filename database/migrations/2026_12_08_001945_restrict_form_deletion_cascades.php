<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menghapus form atau field tidak boleh ikut menghapus periode, pengajuan, BA,
 * approval, maupun jawaban mahasiswa (N-01). Field yang sudah punya jawaban
 * di-soft delete (K-39), sehingga form_fields mendapat kolom deleted_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_fields', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('pengajuan_field_values', function (Blueprint $table) {
            $table->dropForeign(['form_field_id']);
            $table->foreign('form_field_id')->references('id')->on('form_fields')->restrictOnDelete();
        });

        Schema::table('yudisium_events', function (Blueprint $table) {
            $table->dropForeign(['form_id']);
            $table->foreign('form_id')->references('id')->on('forms')->restrictOnDelete();
        });

        Schema::table('pengajuan_yudisium', function (Blueprint $table) {
            $table->dropForeign(['yudisium_event_id']);
            $table->foreign('yudisium_event_id')->references('id')->on('yudisium_events')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pengajuan_yudisium', function (Blueprint $table) {
            $table->dropForeign(['yudisium_event_id']);
            $table->foreign('yudisium_event_id')->references('id')->on('yudisium_events')->cascadeOnDelete();
        });

        Schema::table('yudisium_events', function (Blueprint $table) {
            $table->dropForeign(['form_id']);
            $table->foreign('form_id')->references('id')->on('forms')->cascadeOnDelete();
        });

        Schema::table('pengajuan_field_values', function (Blueprint $table) {
            $table->dropForeign(['form_field_id']);
            $table->foreign('form_field_id')->references('id')->on('form_fields')->cascadeOnDelete();
        });

        Schema::table('form_fields', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
