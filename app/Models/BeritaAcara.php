<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BeritaAcara extends Model
{
    use HasFactory;

    protected $table = 'berita_acara';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_DITOLAK = 'ditolak';

    public const STATUS_TERBIT = 'completed';

    public const KONFIRMASI_MENUNGGU = 'menunggu';

    public const KONFIRMASI_DIKONFIRMASI = 'dikonfirmasi';

    public const KONFIRMASI_PERLU_REVISI = 'perlu_revisi';

    public function isTerbit(): bool
    {
        return $this->status === self::STATUS_TERBIT;
    }

    /**
     * Status BA yang datanya masih boleh diubah staf. Selama approval atau setelah
     * terbit, data penilaian mahasiswa di dalamnya dikunci (STF-12, K-37).
     *
     * @var list<string>
     */
    public const STATUS_BISA_DIUBAH = [self::STATUS_DRAFT, self::STATUS_DITOLAK];

    /**
     * Path file PDF final internal (unduh lewat GET /api/berita-acara/{id}/export) dan
     * salinan template yang dikunci saat diajukan; keduanya tidak perlu dikirim ke FE.
     *
     * @var list<string>
     */
    protected $hidden = ['pdf_path', 'template_html'];

    protected $fillable = [
        'yudisium_event_id',
        'program_studi_id',
        'nomor_surat',
        'tanggal_surat',
        'periode',
        'status',
        'current_cycle',
        'diajukan_by',
        'diajukan_at',
        'draft_dikirim_at',
        'template_versi',
        'template_html',
        'catatan_revisi_internal',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_surat' => 'date',
            'current_cycle' => 'integer',
            'diajukan_at' => 'datetime',
            'draft_dikirim_at' => 'datetime',
            'terbit_at' => 'datetime',
        ];
    }

    public function yudisiumEvent(): BelongsTo
    {
        return $this->belongsTo(YudisiumEvent::class, 'yudisium_event_id');
    }

    public function programStudi(): BelongsTo
    {
        return $this->belongsTo(ProgramStudi::class, 'program_studi_id');
    }

    /**
     * Mahasiswa yang dikeluarkan dari BA ini karena skorsing (STF-19).
     */
    public function skorsing(): HasMany
    {
        return $this->hasMany(Skorsing::class, 'berita_acara_id');
    }

    public function pengajuan(): BelongsToMany
    {
        return $this->belongsToMany(PengajuanYudisium::class, 'berita_acara_pengajuan', 'berita_acara_id', 'pengajuan_id')
            ->withPivot(['status_konfirmasi', 'catatan_revisi', 'catatan_revisi_at', 'dikonfirmasi_at'])
            ->withTimestamps();
    }

    public function diajukanBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diajukan_by');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(BeritaAcaraApproval::class, 'berita_acara_id')
            ->orderBy('cycle')
            ->orderBy('acted_at');
    }

    public function approvalForRole(string $role, ?int $cycle = null): ?BeritaAcaraApproval
    {
        $targetCycle = $cycle ?? $this->current_cycle ?? 1;

        if ($this->relationLoaded('approvals')) {
            return $this->approvals
                ->first(fn (BeritaAcaraApproval $approval) => (int) $approval->cycle === (int) $targetCycle && $approval->role === $role);
        }

        return $this->approvals()
            ->where('cycle', $targetCycle)
            ->where('role', $role)
            ->first();
    }

    public function hasApproved(string $role, ?int $cycle = null): bool
    {
        return $this->approvalForRole($role, $cycle)?->status === BeritaAcaraApproval::STATUS_APPROVED;
    }

    public function riwayatPerubahan(): HasMany
    {
        return $this->hasMany(RiwayatPerubahan::class, 'berita_acara_id');
    }
}
