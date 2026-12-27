<?php

namespace App\Http\Requests\Admin;

use App\Models\Role;
use App\Models\User;
use App\Rules\KombinasiRoleValid;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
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
     * Isi `role_ids` (role ganda staf + super admin) atau `role_id` tunggal.
     * `nomor_induk` berisi NIP, wajib untuk pejabat karena dicetak di berita acara.
     */
    public function rules(): array
    {
        $bukanMahasiswa = Rule::exists('roles', 'id')->where(fn ($query) => $query->where('name', '!=', 'mahasiswa'));

        return [
            'nama' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'role_id' => ['required_without:role_ids', 'integer', $bukanMahasiswa],
            'role_ids' => ['required_without:role_id', 'array', 'min:1', 'max:2', new KombinasiRoleValid],
            'role_ids.*' => ['integer', 'distinct', $bukanMahasiswa],
            'program_studi_id' => ['nullable', 'exists:program_studi,id'],
            'nomor_induk' => [Rule::requiredIf($this->untukPejabat()), 'nullable', 'string', 'digits:18', 'unique:users,nomor_induk'],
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
        ];
    }

    private function untukPejabat(): bool
    {
        return Role::query()
            ->whereKey($this->input('role_ids') ?? $this->input('role_id'))
            ->whereIn('name', User::ROLE_JABATAN)
            ->exists();
    }
}
