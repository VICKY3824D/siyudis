<?php

namespace App\Models;

use Database\Factories\NotificationLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu notifikasi ke satu penerima lewat satu kanal (GLB-08).
 */
class NotificationLog extends Model
{
    /** @use HasFactory<NotificationLogFactory> */
    use HasFactory;

    public const KANAL_EMAIL = 'email';

    public const KANAL_WHATSAPP = 'whatsapp';

    public const STATUS_ANTRI = 'antri';

    public const STATUS_TERKIRIM = 'terkirim';

    public const STATUS_GAGAL = 'gagal';

    public const STATUS_DILEWATI = 'dilewati';

    public const JENIS_REKAP_KONFIRMASI = 'rekap_konfirmasi';

    public const JENIS_PENGAJUAN_DIKEMBALIKAN = 'pengajuan_dikembalikan';

    public const JENIS_DRAFT_BA_DIKIRIM = 'draft_ba_dikirim';

    public const JENIS_BA_TERBIT = 'ba_terbit';

    protected $fillable = [
        'user_id',
        'pengajuan_id',
        'berita_acara_id',
        'jenis',
        'kanal',
        'tujuan',
        'judul',
        'pesan',
        'status',
        'percobaan',
        'error',
        'dikirim_at',
    ];

    protected function casts(): array
    {
        return [
            'percobaan' => 'integer',
            'dikirim_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(PengajuanYudisium::class, 'pengajuan_id');
    }

    public function beritaAcara(): BelongsTo
    {
        return $this->belongsTo(BeritaAcara::class);
    }
}
