<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\SkorsingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Skorsing mahasiswa, dari draft BA (STF-19) atau popout super admin. Durasi bisa diubah dan
 * skorsing bisa dicabut selama masih berjalan (alur FE).
 */
class Skorsing extends Model
{
    /** @use HasFactory<SkorsingFactory> */
    use HasFactory;

    /** @var list<string> */
    public const SATUAN = ['hari', 'minggu', 'bulan', 'tahun'];

    protected $table = 'skorsing';

    protected $fillable = [
        'pengajuan_id',
        'berita_acara_id',
        'durasi',
        'satuan',
        'tanggal_mulai',
        'tanggal_berakhir',
        'alasan',
        'dibuat_by',
    ];

    protected function casts(): array
    {
        return [
            'durasi' => 'integer',
            'tanggal_mulai' => 'date',
            'tanggal_berakhir' => 'date',
        ];
    }

    /**
     * Tanggal berakhir = tanggal mulai + durasi. Satuan bulan dan tahun tidak meluap ke bulan
     * berikutnya, misalnya 31 Januari + 1 bulan = 28 Februari.
     */
    public static function hitungTanggalBerakhir(CarbonInterface $mulai, int $durasi, string $satuan): CarbonImmutable
    {
        $mulai = CarbonImmutable::instance($mulai)->startOfDay();

        return match ($satuan) {
            'hari' => $mulai->addDays($durasi),
            'minggu' => $mulai->addWeeks($durasi),
            'bulan' => $mulai->addMonthsNoOverflow($durasi),
            'tahun' => $mulai->addYearsNoOverflow($durasi),
        };
    }

    /**
     * Tanggal berakhir untuk pesan ke mahasiswa, misalnya "3 Maret 2027".
     */
    public function tanggalBerakhirTeks(): string
    {
        return $this->tanggal_berakhir->locale('id')->translatedFormat('j F Y');
    }

    /**
     * @param  Builder<Skorsing>  $query
     */
    public function scopeBerjalan(Builder $query): void
    {
        $query->whereDate('tanggal_berakhir', '>', today());
    }

    public function sudahBerakhir(): bool
    {
        return $this->tanggal_berakhir->lte(today());
    }

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(PengajuanYudisium::class, 'pengajuan_id');
    }

    public function beritaAcara(): BelongsTo
    {
        return $this->belongsTo(BeritaAcara::class, 'berita_acara_id');
    }

    public function dibuatOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_by');
    }
}
