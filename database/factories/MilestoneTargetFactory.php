<?php

namespace Database\Factories;

use App\Models\Milestone;
use App\Models\MilestoneTarget;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MilestoneTarget>
 */
class MilestoneTargetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'milestone_id' => Milestone::factory(),
            'tag_id' => Tag::factory(),
            'target' => fake()->numberBetween(1, 40),
        ];
    }
}
