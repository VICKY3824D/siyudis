<?php

namespace App\Services;

use App\Models\NotificationLog;
use RuntimeException;

/**
 * Disiapkan tanpa provider sampai T-26 terjawab. Selama config
 * notifikasi.whatsapp.enabled bernilai false, log WhatsApp ditandai "dilewati"
 * dan kanal ini tidak dipanggil.
 */
class KanalWhatsApp implements KanalNotifikasi
{
    public function kirim(NotificationLog $log): void
    {
        throw new RuntimeException('Provider WhatsApp belum dikonfigurasi (T-26).');
    }
}
