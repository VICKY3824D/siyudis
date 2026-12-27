<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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

    /**
     * Satu-satunya kombinasi role yang boleh dipegang bersamaan.
     *
     * @var list<string>
     */
    public const ROLE_GANDA = ['staf_akademik', 'super_admin'];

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

        static::saved(function (User $user): void {
            if ($user->role_id && ($user->wasRecentlyCreated || $user->wasChanged('role_id'))) {
                $user->roles()->syncWithoutDetaching([$user->role_id]);
                $user->unsetRelation('roles');
            }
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
     * Semua role user. Role utama (role_id) selalu ikut di sini.
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user');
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

    /**
     * Nama semua role user, termasuk role utama.
     *
     * @return list<string>
     */
    public function namaRole(): array
    {
        return $this->roles->pluck('name')
            ->push($this->role?->name)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function hasRole(string ...$roles): bool
    {
        return array_intersect($roles, $this->namaRole()) !== [];
    }

    public function isMahasiswa(): bool
    {
        return $this->role?->name === 'mahasiswa';
    }

    public function isStafAkademik(): bool
    {
        return $this->hasRole('staf_akademik');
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
        return $this->hasRole('super_admin');
    }

    /**
     * User memegang jabatan Kaprodi, Kadep, atau Manit.
     */
    public function isPejabat(): bool
    {
        return in_array($this->role?->name, self::ROLE_JABATAN, true);
    }

    /**
     * NIP 18 angka. Nomor sementara (STAFF-..., awalan email) dan NIM bukan NIP.
     */
    public function punyaNip(): bool
    {
        return preg_match('/^\d{18}\z/', (string) $this->nomor_induk) === 1;
    }

    /**
     * Alias nama untuk halaman FE yang membaca user.name (tabel mahasiswa di halaman Kaprodi/Manit/Kadep).
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->nama);
    }

    /**
     * Alias NIM untuk halaman FE yang membaca user.nim.
     */
    protected function nim(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->nomor_induk);
    }
}
