<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\CombinedCrashReport>
 */
class CombinedCrashReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'combine_hash' => $this->faker->unique()->sha256(),
            'handled' => false,
            'handled_version' => null,
            'comments' => [],
        ];
    }

    public function handled(string $version = '1.0.0'): static
    {
        return $this->state(fn (): array => [
            'handled' => true,
            'handled_version' => $version,
        ]);
    }
}
