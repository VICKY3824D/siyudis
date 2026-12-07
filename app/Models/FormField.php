<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FormField extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'form_fields';

    public const SECTION_IDENTITAS = 'identitas';

    public const SECTION_DOKUMEN = 'dokumen';

    /**
     * Tipe unggah dokumen hanya boleh di section Dokumen Persyaratan (K-38).
     *
     * @var list<string>
     */
    public const TIPE_UNGGAH = ['pdf', 'image'];

    /**
     * Atribut field inti yang tidak boleh diubah lewat form builder (K-25).
     *
     * @var list<string>
     */
    public const ATRIBUT_TERKUNCI = [
        'field_name', 'data_type', 'section', 'is_required', 'program_studi_id', 'angkatan', 'khusus_alih_program',
    ];

    protected $fillable = [
        'form_id',
        'program_studi_id',
        'angkatan',
        'khusus_alih_program',
        'field_name',
        'field_desc',
        'data_type',
        'is_system',
        'section',
        'options',
        'sumber_opsi',
        'is_required',
        'is_visible',
        'order_position',
    ];

    protected function casts(): array
    {
        return [
            'angkatan' => 'array',
            'khusus_alih_program' => 'boolean',
            'is_system' => 'boolean',
            'is_required' => 'boolean',
            'is_visible' => 'boolean',
            'order_position' => 'integer',
        ];
    }

    /**
     * Section mengikuti tipe field: unggah dokumen di Dokumen Persyaratan, selain itu Identitas (K-38).
     */
    protected static function booted(): void
    {
        static::saving(function (FormField $field): void {
            $field->section = self::sectionUntukTipe($field->data_type);
        });
    }

    /**
     * Opsi pilihan tunggal. Kalau sumber_opsi diisi, opsi diambil dari master data
     * aktif (GLB-05) sehingga form pengajuan dan validasinya selalu mengikuti master.
     */
    protected function options(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => match ($this->sumber_opsi) {
                'program_studi' => ProgramStudi::query()->orderBy('nama_prodi')->pluck('nama_prodi')->all(),
                'dosen_pembimbing' => DosenPembimbing::query()->where('is_active', true)->orderBy('nama')->pluck('nama')->all(),
                default => $value === null ? null : json_decode($value, true),
            },
            set: fn (?array $value) => $value === null ? null : json_encode($value),
        );
    }

    /**
     * Field inti nomor WhatsApp mahasiswa (usulan T-19).
     */
    public const FIELD_NOMOR_WA = 'No. WA';

    public function isNomorWa(): bool
    {
        return $this->is_system && $this->field_name === self::FIELD_NOMOR_WA;
    }

    /**
     * Nomor WA diinput tanpa 0 di depan (diawali 8) lalu disimpan sebagai +62 (MHS-04, usulan T-19).
     * Nilai yang sudah berformat +628... diterima apa adanya. Null kalau format tidak valid.
     */
    public static function normalisasiNomorWa(?string $nomor): ?string
    {
        $nomor = preg_replace('/[\s-]/', '', (string) $nomor);
        $nomor = str_starts_with($nomor, '+62') ? substr($nomor, 3) : $nomor;

        return preg_match('/^8\d{8,12}$/', $nomor) ? '+62'.$nomor : null;
    }

    public static function sectionUntukTipe(?string $dataType): string
    {
        return in_array($dataType, self::TIPE_UNGGAH, true) ? self::SECTION_DOKUMEN : self::SECTION_IDENTITAS;
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class, 'form_id');
    }

    public function values(): HasMany
    {
        return $this->hasMany(PengajuanFieldValue::class, 'form_field_id');
    }

    public function programStudi(): BelongsTo
    {
        return $this->belongsTo(ProgramStudi::class, 'program_studi_id');
    }

    /**
     * Scope: field yang berlaku buat mahasiswa prodi tertentu — yaitu field
     * general (program_studi_id null) ATAU field khusus prodi itu.
     */
    public function scopeApplicableTo($query, ?int $programStudiId)
    {
        return $query->where(function ($q) use ($programStudiId) {
            $q->whereNull('program_studi_id')
                ->orWhere('program_studi_id', $programStudiId);
        });
    }

    /**
     * Scope: field yang berlaku untuk mahasiswa dengan prodi, angkatan (tahun masuk,
     * misalnya 2024 dari NIM 24/...), dan status alih program tertentu (MHS-03, SA-08).
     */
    public function scopeBerlakuUntuk($query, ?int $programStudiId, ?int $angkatan, bool $alihProgram)
    {
        return $query->applicableTo($programStudiId)
            ->where(function ($q) use ($angkatan) {
                $q->whereNull('angkatan');

                if ($angkatan !== null) {
                    $q->orWhereJsonContains('angkatan', $angkatan);
                }
            })
            ->when(! $alihProgram, fn ($q) => $q->where('khusus_alih_program', false));
    }
}
