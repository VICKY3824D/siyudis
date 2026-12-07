<?php

namespace App\Services;

use App\Mail\NotifikasiMahasiswaMail;
use App\Mail\RekapDataMahasiswaMail;
use App\Models\NotificationLog;
use Illuminate\Support\Facades\Mail;

class KanalEmail implements KanalNotifikasi
{
    public function kirim(NotificationLog $log): void
    {
        $mail = $log->jenis === NotificationLog::JENIS_REKAP_KONFIRMASI && $log->pengajuan
            ? new RekapDataMahasiswaMail($log->pengajuan->load(['user.programStudi', 'yudisiumEvent', 'dataBeritaAcara']))
            : new NotifikasiMahasiswaMail($log->judul, $log->pesan);

        Mail::to($log->tujuan)->send($mail);
    }
}
