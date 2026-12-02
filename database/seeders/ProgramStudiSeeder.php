<?php

namespace Database\Seeders;

use App\Models\ProgramStudi;
use Illuminate\Database\Seeder;

class ProgramStudiSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $daftarProdi = [
            'Teknologi Rekayasa Perangkat Lunak (TRPL)',
            'Teknologi Rekayasa Internet (TRI)',
            'Teknologi Rekayasa Instrumentasi dan Kontrol (TRIK)',
            'Teknologi Rekayasa Elektro (TRE)',
        ];

        foreach ($daftarProdi as $namaProdi) {
            ProgramStudi::query()->firstOrCreate(['nama_prodi' => $namaProdi]);
        }
    }
}
