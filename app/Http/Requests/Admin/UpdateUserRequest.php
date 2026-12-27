<?php

namespace App\Http\Requests\Admin;

use App\Models\Role;
use App\Models\User;
use App\Rules\KombinasiRoleValid;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * NIP sering ditulis dengan spasi (19821222 201610 1 101).
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nomor_induk'))) {
            $this->merge(['nomor_induk' => preg_replace('/\s+/', '', $this->input('nomor_induk')) ?: null]);
        }
    }

    /**
     * `role_ids` untuk role ganda; `role_id` tunggal tetap diterima.
     * Role mahasiswa hanya boleh dikirim ulang untuk user yang memang sudah mahasiswa.
     * `nomor_induk` berisi NIP: wajib untuk pejabat yang belum punya NIP, dan ditolak untuk
     * mahasiswa supaya NIM tidak tertimpa.
     */
    public function rules(): array
    {
        $roleValid = $this->route('user')?->isMahasiswa()
            ? Rule::exists('roles', 'id')
            : Rule::exists('roles', 'id')->where(fn ($query) => $query->where('name', '!=', 'mahasiswa'));

        $roleTujuan = $this->namaRoleTujuan();
        $wajibNip = array_intersect($roleTujuan, User::ROLE_JABATAN) !== [] && ! $this->route('user')?->punyaNip();

        return [
            'nama' => ['sometimes', 'string', 'max:255'],
            'role_id' => ['sometimes', 'integer', $roleValid],
            'role_ids' => ['sometimes', 'array', 'min:1', 'max:2', new KombinasiRoleValid],
            'role_ids.*' => ['integer', 'distinct', $roleValid],
            'program_studi_id' => ['nullable', 'exists:program_studi,id'],
            'nomor_induk' => in_array('mahasiswa', $roleTujuan, true)
                ? ['prohibited']
                : [
                    Rule::requiredIf($wajibNip),
                    'nullable',
                    'string',
                    'digits:18',
                    Rule::unique('users', 'nomor_induk')->ignore($this->route('user')),
                ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nomor_induk.required' => 'NIP wajib diisi untuk Kaprodi, Manit, dan Kadep.',
            'nomor_induk.digits' => 'NIP harus terdiri dari 18 angka.',
            'nomor_induk.unique' => 'NIP sudah dipakai akun lain.',
            'nomor_induk.prohibited' => 'NIM mahasiswa tidak dapat diubah dari manajemen pengguna.',
        ];
    }

    /**
     * Role setelah perubahan: dari payload, atau role user saat ini kalau tidak dikirim.
     *
     * @return list<string>
     */
    private function namaRoleTujuan(): array
    {
        $roleIds = $this->input('role_ids') ?? $this->input('role_id');

        return $roleIds === null
            ? ($this->route('user')?->namaRole() ?? [])
            : Role::query()->whereKey($roleIds)->pluck('name')->all();
    }
}
