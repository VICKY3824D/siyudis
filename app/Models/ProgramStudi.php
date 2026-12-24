<?php

namespace App\Models;

use Database\Factories\ProgramStudiFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgramStudi extends Model
{
    /** @use HasFactory<ProgramStudiFactory> */
    use HasFactory;

    protected $table = 'program_studi';

    protected $fillable = [
        'nama_prodi',
        'kaprodi_id',
        'berita_acara_template',
        'berita_acara_template_versi',
        'berita_acara_template_file_name',
        'berita_acara_template_updated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'berita_acara_template_updated_at' => 'datetime',
        ];
    }

    /**
     * Kode prodi dari singkatan dalam kurung di nama_prodi, misalnya "Teknologi Rekayasa
     * Perangkat Lunak (TRPL)" menjadi "TRPL". Null kalau nama tidak memuat singkatan.
     */
    protected function kode(): Attribute
    {
        return Attribute::get(
            fn (): ?string => preg_match('/\(([A-Z]+)\)/', (string) $this->nama_prodi, $matches) ? $matches[1] : null,
        );
    }

    /**
     * Label singkat untuk ringkasan riwayat: kode kalau ada, selain itu nama lengkap.
     */
    public function label(): string
    {
        return $this->kode ?? $this->nama_prodi;
    }

    public function kaprodi(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kaprodi_id');
    }
}
