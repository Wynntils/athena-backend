<?php

namespace Database\Factories;

use App\Enums\CrashReportActionType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\CrashReportAction>
 */
class CrashReportActionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $sourceId = $this->faker->unique()->numberBetween(1, 100000);
        $newId = $this->faker->unique()->numberBetween(100001, 200000);

        return [
            'type' => CrashReportActionType::SPLIT,
            'username' => $this->faker->userName(),
            'combination_ids' => [$sourceId, $newId],
            'payload' => [
                'source_id' => $sourceId,
                'new_id' => $newId,
                'crash_report_ids' => [$this->faker->numberBetween(1, 100000)],
                'manually_grouped' => [],
            ],
        ];
    }
}
