<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FormField extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'form_fields';

    protected $fillable = [
        'form_id',
        'program_studi_id',
        'field_name',
        'field_desc',
        'data_type',
        'options',
        'is_required',
        'is_visible',
        'order_position',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_required' => 'boolean',
            'is_visible' => 'boolean',
            'order_position' => 'integer',
        ];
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
}
