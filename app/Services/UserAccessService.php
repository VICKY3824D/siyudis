<?php

namespace App\Services;

use App\Exceptions\AksiDitolakException;
use App\Models\BeritaAcara;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Aturan manajemen akun oleh super admin: perubahan role/prodi, aktif/nonaktif,
 * dan hapus permanen (SA-02, SA-03).
 */
class UserAccessService
{
    public function __construct(private PencatatRiwayat $pencatat) {}

    /**
     * Buat akun non-mahasiswa dengan satu role atau role ganda staf + super admin.
     *
     * @param  array{nama: string, email: string, role_id?: int, role_ids?: list<int>, program_studi_id?: int|null, nomor_induk?: string|null}  $data
     */
    public function buat(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $roles = Role::query()->whereKey($data['role_ids'] ?? [$data['role_id']])->get();

            $user = User::create([
                'nomor_induk' => $data['nomor_induk'] ?? 'STAFF-'.Str::random(8),
                'nama' => $data['nama'],
                'email' => $data['email'],
                'role_id' => $this->roleUtama($roles)->id,
                'program_studi_id' => $data['program_studi_id'] ?? null,
                'password' => bcrypt(Str::random(16)),
            ]);

            $user->roles()->sync($roles->modelKeys());

            return $user->load(['role', 'roles']);
        });
    }

    /**
     * Ubah role dan/atau prodi user. Role ganda dikirim lewat role_ids; super admin
     * terakhir harus menunjuk super admin lain sebelum melepas role super admin.
     *
     * @param  array{nama?: string, role_id?: int, role_ids?: list<int>, program_studi_id?: int|null, nomor_induk?: string|null}  $data
     */
    public function ubahAkses(User $pelaku, User $user, array $data): User
    {
        // NIP yang dikosongkan berarti tidak diubah
        if (($data['nomor_induk'] ?? null) === null) {
            unset($data['nomor_induk']);
        }

        return DB::transaction(function () use ($pelaku, $user, $data) {
            $user = User::query()->with(['role', 'roles', 'programStudi'])->lockForUpdate()->findOrFail($user->id);

            $roleIdsBaru = $data['role_ids'] ?? (array_key_exists('role_id', $data) ? [$data['role_id']] : null);
            $rolesBaru = $roleIdsBaru === null ? null : Role::query()->whereKey($roleIdsBaru)->get();

            $roleLama = $user->role;
            $namaRoleLama = $user->namaRole();
            $roleBaru = $rolesBaru === null ? $roleLama : $this->roleUtama($rolesBaru);
            $prodiBaru = array_key_exists('program_studi_id', $data) ? $data['program_studi_id'] : $user->program_studi_id;

            $roleBerubah = $roleBaru?->id !== $roleLama?->id;
            $prodiBerubah = (int) $prodiBaru !== (int) $user->program_studi_id;

            if ($rolesBaru !== null && $user->isSuperAdmin() && ! $rolesBaru->contains('name', 'super_admin')) {
                $this->pastikanBukanSuperAdminTerakhir($user, 'melepas role super admin');
            }

            $jabatanBerubah = ($roleBerubah && ($user->isPejabat() || $this->isRoleJabatan($roleBaru)))
                || ($prodiBerubah && $user->isKaprodi() && ! $roleBerubah);

            if ($jabatanBerubah) {
                $this->pastikanTidakAdaPeriodeBerjalan('Pergantian jabatan');
            }

            if (($roleBerubah || $prodiBerubah) && $user->is_active && $this->isRoleJabatan($roleBaru)) {
                $this->pastikanJabatanKosong($user, $roleBaru, $prodiBaru);
            }

            $prodiLama = $user->programStudi?->nama_prodi;
            $nomorIndukLama = $user->nomor_induk;
            $user->update(Arr::except($data, ['role_ids']) + ['role_id' => $roleBaru?->id]);

            if ($rolesBaru !== null) {
                $user->roles()->sync($rolesBaru->modelKeys());
            }

            $user->load(['role', 'roles', 'programStudi']);

            $this->catatPerubahanAkses($pelaku, $user, $namaRoleLama, $prodiLama, $nomorIndukLama);

            return $user;
        });
    }

    /**
     * Aktifkan atau nonaktifkan akun. Menonaktifkan mencabut semua token (K-43).
     */
    public function ubahStatus(User $pelaku, User $user, bool $aktif): User
    {
        return DB::transaction(function () use ($pelaku, $user, $aktif) {
            $user = User::query()->with(['role', 'roles', 'programStudi'])->lockForUpdate()->findOrFail($user->id);

            if ($user->is_active === $aktif) {
                return $user;
            }

            if ($aktif) {
                if ($user->isPejabat()) {
                    $this->pastikanJabatanKosong($user, $user->role, $user->program_studi_id);
                }
            } else {
                if ($user->isSuperAdmin()) {
                    $this->pastikanBukanSuperAdminTerakhir($user, 'dinonaktifkan');
                }

                if ($user->isPejabat()) {
                    $this->pastikanTidakAdaPeriodeBerjalan('Pejabat tidak dapat dinonaktifkan');
                }
            }

            $user->update(['is_active' => $aktif]);

            if (! $aktif) {
                $user->tokens()->delete();
            }

            $this->pencatat->catat(
                $pelaku,
                'akun',
                'perubahan_data',
                $user,
                "Akun {$user->nama} ".($aktif ? 'diaktifkan' : 'dinonaktifkan'),
                null,
                ['is_active' => ['lama' => $aktif ? '0' : '1', 'baru' => $aktif ? '1' : '0']],
            );

            return $user;
        });
    }

    /**
     * Hapus permanen akun beserta tokennya. Riwayat aktivitas tetap tersimpan.
     */
    public function hapus(User $pelaku, User $user): void
    {
        DB::transaction(function () use ($pelaku, $user) {
            $user = User::query()->with(['role', 'roles'])->lockForUpdate()->findOrFail($user->id);

            if ($user->isSuperAdmin()) {
                $this->pastikanBukanSuperAdminTerakhir($user, 'dihapus');
            }

            if ($user->isPejabat()) {
                $this->pastikanTidakAdaPeriodeBerjalan('Pejabat tidak dapat dihapus');
            }

            $pengajuanBerjalan = $user->pengajuanYudisium()
                ->where('status', '!=', 'completed')
                ->exists();

            if ($pengajuanBerjalan) {
                throw new AksiDitolakException('User masih memiliki pengajuan yudisium yang sedang berjalan');
            }

            $masukBaTerbit = BeritaAcara::query()
                ->where('status', BeritaAcaraApprovalService::COMPLETED)
                ->whereHas('pengajuan', fn ($query) => $query->where('user_id', $user->id))
                ->exists();

            if ($masukBaTerbit) {
                throw new AksiDitolakException('User sudah tercantum di berita acara yang terbit dan tidak dapat dihapus permanen. Nonaktifkan akunnya.');
            }

            $this->pencatat->catat(
                $pelaku,
                'akun',
                'perubahan_data',
                $user,
                "Akun {$user->nama} ({$user->email}) dihapus permanen",
            );

            $user->tokens()->delete();
            $user->delete();
        });
    }

    /**
     * Role utama untuk users.role_id: super admin kalau dipegang, selain itu satu-satunya role.
     *
     * @param  Collection<int, Role>  $roles
     */
    private function roleUtama(Collection $roles): Role
    {
        return $roles->firstWhere('name', 'super_admin') ?? $roles->first();
    }

    private function isRoleJabatan(?Role $role): bool
    {
        return in_array($role?->name, User::ROLE_JABATAN, true);
    }

    private function pastikanBukanSuperAdminTerakhir(User $user, string $aksi): void
    {
        $superAdminAktifLain = User::query()
            ->whereKeyNot($user->id)
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('name', 'super_admin'))
            ->exists();

        if (! $superAdminAktifLain) {
            throw new AksiDitolakException("Super admin terakhir tidak dapat {$aksi}. Tunjuk staf lain menjadi super admin terlebih dahulu.");
        }
    }

    private function pastikanTidakAdaPeriodeBerjalan(string $aksi): void
    {
        if (YudisiumEvent::adaPeriodeBerjalan()) {
            throw new AksiDitolakException("{$aksi} selama periode yudisium berjalan. Tutup periode terlebih dahulu.");
        }
    }

    /**
     * Satu Kaprodi aktif per prodi, satu Kadep, dan satu Manit (K-18, K-34).
     */
    private function pastikanJabatanKosong(User $user, Role $role, ?int $programStudiId): void
    {
        if ($role->name === 'kaprodi' && ! $programStudiId) {
            throw new AksiDitolakException('Kaprodi wajib memiliki program studi.', 422);
        }

        $pemegangLain = User::query()
            ->whereKeyNot($user->id)
            ->where('is_active', true)
            ->where('role_id', $role->id)
            ->when($role->name === 'kaprodi', fn ($query) => $query->where('program_studi_id', $programStudiId))
            ->first();

        if ($pemegangLain) {
            $jabatan = $role->name === 'kaprodi' ? 'Kaprodi program studi ini' : ucfirst($role->name);

            throw new AksiDitolakException("{$jabatan} masih dipegang {$pemegangLain->nama}. Lepas jabatan tersebut terlebih dahulu.", 422);
        }
    }

    /**
     * Catat perubahan role, prodi, dan/atau NIP user ke riwayat (N-06).
     *
     * @param  list<string>  $namaRoleLama
     */
    private function catatPerubahanAkses(User $pelaku, User $user, array $namaRoleLama, ?string $prodiLama, ?string $nomorIndukLama): void
    {
        $perubahan = [];
        $roleLama = collect($namaRoleLama)->sort()->implode(', ') ?: null;
        $roleBaru = collect($user->namaRole())->sort()->implode(', ') ?: null;

        if ($roleLama !== $roleBaru) {
            $perubahan['role'] = ['lama' => $roleLama, 'baru' => $roleBaru];
        }

        if ($prodiLama !== $user->programStudi?->nama_prodi) {
            $perubahan['program_studi'] = ['lama' => $prodiLama, 'baru' => $user->programStudi?->nama_prodi];
        }

        $hanyaNip = $perubahan === [];

        if ($nomorIndukLama !== $user->nomor_induk) {
            $perubahan['nomor_induk'] = ['lama' => $nomorIndukLama, 'baru' => $user->nomor_induk];
        }

        if ($perubahan === []) {
            return;
        }

        $this->pencatat->catat(
            $pelaku,
            'akun',
            'perubahan_data',
            $user,
            ($hanyaNip ? 'NIP' : 'Role/prodi')." {$user->nama} diubah",
            null,
            $perubahan,
        );
    }
}
