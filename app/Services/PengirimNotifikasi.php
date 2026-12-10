<?php

namespace App\Services;

use App\Exceptions\AksiDitolakException;
use App\Jobs\KirimNotifikasiJob;
use App\Models\BeritaAcara;
use App\Models\NotificationLog;
use App\Models\PengajuanYudisium;
use App\Models\User;

/**
 * Mencatat notifikasi ke notification_logs per kanal dan mengantrekannya di queue
 * database (GLB-08). Job dijalankan setelah transaksi pemicunya commit.
 */
class PengirimNotifikasi
{
    /**
     * @return list<NotificationLog>
     */
    public function kirim(
        User $penerima,
        string $jenis,
        string $judul,
        string $pesan,
        ?PengajuanYudisium $pengajuan = null,
        ?BeritaAcara $beritaAcara = null,
    ): array {
        $dasar = [
            'user_id' => $penerima->id,
            'pengajuan_id' => $pengajuan?->id,
            'berita_acara_id' => $beritaAcara?->id,
            'jenis' => $jenis,
            'judul' => $judul,
            'pesan' => $pesan,
        ];

        $email = NotificationLog::create([
            ...$dasar,
            'kanal' => NotificationLog::KANAL_EMAIL,
            'tujuan' => $penerima->email,
            'status' => NotificationLog::STATUS_ANTRI,
        ]);
        KirimNotifikasiJob::dispatch($email)->afterCommit();

        $nomorWa = $pengajuan ? $this->nomorWa($pengajuan) : null;
        $whatsAppAktif = config('notifikasi.whatsapp.enabled') && $nomorWa !== null;

        $whatsApp = NotificationLog::create([
            ...$dasar,
            'kanal' => NotificationLog::KANAL_WHATSAPP,
            'tujuan' => $nomorWa,
            'status' => $whatsAppAktif ? NotificationLog::STATUS_ANTRI : NotificationLog::STATUS_DILEWATI,
            'error' => $whatsAppAktif ? null : ($nomorWa === null ? 'Nomor WhatsApp tidak tersedia' : 'Provider WhatsApp belum ditentukan (T-26)'),
        ]);

        if ($whatsAppAktif) {
            KirimNotifikasiJob::dispatch($whatsApp)->afterCommit();
        }

        return [$email, $whatsApp];
    }

    /**
     * Kirim ulang manual oleh staf, hanya untuk email yang gagal.
     */
    public function kirimUlang(NotificationLog $log): NotificationLog
    {
        if ($log->kanal !== NotificationLog::KANAL_EMAIL || $log->status !== NotificationLog::STATUS_GAGAL) {
            throw new AksiDitolakException('Hanya email yang gagal terkirim yang bisa dikirim ulang.');
        }

        $log->update([
            'status' => NotificationLog::STATUS_ANTRI,
            'percobaan' => 0,
            'error' => null,
        ]);

        KirimNotifikasiJob::dispatch($log);

        return $log;
    }

    public static function kanal(string $kanal): KanalNotifikasi
    {
        return $kanal === NotificationLog::KANAL_WHATSAPP ? app(KanalWhatsApp::class) : app(KanalEmail::class);
    }

    private function nomorWa(PengajuanYudisium $pengajuan): ?string
    {
        return $pengajuan->fieldValues()
            ->with('formField')
            ->get()
            ->first(fn ($fieldValue) => $fieldValue->formField?->isNomorWa())
            ?->value;
    }
}
