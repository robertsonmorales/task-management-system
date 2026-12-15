<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'description' => fake()->sentence(),
            'owner_id' => User::factory(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Project $project): void {
            if ($project->owner_id) {
                $project->members()->syncWithoutDetaching([$project->owner_id]);
            }
        });
    }

    public function archived(): static
    {
        return $this->state(['archived_at' => now()]);
    }
}
