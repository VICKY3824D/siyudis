<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat perubahan tidak ikut terhapus saat pelaku, pengajuan, atau BA dihapus (N-06).
 * Nama pelaku disimpan sebagai snapshot, dan riwayat bisa merujuk user sasaran
 * (perubahan role/akun) atau periode yudisium.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('riwayat_perubahan', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['pengajuan_id']);
            $table->dropForeign(['berita_acara_id']);
        });

        Schema::table('riwayat_perubahan', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->string('user_nama')->nullable()->after('user_id');
            $table->foreignId('target_user_id')->nullable()->after('berita_acara_id');
            $table->foreignId('yudisium_event_id')->nullable()->after('target_user_id');

            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('pengajuan_id')->references('id')->on('pengajuan_yudisium')->nullOnDelete();
            $table->foreign('berita_acara_id')->references('id')->on('berita_acara')->nullOnDelete();
            $table->foreign('target_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('yudisium_event_id')->references('id')->on('yudisium_events')->nullOnDelete();
        });

        DB::table('riwayat_perubahan')
            ->whereNull('user_nama')
            ->update([
                'user_nama' => DB::raw('(select nama from users where users.id = riwayat_perubahan.user_id)'),
            ]);
    }

    public function down(): void
    {
        Schema::table('riwayat_perubahan', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['pengajuan_id']);
            $table->dropForeign(['berita_acara_id']);
            $table->dropForeign(['target_user_id']);
            $table->dropForeign(['yudisium_event_id']);
        });

        DB::table('riwayat_perubahan')->whereNull('user_id')->delete();

        Schema::table('riwayat_perubahan', function (Blueprint $table) {
            $table->dropColumn(['user_nama', 'target_user_id', 'yudisium_event_id']);
            $table->foreignId('user_id')->nullable(false)->change();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('pengajuan_id')->references('id')->on('pengajuan_yudisium')->cascadeOnDelete();
            $table->foreign('berita_acara_id')->references('id')->on('berita_acara')->cascadeOnDelete();
        });
    }
};
