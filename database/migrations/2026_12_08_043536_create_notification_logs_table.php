<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pelacakan notifikasi ke mahasiswa per kanal (GLB-08). Menggantikan kolom email_*
 * di pengajuan_yudisium dari branch mirna/feat/resend-email-status (tidak di-merge).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('pengajuan_id')->nullable()->constrained('pengajuan_yudisium')->nullOnDelete();
            $table->foreignId('berita_acara_id')->nullable()->constrained('berita_acara')->nullOnDelete();
            $table->string('jenis', 50);
            $table->string('kanal', 20);
            $table->string('tujuan')->nullable();
            $table->string('judul');
            $table->text('pesan');
            $table->string('status', 20)->default('antri');
            $table->unsignedSmallInteger('percobaan')->default(0);
            $table->string('error', 500)->nullable();
            $table->timestamp('dikirim_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'kanal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
