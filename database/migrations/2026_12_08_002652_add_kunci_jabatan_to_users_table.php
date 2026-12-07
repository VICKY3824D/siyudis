<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Usulan T-18: jabatan unik ditegakkan juga di database lewat kolom kunci jabatan
 * (kaprodi-{prodi}, kadep, manit; NULL untuk user lain atau nonaktif) dengan unique index.
 *
 * Kolom diisi model User (bukan generated column) karena nama role ada di tabel roles.
 * Data lama yang sudah dobel tidak diberi kunci (tetap NULL) dan dicatat ke log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('kunci_jabatan', 50)->nullable()->after('is_active');
        });

        $pejabat = DB::table('users')
            ->join('roles', 'roles.id', '=', 'users.role_id')
            ->whereIn('roles.name', ['kaprodi', 'kadep', 'manit'])
            ->where('users.is_active', true)
            ->orderBy('users.id')
            ->get(['users.id', 'users.program_studi_id', 'roles.name']);

        $terpakai = [];

        foreach ($pejabat as $user) {
            $kunci = $user->name === 'kaprodi'
                ? ($user->program_studi_id ? "kaprodi-{$user->program_studi_id}" : null)
                : $user->name;

            if ($kunci === null) {
                continue;
            }

            if (isset($terpakai[$kunci])) {
                Log::warning('Jabatan dobel saat migrasi kunci_jabatan, user dibiarkan tanpa kunci', [
                    'user_id' => $user->id,
                    'kunci_jabatan' => $kunci,
                    'pemegang_pertama' => $terpakai[$kunci],
                ]);

                continue;
            }

            $terpakai[$kunci] = $user->id;
            DB::table('users')->where('id', $user->id)->update(['kunci_jabatan' => $kunci]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unique('kunci_jabatan');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['kunci_jabatan']);
            $table->dropColumn('kunci_jabatan');
        });
    }
};
