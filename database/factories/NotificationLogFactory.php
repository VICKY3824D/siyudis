<?php

namespace Database\Factories;

use App\Models\NotificationLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationLog>
 */
class NotificationLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'jenis' => NotificationLog::JENIS_PENGAJUAN_DIKEMBALIKAN,
            'kanal' => NotificationLog::KANAL_EMAIL,
            'tujuan' => fake()->safeEmail(),
            'judul' => 'Pengajuan yudisium dikembalikan',
            'pesan' => fake()->sentence(),
            'status' => NotificationLog::STATUS_ANTRI,
        ];
    }

    public function gagal(): static
    {
        return $this->state(fn () => [
            'status' => NotificationLog::STATUS_GAGAL,
            'percobaan' => 3,
            'error' => 'Connection refused',
        ]);
    }
}
