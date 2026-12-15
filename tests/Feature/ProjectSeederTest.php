<?php

use App\Models\Project;
use App\Models\User;
use Database\Seeders\ProjectSeeder;
use Database\Seeders\UserRoleSeeder;

test('the seeder creates one project owned by the admin and does not duplicate it', function () {
    $this->seed(UserRoleSeeder::class);
    $admin = User::factory()->admin()->create(['email' => 'robertsonmorales23@gmail.com']);
    User::factory()->count(3)->create();

    $this->seed(ProjectSeeder::class);
    $this->seed(ProjectSeeder::class);

    $project = Project::sole();

    expect($project->owner_id)->toBe($admin->id)
        ->and($project->members)->toHaveCount(3)
        ->and($project->members->contains($admin))->toBeTrue();
});
