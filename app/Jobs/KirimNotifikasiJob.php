<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Services\PengirimNotifikasi;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Kirim satu notifikasi; dicoba ulang otomatis sesuai config notifikasi.percobaan.
 */
class KirimNotifikasiJob implements ShouldQueue
{
    use Queueable;

    public int $tries;

    public function __construct(public NotificationLog $log)
    {
        $this->tries = config('notifikasi.percobaan', 3);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return config('notifikasi.jeda', [60, 300]);
    }

    public function handle(): void
    {
        if ($this->log->status === NotificationLog::STATUS_TERKIRIM) {
            return;
        }

        $this->log->increment('percobaan');

        PengirimNotifikasi::kanal($this->log->kanal)->kirim($this->log);

        $this->log->update([
            'status' => NotificationLog::STATUS_TERKIRIM,
            'error' => null,
            'dikirim_at' => now(),
        ]);
    }

    /**
     * Semua percobaan habis. Pesan error disimpan terpotong untuk staf, tidak dikirim ke mahasiswa.
     */
    public function failed(Throwable $exception): void
    {
        $this->log->update([
            'status' => NotificationLog::STATUS_GAGAL,
            'error' => Str::limit($exception->getMessage(), 490),
        ]);
    }
}
