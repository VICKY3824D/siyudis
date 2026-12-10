<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Semua role milik user. Satu user hanya boleh lebih dari satu role untuk pasangan
 * staf akademik + super admin; users.role_id tetap menyimpan role utama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['user_id', 'role_id']);
        });

        DB::table('role_user')->insertUsing(
            ['user_id', 'role_id'],
            DB::table('users')->whereNotNull('role_id')->select('id', 'role_id'),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('role_user');
    }
};
