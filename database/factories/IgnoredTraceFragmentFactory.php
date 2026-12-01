<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\IgnoredTraceFragment>
 */
class IgnoredTraceFragmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'fragment' => 'com.'.$this->faker->unique()->domainWord().'.client',
            'reason' => $this->faker->optional()->sentence(),
            'created_by' => $this->faker->userName(),
        ];
    }
}
