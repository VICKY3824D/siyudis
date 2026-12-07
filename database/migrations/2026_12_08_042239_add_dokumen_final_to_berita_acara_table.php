<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BA terbit otomatis setelah approval Kadep dan PDF finalnya disimpan sekali sebagai
 * file di disk private (STF-17, K-13, N-03).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('berita_acara', function (Blueprint $table) {
            $table->string('pdf_path')->nullable()->after('status');
            $table->timestamp('terbit_at')->nullable()->after('pdf_path');
        });
    }

    public function down(): void
    {
        Schema::table('berita_acara', function (Blueprint $table) {
            $table->dropColumn(['pdf_path', 'terbit_at']);
        });
    }
};
