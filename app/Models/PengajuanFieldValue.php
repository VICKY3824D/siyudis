<?php

namespace App\Models;

use App\Services\DokumenPengajuan;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PengajuanFieldValue extends Model
{
    use HasFactory;

    protected $table = 'pengajuan_field_values';

    protected $appends = ['dokumen_url'];

    protected $fillable = [
        'pengajuan_id',
        'form_field_id',
        'value',
    ];

    //    public function pengajuanYudisium(): BelongsTo
    //    {
    //        return $this->belongsTo(PengajuanYudisium::class, 'pengajuan_id');
    //    }

    /**
     * URL berotorisasi untuk membuka dokumen di disk private (B2), null untuk nilai non-dokumen.
     */
    protected function dokumenUrl(): Attribute
    {
        return Attribute::get(fn () => DokumenPengajuan::isPathPrivate($this->value)
            ? url("/api/pengajuan-dokumen/{$this->id}")
            : null);
    }

    public function pengajuanYudisium(): BelongsTo
    {
        return $this->belongsTo(PengajuanYudisium::class, 'pengajuan_id');
    }

    /**
     * Field asal jawaban, termasuk field yang sudah dihapus (soft delete) supaya
     * jawaban periode lalu tetap punya label (K-39).
     */
    public function formField(): BelongsTo
    {
        return $this->belongsTo(FormField::class, 'form_field_id')->withTrashed();
    }
}
