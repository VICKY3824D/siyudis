<?php

namespace Database\Factories;

use App\Models\DosenPembimbing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DosenPembimbing>
 */
class DosenPembimbingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => fake()->name().', S.T., M.T.',
            'nip' => fake()->unique()->numerify('19##############'),
            'program_studi_id' => null,
            'is_active' => true,
        ];
    }

    public function nonaktif(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
