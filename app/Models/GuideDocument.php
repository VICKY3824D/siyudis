<?php

namespace App\Models;

use Database\Factories\GuideDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Panduan atau template unduhan, satu per kategori (GLB-06).
 */
class GuideDocument extends Model
{
    /** @use HasFactory<GuideDocumentFactory> */
    use HasFactory;

    public const DISK = 'local';

    public const AUDIENCE_MAHASISWA = 'mahasiswa';

    public const AUDIENCE_STAF_PEJABAT = 'staf_pejabat';

    /**
     * Kategori tetap beserta audience, judul bawaan, dan role yang boleh mengunggah/menghapus.
     *
     * @var array<string, array{audience: string, judul: string, pengelola: list<string>}>
     */
    public const KATEGORI = [
        'panduan_pengajuan' => [
            'audience' => self::AUDIENCE_MAHASISWA,
            'judul' => 'Panduan Pengajuan Yudisium',
            'pengelola' => ['staf_akademik', 'super_admin'],
        ],
        'template_form_pengajuan' => [
            'audience' => self::AUDIENCE_MAHASISWA,
            'judul' => 'Form Pengajuan Yudisium',
            'pengelola' => ['staf_akademik', 'super_admin'],
        ],
        'template_pembatalan_mk_pilihan' => [
            'audience' => self::AUDIENCE_MAHASISWA,
            'judul' => 'Form Pembatalan Mata Kuliah Pilihan',
            'pengelola' => ['staf_akademik', 'super_admin'],
        ],
        'template_checklist_judul_ta' => [
            'audience' => self::AUDIENCE_MAHASISWA,
            'judul' => 'Form Checklist Judul TA',
            'pengelola' => ['staf_akademik', 'super_admin'],
        ],
        'panduan_penggunaan' => [
            'audience' => self::AUDIENCE_STAF_PEJABAT,
            'judul' => 'Panduan Penggunaan SIYUDIS',
            'pengelola' => ['super_admin'],
        ],
    ];

    protected $fillable = [
        'kategori',
        'audience',
        'judul',
        'file_path',
        'nama_file_asli',
        'ukuran',
        'uploaded_by',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return [
            'ukuran' => 'integer',
        ];
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Audience yang boleh dilihat role ini. Staf juga melihat dokumen mahasiswa karena ia pengelolanya.
     *
     * @return list<string>
     */
    public static function audienceUntuk(?string $role): array
    {
        return match ($role) {
            'super_admin', 'staf_akademik' => [self::AUDIENCE_MAHASISWA, self::AUDIENCE_STAF_PEJABAT],
            'kaprodi', 'manit', 'kadep' => [self::AUDIENCE_STAF_PEJABAT],
            'mahasiswa' => [self::AUDIENCE_MAHASISWA],
            default => [],
        };
    }

    /**
     * Cukup salah satu role akun yang berwenang, karena staf bisa merangkap super admin.
     *
     * @param  list<string>  $namaRole
     */
    public static function bolehDikelola(string $kategori, array $namaRole): bool
    {
        return array_intersect($namaRole, self::KATEGORI[$kategori]['pengelola'] ?? []) !== [];
    }
}
