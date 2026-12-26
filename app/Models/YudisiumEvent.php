<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class YudisiumEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'form_id',
        'nama_event',
        'periode',
        'tgl_buka',
        'tgl_tutup',
        'tgl_yudisium',
        'is_active',
    ];

    protected $casts = [
        'tgl_buka' => 'datetime',
        'tgl_tutup' => 'datetime',
        'tgl_yudisium' => 'datetime',
        'is_active' => 'boolean',
    ];

    /**
     * Accessor untuk nama periode lengkap (gabungan nama_event dan periode).
     */
    public function getNamaPeriodeAttribute(): string
    {
        return trim(($this->nama_event ?? '').' '.($this->periode ?? ''));
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class, 'form_id');
    }

    public function pengajuan(): HasMany
    {
        return $this->hasMany(PengajuanYudisium::class, 'yudisium_event_id');
    }

    /**
     * Event yang benar-benar sedang berlangsung: is_active DAN sekarang berada
     * di antara tgl_buka dan tgl_tutup. Event yang is_active tapi sudah
     * kedaluwarsa (atau belum dibuka) tidak dihitung.
     */
    public function scopeSedangBerlangsung($query)
    {
        return $query->where('is_active', true)
            ->where('tgl_buka', '<=', now())
            ->where('tgl_tutup', '>=', now());
    }

    /**
     * Ada periode yang masih aktif (belum ditutup). Selama itu jabatan pejabat
     * tidak boleh berganti karena BA periode tersebut masih bisa diproses (K-35).
     */
    public static function adaPeriodeBerjalan(): bool
    {
        return static::query()->where('is_active', true)->exists();
    }

    /**
     * Beberapa periode boleh aktif bersamaan. Urutannya: aktif dan sedang dibuka, aktif yang
     * sudah lewat (yang dibuka paling akhir dulu), aktif yang belum dibuka (yang paling dekat
     * dulu), lalu periode yang sudah ditutup. FE memilih periode aktif pertama dari daftar ini.
     */
    public function scopeUrutanUtama(Builder $query): Builder
    {
        $sekarang = now();

        return $query
            ->orderByRaw(
                'CASE WHEN is_active = ? AND tgl_buka <= ? AND tgl_tutup >= ? THEN 0 WHEN is_active = ? AND tgl_buka <= ? THEN 1 WHEN is_active = ? THEN 2 ELSE 3 END',
                [true, $sekarang, $sekarang, true, $sekarang, true],
            )
            ->orderByRaw('CASE WHEN tgl_buka <= ? THEN tgl_buka END DESC', [$sekarang])
            ->orderBy('tgl_buka')
            ->orderByDesc('id');
    }

    /**
     * Periode yang ditampilkan di dashboard: periode aktif pertama menurut urutanUtama.
     */
    public static function periodeUtama(): ?self
    {
        return static::query()->where('is_active', true)->urutanUtama()->first();
    }

    public function isSedangBerlangsung(): bool
    {
        return $this->is_active
            && $this->tgl_buka->lte(now())
            && $this->tgl_tutup->gte(now());
    }
}
