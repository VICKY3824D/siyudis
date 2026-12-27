<?php

namespace App\Http\Requests;

use App\Models\GuideDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGuideDocumentRequest extends FormRequest
{
    /**
     * Izin unggah dicek per kategori: dokumen mahasiswa oleh staf/super admin,
     * panduan penggunaan hanya oleh super admin (STF-18, SA-10).
     */
    public function authorize(): bool
    {
        $kategori = (string) $this->input('kategori');

        return ! array_key_exists($kategori, GuideDocument::KATEGORI)
            || GuideDocument::bolehDikelola($kategori, $this->user()?->namaRole() ?? []);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'kategori' => ['required', 'string', Rule::in(array_keys(GuideDocument::KATEGORI))],
            'judul' => ['nullable', 'string', 'max:255'],
            'file' => ['required', 'file', 'mimes:'.implode(',', config('siyudis.upload.panduan.mimes')), 'max:'.config('siyudis.upload.panduan.max_kb')],
        ];
    }
}
