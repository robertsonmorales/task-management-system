<?php

use App\Models\Milestone;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\ClickUpTaskSeeder;
use Database\Seeders\MilestoneSeeder;
use Database\Seeders\UserRoleSeeder;
use Database\Seeders\UserSeeder;

beforeEach(function () {
    $this->seed([UserRoleSeeder::class, UserSeeder::class, ClickUpTaskSeeder::class, MilestoneSeeder::class]);
});

test('the ClickUp project gets its four milestones with the tracker progress', function () {
    $project = Project::where('name', 'Nurtured Thoughts website')->sole();

    $this->actingAs(User::findOrFail($project->owner_id))->get("/projects/{$project->id}")->assertInertia(fn ($page) => $page
        ->where('progress.milestones.2.percent', 62)
        ->where('progress.milestones.2.state', 'not_ready')
        ->where('progress.milestones.2.tags.0.name', 'new page')
        ->where('progress.milestones.2.tags.0.remaining', 4)
        ->where('progress.milestones.2.tags.1.name', 'revamp')
        ->where('progress.milestones.2.tags.1.remaining', 1)
        ->where('progress.milestones.3.state', 'locked')
        ->where('progress.overall_percent', 68));
});

test('seeding twice leaves four milestones', function () {
    $this->seed(MilestoneSeeder::class);

    expect(Milestone::count())->toBe(4);
});
