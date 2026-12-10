<?php

namespace App\Http\Requests\StafAkademik;

use Illuminate\Foundation\Http\FormRequest;

class KembalikanPengajuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'catatan' => ['required', 'string', 'max:2000'],
        ];
    }
}
