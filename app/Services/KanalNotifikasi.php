<?php

namespace App\Services;

use App\Models\NotificationLog;

/**
 * Kanal pengiriman notifikasi. Lempar exception kalau gagal supaya job mencoba ulang.
 */
interface KanalNotifikasi
{
    public function kirim(NotificationLog $log): void;
}
