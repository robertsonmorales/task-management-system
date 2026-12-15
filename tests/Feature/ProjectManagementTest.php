<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\UserRoleSeeder;

beforeEach(function () {
    $this->seed(UserRoleSeeder::class);
});

test('any user can create a project and becomes owner and member', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/projects', ['name' => 'Website Relaunch', 'description' => 'New site.'])
        ->assertSessionHas('success', true);

    $project = Project::sole();
    expect($project->owner_id)->toBe($user->id)
        ->and($project->members()->pluck('users.id')->all())->toBe([$user->id]);
});

test('project names must be unique', function () {
    $user = User::factory()->create();
    Project::factory()->create(['name' => 'Website Relaunch']);

    $this->actingAs($user)->post('/projects', ['name' => 'Website Relaunch'])
        ->assertSessionHas('success', false);

    expect(Project::count())->toBe(1);
});

test('only the owner or an admin can manage a project', function () {
    $owner = User::factory()->create();
    $admin = User::factory()->create(['user_role_id' => 1]);
    $member = User::factory()->create();
    $newcomer = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $project->members()->attach($member->id);

    $this->actingAs($member)->put("/projects/{$project->id}", ['name' => 'Hijacked'])->assertForbidden();
    $this->actingAs($member)->patch("/projects/{$project->id}/archive")->assertForbidden();
    $this->actingAs($member)->patch("/projects/{$project->id}/unarchive")->assertForbidden();
    $this->actingAs($member)->delete("/projects/{$project->id}")->assertForbidden();
    $this->actingAs($member)->post("/projects/{$project->id}/members", ['user_id' => $newcomer->id])->assertForbidden();
    $this->actingAs($member)->delete("/projects/{$project->id}/members/{$member->id}")->assertForbidden();

    $this->actingAs($owner)->put("/projects/{$project->id}", ['name' => 'Renamed'])->assertSessionHas('success', true);
    expect($project->fresh()->name)->toBe('Renamed');

    $this->actingAs($admin)->patch("/projects/{$project->id}/archive");
    expect($project->fresh()->archived_at)->not->toBeNull();

    $this->actingAs($owner)->patch("/projects/{$project->id}/unarchive");
    expect($project->fresh()->archived_at)->toBeNull();
});

test('updating a project keeps its own name valid', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id, 'name' => 'Same']);

    $this->actingAs($owner)->put("/projects/{$project->id}", ['name' => 'Same', 'description' => 'Changed'])
        ->assertSessionHas('success', true);

    expect($project->fresh()->description)->toBe('Changed');
});

test('delete is blocked while the project has tasks, including completed ones', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    Task::factory()->create(['project_id' => $project->id, 'status' => 'Completed']);

    $this->actingAs($owner)->delete("/projects/{$project->id}")->assertSessionHas('success', false);

    expect(Project::count())->toBe(1);
});

test('delete succeeds when the project has no tasks', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);

    $this->actingAs($owner)->delete("/projects/{$project->id}")->assertSessionHas('success', true);

    expect(Project::count())->toBe(0);
});

test('the owner cannot be removed and adding a member twice keeps one row', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);

    $this->actingAs($owner)->delete("/projects/{$project->id}/members/{$owner->id}")->assertSessionHas('success', false);
    $this->actingAs($owner)->post("/projects/{$project->id}/members", ['user_id' => $member->id]);
    $this->actingAs($owner)->post("/projects/{$project->id}/members", ['user_id' => $member->id]);

    expect($project->members()->count())->toBe(2)
        ->and($project->members()->whereKey($owner->id)->exists())->toBeTrue();
});

test('removing a member keeps their assigned tasks assigned to them', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $project->members()->attach($member->id);
    $task = Task::factory()->create(['project_id' => $project->id, 'assign_to' => $member->id]);

    $this->actingAs($owner)->delete("/projects/{$project->id}/members/{$member->id}");

    expect($project->members()->whereKey($member->id)->exists())->toBeFalse()
        ->and($task->fresh()->assign_to)->toBe($member->id);
});

test('index lists member projects and hides archived ones by default while admins see all', function () {
    $admin = User::factory()->create(['user_role_id' => 1]);
    $member = User::factory()->create();
    $mine = Project::factory()->create(['name' => 'Mine']);
    $mine->members()->attach($member->id);
    Project::factory()->archived()->create(['name' => 'Old'])->members()->attach($member->id);
    Project::factory()->create(['name' => 'Not mine']);

    $expectNames = fn (User $user, string $url, array $names) => $this->actingAs($user)->get($url)
        ->assertInertia(fn ($page) => $page->where('projects', fn ($projects) => collect($projects)->pluck('name')->sort()->values()->all() === $names));

    $expectNames($member, '/projects', ['Mine']);
    $expectNames($member, '/projects?archived=1', ['Old']);
    $expectNames($admin, '/projects', ['Mine', 'Not mine']);
});

test('index works when the owner account was deleted', function () {
    $admin = User::factory()->create(['user_role_id' => 1]);
    $owner = User::factory()->create();
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $owner->delete();

    $this->actingAs($admin)->get('/projects')->assertOk();

    expect($project->fresh()->owner_id)->toBeNull();
    $this->actingAs($admin)->put("/projects/{$project->id}", ['name' => 'Taken over'])->assertSessionHas('success', true);
});

test('project owners can search users but users with no projects cannot', function () {
    $owner = User::factory()->create();
    $plain = User::factory()->create();
    Project::factory()->create(['owner_id' => $owner->id]);
    User::factory()->create(['name' => 'Morgan Findable']);

    $this->actingAs($owner)->getJson('/users/search?q=Morgan')->assertOk()->assertJsonCount(1);
    $this->actingAs($plain)->getJson('/users/search?q=Morgan')->assertForbidden();
});
