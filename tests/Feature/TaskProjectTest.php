<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\UserRoleSeeder;

beforeEach(function () {
    $this->seed(UserRoleSeeder::class);
});

/**
 * @return array<string, mixed>
 */
function projectTaskPayload(array $overrides = []): array
{
    return array_merge([
        'task_name' => 'Draft the launch plan',
        'task_description' => 'Outline the steps.',
        'due_date' => now()->addDay()->toDateString(),
        'priority' => 'Normal',
        'status' => 'Pending',
    ], $overrides);
}

function projectWithMembers(User ...$members): Project
{
    $project = Project::factory()->create();
    $project->members()->attach(collect($members)->pluck('id'));

    return $project;
}

test('a member can create a task in their project and assign it to another member', function () {
    $member = User::factory()->create();
    $teammate = User::factory()->create();
    $project = projectWithMembers($member, $teammate);

    $this->actingAs($member)->post('/tasks', projectTaskPayload(['project_id' => $project->id, 'assign_to' => $teammate->id]))
        ->assertSessionHas('success', true);

    $task = Task::sole();
    expect($task->project_id)->toBe($project->id)
        ->and($task->assign_to)->toBe($teammate->id)
        ->and($task->user_id)->toBe($member->id);
});

test('a non-member cannot create a task in a project', function () {
    $outsider = User::factory()->create();
    $project = projectWithMembers(User::factory()->create());

    $this->actingAs($outsider)->post('/tasks', projectTaskPayload(['project_id' => $project->id, 'assign_to' => $outsider->id]))
        ->assertSessionHas('success', false);

    expect(Task::count())->toBe(0);
});

test('the assignee must be a member of the project', function () {
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $project = projectWithMembers($member);

    $this->actingAs($member)->post('/tasks', projectTaskPayload(['project_id' => $project->id, 'assign_to' => $outsider->id]))
        ->assertSessionHas('success', false);

    expect(Task::count())->toBe(0);
});

test('an archived project rejects new tasks', function () {
    $member = User::factory()->create();
    $project = Project::factory()->archived()->create();
    $project->members()->attach($member->id);

    $this->actingAs($member)->post('/tasks', projectTaskPayload(['project_id' => $project->id, 'assign_to' => $member->id]))
        ->assertSessionHas('success', false);

    expect(Task::count())->toBe(0);
});

test('a task without a project keeps the self-assignment rule', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user)->post('/tasks', projectTaskPayload(['assign_to' => $other->id]));

    $task = Task::sole();
    expect($task->assign_to)->toBe($user->id)
        ->and($task->project_id)->toBeNull();
});

test('a member can edit another member\'s task in the project', function () {
    $member = User::factory()->create();
    $teammate = User::factory()->create();
    $project = projectWithMembers($member, $teammate);
    $task = Task::factory()->create(['project_id' => $project->id, 'assign_to' => $teammate->id, 'user_id' => $teammate->id]);

    $this->actingAs($member)->put("/tasks/{$task->id}", projectTaskPayload(['task_name' => 'Renamed', 'project_id' => $project->id, 'assign_to' => $teammate->id]))
        ->assertSessionHas('success', true);

    expect($task->fresh()->task_name)->toBe('Renamed');
});

test('removing the project from a teammate\'s task keeps the teammate as assignee', function () {
    $member = User::factory()->create();
    $teammate = User::factory()->create();
    $project = projectWithMembers($member, $teammate);
    $task = Task::factory()->create(['project_id' => $project->id, 'assign_to' => $teammate->id, 'user_id' => $teammate->id]);

    $this->actingAs($member)->put("/tasks/{$task->id}", projectTaskPayload(['task_name' => $task->task_name, 'project_id' => null]))
        ->assertSessionHas('success', true);

    expect($task->fresh())->project_id->toBeNull()->assign_to->toBe($teammate->id);
});

test('a task whose assignee left the project can be edited while the assignee is unchanged', function () {
    $member = User::factory()->create();
    $former = User::factory()->create();
    $project = projectWithMembers($member);
    $task = Task::factory()->create(['project_id' => $project->id, 'assign_to' => $former->id]);

    $this->actingAs($member)->put("/tasks/{$task->id}", projectTaskPayload(['task_name' => 'Still editable', 'project_id' => $project->id, 'assign_to' => $former->id]))
        ->assertSessionHas('success', true);

    expect($task->fresh()->task_name)->toBe('Still editable');
});

test('moving a task into an archived project is rejected but editing a task already in one works', function () {
    $member = User::factory()->create();
    $archived = Project::factory()->archived()->create();
    $archived->members()->attach($member->id);
    $active = projectWithMembers($member);
    $taskInArchived = Task::factory()->create(['project_id' => $archived->id, 'assign_to' => $member->id]);
    $taskInActive = Task::factory()->create(['project_id' => $active->id, 'assign_to' => $member->id]);

    $this->actingAs($member)->put("/tasks/{$taskInActive->id}", projectTaskPayload(['project_id' => $archived->id, 'assign_to' => $member->id]))
        ->assertSessionHas('success', false);
    expect($taskInActive->fresh()->project_id)->toBe($active->id);

    $this->actingAs($member)->put("/tasks/{$taskInArchived->id}", projectTaskPayload(['task_name' => 'Edited in archive', 'project_id' => $archived->id, 'assign_to' => $member->id]))
        ->assertSessionHas('success', true);
    expect($taskInArchived->fresh()->task_name)->toBe('Edited in archive');
});

test('a user who cannot see a task gets a 404 on update and delete', function () {
    $outsider = User::factory()->create();
    $project = projectWithMembers(User::factory()->create());
    $task = Task::factory()->create(['project_id' => $project->id]);

    $this->actingAs($outsider)->put("/tasks/{$task->id}", projectTaskPayload(['assign_to' => $outsider->id]))->assertNotFound();
    $this->actingAs($outsider)->delete("/tasks/{$task->id}")->assertNotFound();

    expect(Task::count())->toBe(1);
});

test('only the creator, the project owner and admins can delete a task', function () {
    $owner = User::factory()->create();
    $creator = User::factory()->create();
    $member = User::factory()->create();
    $admin = User::factory()->create(['user_role_id' => 1]);
    $project = Project::factory()->create(['owner_id' => $owner->id]);
    $project->members()->attach([$creator->id, $member->id]);
    $makeTask = fn () => Task::factory()->create(['project_id' => $project->id, 'user_id' => $creator->id, 'assign_to' => $member->id]);

    $task = $makeTask();
    $this->actingAs($member)->delete("/tasks/{$task->id}")->assertForbidden();
    expect(Task::count())->toBe(1);

    foreach ([$creator, $owner, $admin] as $deleter) {
        $this->actingAs($deleter)->delete("/tasks/{$task->id}")->assertSessionHas('success', true);
        expect(Task::count())->toBe(0);
        $task = $makeTask();
    }
});

test('the project filter narrows the list and none shows tasks without a project', function () {
    $member = User::factory()->create();
    $project = projectWithMembers($member);
    Task::factory()->create(['project_id' => $project->id, 'task_name' => 'In project', 'assign_to' => $member->id]);
    Task::factory()->create(['task_name' => 'No project', 'assign_to' => $member->id]);

    $this->actingAs($member)->get("/tasks?project={$project->id}")
        ->assertInertia(fn ($page) => $page
            ->where('tasks.data.0.task_name', 'In project')
            ->has('tasks.data', 1)
            ->where('filters.project.name', $project->name));

    $this->actingAs($member)->get('/tasks?project=none')
        ->assertInertia(fn ($page) => $page
            ->where('tasks.data.0.task_name', 'No project')
            ->has('tasks.data', 1)
            ->where('filters.project.name', 'No project'));
});

test('project options list active accessible projects with their members', function () {
    $member = User::factory()->create();
    $project = projectWithMembers($member);
    Project::factory()->archived()->create()->members()->attach($member->id);
    Project::factory()->create();

    $this->actingAs($member)->get('/tasks')
        ->assertInertia(fn ($page) => $page
            ->has('projectOptions', 1)
            ->where('projectOptions.0.id', $project->id)
            ->where('projectOptions.0.members.0.id', $member->id));
});

test('a member can mark a teammate\'s project task as completed but an outsider cannot', function () {
    $member = User::factory()->create();
    $teammate = User::factory()->create();
    $outsider = User::factory()->create();
    $project = projectWithMembers($member, $teammate);
    $task = Task::factory()->create(['project_id' => $project->id, 'assign_to' => $teammate->id, 'status' => 'Pending']);

    $this->actingAs($outsider)->patch("/tasks/{$task->id}/complete")->assertNotFound();
    expect($task->fresh()->status)->toBe('Pending');

    $this->actingAs($member)->patch("/tasks/{$task->id}/complete");
    expect($task->fresh()->status)->toBe('Completed');
});
