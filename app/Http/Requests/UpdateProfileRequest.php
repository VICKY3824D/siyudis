<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProfileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Halaman profil approver di frontend mengirim `name`, form mahasiswa mengirim `nama`.
     * NIP pejabat sering ditulis dengan spasi (19821222 201610 1 101).
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('nama') && $this->has('name')) {
            $this->merge(['nama' => $this->input('name')]);
        }

        if ($this->user()?->isPejabat() && is_string($this->input('nomor_induk'))) {
            $this->merge(['nomor_induk' => preg_replace('/\s+/', '', $this->input('nomor_induk'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $userId = $this->user()?->id;

        $avatarRules = $this->hasFile('avatar')
            ? ['nullable', 'image', 'mimes:'.implode(',', config('siyudis.upload.avatar.mimes')), 'max:'.config('siyudis.upload.avatar.max_kb')]
            : ['nullable', 'prohibited'];

        // Email berasal dari SSO dan read-only (GLB-03, N-04): tidak divalidasi sehingga diabaikan.
        return [
            'nama' => ['sometimes', 'required', 'string', 'max:255'],
            'nomor_induk' => [
                'sometimes',
                'required',
                'string',
                $this->user()?->isPejabat() ? 'digits:18' : 'max:50',
                Rule::unique('users', 'nomor_induk')->ignore($userId),
            ],
            'program_studi_id' => ['sometimes', 'nullable', 'integer', Rule::exists('program_studi', 'id')],
            'avatar' => $avatarRules,
            'password' => ['sometimes', 'nullable', 'string', 'min:8', 'confirmed'],
        ];
    }

    /**
     * Prodi mahasiswa terkunci setelah punya pengajuan (GLB-03).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $user = $this->user();

                if (! $this->has('program_studi_id') || ! $user?->isMahasiswa()) {
                    return;
                }

                $prodiBerubah = (int) $this->input('program_studi_id') !== (int) $user->program_studi_id;

                if ($prodiBerubah && $user->pengajuanYudisium()->exists()) {
                    $validator->errors()->add('program_studi_id', 'Program studi tidak dapat diubah setelah mengajukan yudisium.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        if (! $this->user()?->isPejabat()) {
            return [];
        }

        return [
            'nomor_induk.required' => 'NIP wajib diisi.',
            'nomor_induk.digits' => 'NIP harus terdiri dari 18 angka.',
            'nomor_induk.unique' => 'NIP sudah dipakai akun lain.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nama' => 'nama lengkap',
            'nomor_induk' => 'nomor induk mahasiswa / pegawai',
            'program_studi_id' => 'program studi',
            'avatar' => 'foto profil',
        ];
    }
}
