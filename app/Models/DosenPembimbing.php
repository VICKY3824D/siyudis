<?php

namespace App\Models;

use Database\Factories\DosenPembimbingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DosenPembimbing extends Model
{
    /** @use HasFactory<DosenPembimbingFactory> */
    use HasFactory;

    protected $table = 'dosen_pembimbing';

    protected $fillable = [
        'nama',
        'nip',
        'program_studi_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function programStudi(): BelongsTo
    {
        return $this->belongsTo(ProgramStudi::class, 'program_studi_id');
    }
}
