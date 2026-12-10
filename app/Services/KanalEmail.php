<?php

namespace App\Services;

use App\Mail\NotifikasiMahasiswaMail;
use App\Models\NotificationLog;
use Illuminate\Support\Facades\Mail;

class KanalEmail implements KanalNotifikasi
{
    public function kirim(NotificationLog $log): void
    {
        Mail::to($log->tujuan)->send(new NotifikasiMahasiswaMail($log->judul, $log->pesan));
    }
}
