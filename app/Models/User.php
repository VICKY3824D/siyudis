<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Role jabatan yang hanya boleh dipegang satu user aktif (K-18):
     * Kaprodi per prodi, Kadep dan Manit untuk semua prodi.
     *
     * @var list<string>
     */
    public const ROLE_JABATAN = ['kaprodi', 'kadep', 'manit'];

    protected $table = 'users';

    protected $fillable = [
        'nomor_induk',
        'nama',
        'email',
        'google_id',
        'role_id',
        'program_studi_id',
        'is_active',
        'avatar',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Isi kunci_jabatan setiap kali user disimpan (usulan T-18), sehingga unique index
     * di database ikut menolak Kaprodi kedua per prodi, Kadep kedua, atau Manit kedua.
     */
    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            $user->kunci_jabatan = $user->hitungKunciJabatan();
        });
    }

    private function hitungKunciJabatan(): ?string
    {
        if (! ($this->is_active ?? true) || ! $this->role_id) {
            return null;
        }

        $role = $this->relationLoaded('role') && $this->role?->id === (int) $this->role_id
            ? $this->role->name
            : Role::query()->whereKey($this->role_id)->value('name');

        return match ($role) {
            'kaprodi' => $this->program_studi_id ? "kaprodi-{$this->program_studi_id}" : null,
            'kadep', 'manit' => $role,
            default => null,
        };
    }

    /* ==================== RELASI ELOQUENT ==================== */

    /**
     * Role user.
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /**
     * Program studi tempat user bernaung (Mahasiswa / Dosen / Kaprodi).
     */
    public function programStudi(): BelongsTo
    {
        return $this->belongsTo(ProgramStudi::class, 'program_studi_id');
    }

    /**
     * Program studi yang dipimpin (khusus jika user ber-role 'kaprodi').
     */
    public function prodiDipimpin(): HasOne
    {
        return $this->hasOne(ProgramStudi::class, 'kaprodi_id');
    }

    /**
     * File tanda tangan elektronik (e-sign) milik user.
     */
    public function tandaTangan(): HasOne
    {
        return $this->hasOne(TandaTangan::class, 'user_id');
    }

    /**
     * Pengajuan yudisium milik user (khusus Mahasiswa, hanya boleh 1x submit).
     */
    public function pengajuanYudisium(): HasOne
    {
        return $this->hasOne(PengajuanYudisium::class, 'user_id');
    }

    /**
     * Riwayat perubahan yang dilakukan oleh user ini.
     */
    public function riwayatPerubahan(): HasMany
    {
        return $this->hasMany(RiwayatPerubahan::class, 'user_id');
    }

    /* ==================== HELPER METHODS ==================== */

    public function isMahasiswa(): bool
    {
        return $this->role?->name === 'mahasiswa';
    }

    public function isStafAkademik(): bool
    {
        return $this->role?->name === 'staf_akademik';
    }

    public function isKaprodi(): bool
    {
        return $this->role?->name === 'kaprodi';
    }

    public function isManit(): bool
    {
        return $this->role?->name === 'manit';
    }

    public function isKadep(): bool
    {
        return $this->role?->name === 'kadep';
    }

    /**
     * Tahun angkatan dari 2 digit awal NIM (24/... berarti 2024), dipakai untuk filter dokumen (MHS-03).
     */
    public function angkatan(): ?int
    {
        if (! preg_match('/^(\d{2})\//', (string) $this->nomor_induk, $matches)) {
            return null;
        }

        return 2000 + (int) $matches[1];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role?->name === 'super_admin';
    }

    /**
     * User memegang jabatan Kaprodi, Kadep, atau Manit.
     */
    public function isPejabat(): bool
    {
        return in_array($this->role?->name, self::ROLE_JABATAN, true);
    }
}
