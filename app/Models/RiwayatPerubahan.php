<?php

namespace App\Models;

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
}
