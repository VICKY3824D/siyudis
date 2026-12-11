<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RiwayatPerubahan extends Model
{
    use HasFactory;

    protected $table = 'riwayat_perubahan';

    protected $fillable = [
        'user_id',
        'user_nama',
        'role_name',
        'modul',
        'jenis',
        'pengajuan_id',
        'berita_acara_id',
        'target_user_id',
        'yudisium_event_id',
        'ringkasan',
        'catatan',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(PengajuanYudisium::class, 'pengajuan_id');
    }

    public function beritaAcara(): BelongsTo
    {
        return $this->belongsTo(BeritaAcara::class, 'berita_acara_id');
    }

    /**
     * User yang menjadi sasaran aktivitas (misalnya perubahan role atau status akun).
     */
    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function yudisiumEvent(): BelongsTo
    {
        return $this->belongsTo(YudisiumEvent::class, 'yudisium_event_id');
    }

    public function detail(): HasMany
    {
        return $this->hasMany(RiwayatPerubahanDetail::class, 'riwayat_perubahan_id');
    }

    /**
     * Scope: filter daftar dan ringkasan riwayat dari parameter query admin.
     * Kunci kosong diabaikan.
     *
     * @param  Builder<RiwayatPerubahan>  $query
     * @param  array{role_name?: string|null, modul?: string|null, jenis?: string|null, tanggal_dari?: string|null, tanggal_sampai?: string|null, q?: string|null}  $filter
     */
    public function scopeFilter(Builder $query, array $filter): Builder
    {
        foreach (['role_name', 'modul', 'jenis'] as $kolom) {
            $query->when(filled($filter[$kolom] ?? null), fn (Builder $query) => $query->where($kolom, $filter[$kolom]));
        }

        return $query
            ->when(filled($filter['tanggal_dari'] ?? null), fn (Builder $query) => $query->whereDate('created_at', '>=', $filter['tanggal_dari']))
            ->when(filled($filter['tanggal_sampai'] ?? null), fn (Builder $query) => $query->whereDate('created_at', '<=', $filter['tanggal_sampai']))
            ->when(filled($filter['q'] ?? null), function (Builder $query) use ($filter) {
                $q = $filter['q'];

                $query->where(function (Builder $query) use ($q) {
                    $query->whereHas('user', fn (Builder $user) => $user->where('nama', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))
                        ->orWhereHas('pengajuan.user', fn (Builder $user) => $user->where('nama', 'like', "%{$q}%")->orWhere('nomor_induk', 'like', "%{$q}%"));
                });
            });
    }
}
