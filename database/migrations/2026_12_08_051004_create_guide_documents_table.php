<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dokumen panduan dan template unduhan (GLB-06). Satu dokumen per kategori;
 * file disimpan di disk private.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guide_documents', function (Blueprint $table) {
            $table->id();
            $table->string('kategori', 50)->unique();
            $table->string('audience', 20);
            $table->string('judul');
            $table->string('file_path');
            $table->string('nama_file_asli');
            $table->unsignedInteger('ukuran');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guide_documents');
    }
};
