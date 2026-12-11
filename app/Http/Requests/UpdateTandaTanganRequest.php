<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTandaTanganRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.config('siyudis.upload.tanda_tangan.max_kb'), 'mimes:'.implode(',', config('siyudis.upload.tanda_tangan.mimes'))],
        ];
    }
}
