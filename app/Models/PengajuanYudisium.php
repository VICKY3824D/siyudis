<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PengajuanYudisium extends Model
{
    use HasFactory;

    protected $table = 'pengajuan_yudisium';

    protected $fillable = [
        'user_id',
        'yudisium_event_id',
        'status',
        'submitted_at',
        'checked_akademik_by',
        'catatan_koreksi_mahasiswa',
        'catatan_revisi_internal',
        'catatan_pengembalian',
        'dikembalikan_at',
        'dikembalikan_by',
    ];

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_DIKEMBALIKAN = 'dikembalikan';

    public const STATUS_CHECKING_AKADEMIK = 'checking_akademik';

    /**
     * Alur cek data mengikuti FE: staf menandai data benar (verified_akademik), melengkapi
     * atribut BA, lalu mengirim draft (waiting_student_confirmation). Mahasiswa memilih Data
     * Benar atau mengirim catatan revisi, lalu staf checklist akhir sebelum BA diajukan.
     */
    public const STATUS_TERVERIFIKASI = 'verified_akademik';

    public const STATUS_MENUNGGU_KONFIRMASI = 'waiting_student_confirmation';

    public const STATUS_DIKONFIRMASI_MAHASISWA = 'confirmed_by_student';

    public const STATUS_REVISI_MAHASISWA = 'student_revision_requested';

    public const STATUS_FINAL_CHECKED = 'final_checked_akademik';

    /**
     * Dikeluarkan dari draft BA karena skorsing (STF-19); mahasiswa mendaftar ulang di periode berikutnya.
     */
    public const STATUS_SKORSING = 'skorsing';

    /**
     * Status yang datanya masih boleh diedit langsung oleh staf (STF-06).
     *
     * @var list<string>
     */
    public const STATUS_BISA_DIEDIT_STAF = ['submitted', 'dikembalikan', 'checking_akademik', 'verified_akademik'];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'dikembalikan_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function yudisiumEvent(): BelongsTo
    {
        return $this->belongsTo(YudisiumEvent::class, 'yudisium_event_id');
    }

    public function fieldValues(): HasMany
    {
        return $this->hasMany(PengajuanFieldValue::class, 'pengajuan_id');
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_akademik_by');
    }

    public function dataBeritaAcara(): HasOne
    {
        return $this->hasOne(DataBeritaAcaraMahasiswa::class, 'pengajuan_id');
    }

    public function beritaAcara(): BelongsToMany
    {
        return $this->belongsToMany(BeritaAcara::class, 'berita_acara_pengajuan', 'pengajuan_id', 'berita_acara_id')
            ->withPivot(['status_konfirmasi', 'catatan_revisi', 'catatan_revisi_at', 'dikonfirmasi_at'])
            ->withTimestamps();
    }

    /**
     * BA terbaru yang memuat pengajuan ini, kalau ada.
     */
    public function beritaAcaraTerakhir(): ?BeritaAcara
    {
        return $this->beritaAcara()->latest('berita_acara.id')->first();
    }

    public function skorsing(): HasMany
    {
        return $this->hasMany(Skorsing::class, 'pengajuan_id');
    }

    public function skorsingTerakhir(): HasOne
    {
        return $this->hasOne(Skorsing::class, 'pengajuan_id')->latestOfMany();
    }

    /**
     * Pengajuan yang tidak berakhir terbit boleh diganti pendaftaran baru dari awal di periode
     * lain: skorsing yang masanya sudah selesai (MHS-12), dikembalikan tapi tidak diperbaiki
     * sampai periodenya tutup, atau sudah ditandai benar tapi tidak masuk BA karena BA prodinya
     * sudah diajukan ke Kaprodi.
     */
    public function bolehDaftarUlangDi(YudisiumEvent $event): bool
    {
        if ($this->yudisium_event_id === $event->id) {
            return false;
        }

        return match ($this->status) {
            self::STATUS_SKORSING => (bool) $this->skorsingTerakhir?->sudahBerakhir(),
            self::STATUS_DIKEMBALIKAN => ! $this->yudisiumEvent?->isSedangBerlangsung(),
            self::STATUS_TERVERIFIKASI, self::STATUS_FINAL_CHECKED => $this->beritaAcara()->doesntExist(),
            default => false,
        };
    }

    /**
     * Pengajuan lama yang sudah diganti pendaftaran baru hanya disimpan sebagai riwayat.
     */
    public function sudahDigantiPendaftaranBaru(): bool
    {
        return static::query()
            ->where('user_id', $this->user_id)
            ->where('id', '>', $this->id)
            ->exists();
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class, 'pengajuan_id');
    }

    public function riwayatPerubahan(): HasMany
    {
        return $this->hasMany(RiwayatPerubahan::class, 'pengajuan_id');
    }
}
