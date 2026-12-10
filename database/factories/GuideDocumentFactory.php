<?php

namespace Database\Factories;

use App\Models\GuideDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GuideDocument>
 */
class GuideDocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kategori' => 'panduan_pengajuan',
            'audience' => GuideDocument::AUDIENCE_MAHASISWA,
            'judul' => 'Panduan Pengajuan Yudisium',
            'file_path' => 'panduan/panduan_pengajuan.pdf',
            'nama_file_asli' => 'panduan.pdf',
            'ukuran' => 1024,
        ];
    }

    public function panduanPenggunaan(): static
    {
        return $this->state(fn () => [
            'kategori' => 'panduan_penggunaan',
            'audience' => GuideDocument::AUDIENCE_STAF_PEJABAT,
            'judul' => 'Panduan Penggunaan SIYUDIS',
            'file_path' => 'panduan/panduan_penggunaan.pdf',
        ]);
    }
}
