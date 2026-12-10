<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengajuan yang dikembalikan staf beserta catatannya (STF-05, MHS-06).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuan_yudisium', function (Blueprint $table) {
            $table->text('catatan_pengembalian')->nullable()->after('catatan_revisi_internal');
            $table->timestamp('dikembalikan_at')->nullable()->after('catatan_pengembalian');
            $table->foreignId('dikembalikan_by')->nullable()->after('dikembalikan_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pengajuan_yudisium', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dikembalikan_by');
            $table->dropColumn(['catatan_pengembalian', 'dikembalikan_at']);
        });
    }
};
