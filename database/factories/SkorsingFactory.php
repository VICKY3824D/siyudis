<?php

namespace Database\Factories;

use App\Models\Skorsing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Skorsing>
 */
class SkorsingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'durasi' => 1,
            'satuan' => 'bulan',
            'tanggal_mulai' => today()->subMonth(),
            'tanggal_berakhir' => today(),
            'alasan' => fake()->sentence(),
        ];
    }

    public function masihBerlaku(): static
    {
        return $this->state(fn () => [
            'tanggal_mulai' => today(),
            'tanggal_berakhir' => today()->addMonth(),
        ]);
    }
}
