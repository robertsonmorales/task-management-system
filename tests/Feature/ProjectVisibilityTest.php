<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\UserRoleSeeder;

beforeEach(function () {
    $this->seed(UserRoleSeeder::class);
});

test('admin sees every task', function () {
    $admin = User::factory()->create(['user_role_id' => 1]);
    Task::factory()->count(3)->create();

    expect(Task::visibleTo($admin)->count())->toBe(3);
});

test('member sees project tasks and own assigned tasks only', function () {
    $member = User::factory()->create();
    $teammate = User::factory()->create();
    $project = Project::factory()->create();
    $project->members()->attach([$member->id, $teammate->id]);

    $teammateProjectTask = Task::factory()->create(['project_id' => $project->id, 'assign_to' => $teammate->id]);
    $ownTask = Task::factory()->create(['assign_to' => $member->id]);
    Task::factory()->create(['assign_to' => $teammate->id]);
    Task::factory()->create(['project_id' => Project::factory()->create()->id]);

    expect(Task::visibleTo($member)->pluck('id')->sort()->values()->all())
        ->toBe(collect([$teammateProjectTask->id, $ownTask->id])->sort()->values()->all());
});

test('projects are visible to admins and members only', function () {
    $admin = User::factory()->create(['user_role_id' => 1]);
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $project = Project::factory()->create();
    $project->members()->attach($member->id);

    expect(Project::visibleTo($admin)->count())->toBe(1)
        ->and(Project::visibleTo($member)->count())->toBe(1)
        ->and(Project::visibleTo($outsider)->count())->toBe(0);
});

test('the project factory makes the owner a member', function () {
    $project = Project::factory()->create();

    expect($project->members()->whereKey($project->owner_id)->exists())->toBeTrue()
        ->and($project->isManageableBy($project->owner))->toBeTrue();
});

test('toListItem includes the project name', function () {
    $project = Project::factory()->create(['name' => 'Website Relaunch']);
    $task = Task::factory()->create(['project_id' => $project->id]);

    expect($task->load(['assignee', 'creator', 'project'])->toListItem()['project'])
        ->toBe(['id' => $project->id, 'name' => 'Website Relaunch']);
});
