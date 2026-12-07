<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Form extends Model
{
    use HasFactory;

    protected $table = 'forms';

    protected $fillable = [
        'nama_form',
        'deskripsi',
        'is_snapshot',
        'sumber_form_id',
    ];

    protected function casts(): array
    {
        return [
            'is_snapshot' => 'boolean',
        ];
    }

    public function fields(): HasMany
    {
        return $this->hasMany(FormField::class, 'form_id')->orderBy('order_position');
    }

    /**
     * Salinan form ini yang dibuat saat periode dibuat (usulan T-21).
     */
    public function snapshots(): HasMany
    {
        return $this->hasMany(Form::class, 'sumber_form_id');
    }

    /**
     * Salin form beserta field aktifnya menjadi snapshot untuk satu periode (usulan T-21).
     */
    public function buatSnapshot(): Form
    {
        $snapshot = Form::create([
            'nama_form' => $this->nama_form,
            'deskripsi' => $this->deskripsi,
            'is_snapshot' => true,
            'sumber_form_id' => $this->id,
        ]);

        foreach ($this->fields()->get() as $field) {
            $salinan = $field->replicate(['form_id']);
            $salinan->form_id = $snapshot->id;
            $salinan->save();
        }

        return $snapshot;
    }

    public function yudisiumEvents(): HasMany
    {
        return $this->hasMany(YudisiumEvent::class, 'form_id');
    }
}
