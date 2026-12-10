<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataBeritaAcaraMahasiswa extends Model
{
    use HasFactory;

    protected $table = 'data_berita_acara_mahasiswa';

    protected $fillable = [
        'pengajuan_id',
        'ipk',
        'persen_nilai_d',
        'sks_ditempuh',
        'similarity_index',
        'skor_bahasa_inggris',
        'sertifikat_level',
        'status_judul_pa',
        'sertifikat_kompetensi',
        'status_bebas_pelanggaran',
        'predikat',
        'jenis_tes_bahasa_inggris',
        'judul_pa',
        'penerbit_sertifikat_kompetensi',
        'sertifikat_kegiatan',
        'status_kode_etik',
        'is_skorsing',
    ];

    /**
     * Atribut yang harus terisi agar data penilaian dianggap lengkap (STF-10, STF-11).
     *
     * @var list<string>
     */
    public const ATRIBUT_WAJIB = [
        'ipk', 'persen_nilai_d', 'sks_ditempuh', 'predikat', 'similarity_index',
        'jenis_tes_bahasa_inggris', 'skor_bahasa_inggris', 'status_judul_pa', 'status_kode_etik',
    ];

    public function isLengkap(): bool
    {
        foreach (self::ATRIBUT_WAJIB as $atribut) {
            if ($this->{$atribut} === null || $this->{$atribut} === '') {
                return false;
            }
        }

        return true;
    }

    protected function casts(): array
    {
        return [
            'ipk' => 'decimal:2',
            'persen_nilai_d' => 'decimal:2',
            'similarity_index' => 'decimal:2',
            'status_bebas_pelanggaran' => 'boolean',
            'sertifikat_kegiatan' => 'array',
            'is_skorsing' => 'boolean',
        ];
    }

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(PengajuanYudisium::class, 'pengajuan_id');
    }
}
