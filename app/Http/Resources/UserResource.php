<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama' => $this->nama,
            'email' => $this->email,
            'nomor_induk' => $this->nomor_induk,
            'role' => [
                'id' => $this->role_id,
                'name' => $this->whenLoaded('role', fn () => $this->role->name),
            ],
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->map(fn ($role) => [
                'id' => $role->id,
                'name' => $role->name,
            ])->values()),
            'program_studi_id' => $this->program_studi_id,
            'program_studi' => $this->whenLoaded('programStudi', fn () => $this->programStudi ? [
                'id' => $this->programStudi->id,
                'nama_prodi' => $this->programStudi->nama_prodi,
            ] : null),
            'is_active' => (bool) ($this->is_active ?? true),
            'created_at' => $this->created_at,
        ];
    }
}
