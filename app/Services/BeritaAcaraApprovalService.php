<?php

namespace App\Services;

use App\Exceptions\ApprovalException;
use App\Models\BeritaAcara;
use App\Models\BeritaAcaraApproval;
use App\Models\NotificationLog;
use App\Models\PengajuanYudisium;
use App\Models\TandaTangan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BeritaAcaraApprovalService
{
    public const DIAJUKAN = 'diajukan';

    public const APPROVED_KAPRODI = 'approved_kaprodi';

    public const APPROVED_MANIT = 'approved_manit';

    public const COMPLETED = 'completed';

    public const DITOLAK = 'ditolak';

    /**
     * Alur berjenjang Kaprodi, lalu Manit, lalu Kadep (K-10): status yang ditunggu
     * tiap role dan status setelah role itu menyetujui.
     *
     * @var array<string, array{menunggu: string, berikutnya: string}>
     */
    public const TAHAP = [
        'kaprodi' => ['menunggu' => self::DIAJUKAN, 'berikutnya' => self::APPROVED_KAPRODI],
        'manit' => ['menunggu' => self::APPROVED_KAPRODI, 'berikutnya' => self::APPROVED_MANIT],
        'kadep' => ['menunggu' => self::APPROVED_MANIT, 'berikutnya' => self::COMPLETED],
    ];

    public function __construct(
        private PencatatRiwayat $pencatat,
        private PenerbitanBeritaAcaraService $penerbitan,
        private PengirimNotifikasi $notifikasi,
    ) {}

    /**
     * @param  'kaprodi'|'manit'|'kadep'  $role
     */
    public function approve(BeritaAcara $beritaAcara, User $user, string $role): BeritaAcara
    {
        return $this->transition($beritaAcara, function (BeritaAcara $ba) use ($user, $role) {
            $this->ensureStatus($ba, self::TAHAP[$role]['menunggu'], 'di-approve '.ucfirst($role));
            $this->ensureNip($ba, $user, $role);
            $this->ensureNomor($ba, $role);
            $this->recordApproval($ba, $user, $role);

            $ba->status = self::TAHAP[$role]['berikutnya'];
            $ba->save();

            // BA terbit otomatis setelah approval Kadep, tanpa tombol manual (K-13)
            if ($ba->status === self::COMPLETED) {
                $this->setStatusPengajuan($ba, 'completed');
                $this->penerbitan->terbitkan($ba);
                $this->notifikasiTerbit($ba);
            }

            $this->catatPengesahan($ba, $user, $role);
        });
    }

    /**
     * @param  'kaprodi'|'manit'|'kadep'  $role
     */
    public function reject(BeritaAcara $beritaAcara, User $user, string $catatan, string $role): BeritaAcara
    {
        return $this->transition($beritaAcara, function (BeritaAcara $ba) use ($user, $catatan, $role) {
            $this->ensureStatus($ba, self::TAHAP[$role]['menunggu'], 'direject '.ucfirst($role));
            $this->resetKeStafAkademik($ba, $user, $role, $catatan);
        });
    }

    /**
     * Reject = catat keputusan penolakan pada cycle aktif dan majukan current_cycle.
     * Mahasiswa tetap di BA; staf memperbaiki lalu mengajukan ulang BA yang sama,
     * mulai lagi dari Kaprodi (usulan T-27, K-12).
     */
    private function resetKeStafAkademik(BeritaAcara $ba, User $user, string $role, string $catatan): void
    {
        $cycle = $ba->current_cycle ?? 1;

        BeritaAcaraApproval::updateOrCreate(
            [
                'berita_acara_id' => $ba->id,
                'cycle' => $cycle,
                'role' => $role,
            ],
            [
                'user_id' => $user->id,
                'approver_nama' => $user->nama,
                'status' => BeritaAcaraApproval::STATUS_REJECTED,
                'signature_path' => null,
                'catatan' => $catatan,
                'acted_at' => now(),
            ],
        );

        $ba->unsetRelation('approvals');

        $ba->update([
            'status' => self::DITOLAK,
            'current_cycle' => $cycle + 1,
            'catatan_revisi_internal' => $catatan,
        ]);

        $this->pencatat->catat(
            $user,
            'berita_acara',
            'dikembalikan',
            $ba,
            "Berita acara cycle {$cycle} dikembalikan ".ucfirst($role).' ke Staf Akademik',
            $catatan,
        );
    }

    private function notifikasiTerbit(BeritaAcara $ba): void
    {
        $ba->pengajuan()->with('user')->get()->each(fn (PengajuanYudisium $pengajuan) => $this->notifikasi->kirim(
            $pengajuan->user,
            NotificationLog::JENIS_BA_TERBIT,
            'Berita acara yudisium sudah terbit',
            'Berita acara yudisium kamu sudah disahkan dan terbit. Dokumen resmi bisa diunduh di SIYUDIS.',
            $pengajuan,
            $ba,
        ));
    }

    private function catatPengesahan(BeritaAcara $ba, User $user, string $role): void
    {
        $this->pencatat->catat(
            $user,
            'berita_acara',
            'pengesahan',
            $ba,
            'Berita acara cycle '.($ba->current_cycle ?? 1).' disetujui '.ucfirst($role),
        );
    }

    private function setStatusPengajuan(BeritaAcara $ba, string $status): void
    {
        PengajuanYudisium::whereIn('id', $ba->pengajuan()->pluck('pengajuan_yudisium.id'))
            ->update(['status' => $status]);
    }

    private function ensureStatus(BeritaAcara $ba, string $expected, string $aksi): void
    {
        if ($ba->status !== $expected) {
            throw new ApprovalException("Berita acara dengan status {$ba->status} tidak dapat {$aksi}.", 409);
        }
    }

    /**
     * Catat approval beserta snapshot nama dan file tanda tangan pada tabel berita_acara_approvals.
     */
    private function recordApproval(BeritaAcara $ba, User $user, string $role): void
    {
        $tandaTangan = $this->ensureSignature($user);
        $cycle = $ba->current_cycle ?? 1;

        BeritaAcaraApproval::create([
            'berita_acara_id' => $ba->id,
            'cycle' => $cycle,
            'role' => $role,
            'user_id' => $user->id,
            'approver_nama' => $user->nama,
            'status' => BeritaAcaraApproval::STATUS_APPROVED,
            'signature_path' => $this->snapshotSignature($ba, $tandaTangan, $role, $cycle),
            'catatan' => null,
            'acted_at' => now(),
        ]);

        $ba->unsetRelation('approvals');
    }

    /**
     * NIP dicetak di BA, jadi pejabat tanpa NIP tidak bisa mengesahkan. Di tahap Kadep, NIP
     * Kaprodi dan Manit dicek lagi karena BA langsung terbit.
     */
    private function ensureNip(BeritaAcara $ba, User $user, string $role): void
    {
        if (! $user->punyaNip()) {
            throw new ApprovalException('NIP Anda belum diisi. Lengkapi NIP di halaman profil atau hubungi super admin sebelum menyetujui.', 422);
        }

        if (self::TAHAP[$role]['berikutnya'] !== self::COMPLETED) {
            return;
        }

        foreach (['kaprodi', 'manit'] as $roleSebelumnya) {
            $approval = $ba->approvalForRole($roleSebelumnya);

            if ($approval && ! $approval->user?->punyaNip()) {
                throw new ApprovalException("Berita acara belum bisa terbit karena NIP {$approval->approver_nama} (".ucfirst($roleSebelumnya).') belum diisi. Hubungi super admin.', 422);
            }
        }
    }

    /**
     * Nomor dicetak di BA dan dikunci setelah terbit. Dicek di tahap Kadep, bukan saat diajukan,
     * karena FE menyimpan nomor sesudah BA diajukan.
     */
    private function ensureNomor(BeritaAcara $ba, string $role): void
    {
        if (self::TAHAP[$role]['berikutnya'] === self::COMPLETED && blank($ba->nomor_surat)) {
            throw new ApprovalException('Berita acara belum bisa terbit karena nomornya belum diisi. Hubungi staf akademik.', 422);
        }
    }

    private function ensureSignature(User $user): TandaTangan
    {
        $tandaTangan = $user->tandaTangan;

        if (! $tandaTangan) {
            throw new ApprovalException('Anda belum mengupload e-signature. Upload dulu lewat POST /signature.', 422);
        }

        // Approve tanpa file tanda tangan akan menghasilkan dokumen tanpa tanda tangan (N-07)
        $path = $tandaTangan->getRawOriginal('file_path');

        if (! $path || ! Storage::disk('public')->exists($path)) {
            throw new ApprovalException('File e-signature Anda tidak ditemukan. Unggah ulang tanda tangan sebelum menyetujui.', 422);
        }

        return $tandaTangan;
    }

    /**
     * Salin file tanda tangan ke path snapshot terpisah agar tidak terpengaruh
     * ketika pejabat mengganti atau menghapus e-signature di kemudian hari.
     */
    private function snapshotSignature(BeritaAcara $ba, TandaTangan $tandaTangan, string $role, int $cycle): string
    {
        $sourcePath = $tandaTangan->getRawOriginal('file_path');

        $extension = pathinfo($sourcePath, PATHINFO_EXTENSION);
        $filename = "ba-{$ba->id}-c{$cycle}-{$role}-".Str::uuid().($extension !== '' ? ".{$extension}" : '');
        $snapshotPath = "tanda-tangan-snapshots/{$filename}";

        Storage::disk('public')->copy($sourcePath, $snapshotPath);

        return $snapshotPath;
    }

    /**
     * Jalankan perubahan status dalam transaksi + row lock, supaya dua aksi
     * yang masuk bersamaan pada BA yang sama tidak saling menimpa.
     */
    private function transition(BeritaAcara $ba, callable $callback): BeritaAcara
    {
        return DB::transaction(function () use ($ba, $callback) {
            $locked = BeritaAcara::query()->lockForUpdate()->findOrFail($ba->getKey());

            $callback($locked);

            return $locked->fresh(['programStudi', 'yudisiumEvent', 'pengajuan.user', 'approvals.user']);
        });
    }
}
