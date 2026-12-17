<?php

use App\Models\Milestone;
use App\Models\MilestoneTarget;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\UserRoleSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(UserRoleSeeder::class);
});

function projectWithMilestone(array $targets, array $members = []): Project
{
    $project = Project::factory()->create();
    $project->members()->attach(collect($members)->pluck('id'));
    $milestone = Milestone::factory()->create(['project_id' => $project->id, 'position' => 0]);

    foreach ($targets as $tagName => $target) {
        MilestoneTarget::factory()->create(['milestone_id' => $milestone->id, 'tag_id' => Tag::named($tagName)->id, 'target' => $target]);
    }

    return $project;
}

function tasksIn(Project $project, int $count, array $tags, string $status = 'Completed'): void
{
    Task::factory()->count($count)->create(['project_id' => $project->id, 'status' => $status])
        ->each(fn (Task $task) => $task->syncTags($tags));
}

test('a member sees the page with progress', function () {
    $member = User::factory()->create();
    $project = projectWithMilestone(['new page' => 9], [$member]);
    tasksIn($project, 9, ['new page']);

    $this->actingAs($member)->get("/projects/{$project->id}")->assertOk()->assertInertia(fn ($page) => $page
        ->component('projects/Show')
        ->where('project.id', $project->id)
        ->where('progress.milestones.0.state', 'ready')
        ->where('progress.milestones.0.tags.0.name', 'new page')
        ->where('progress.milestones.0.tags.0.done', 9)
        ->where('progress.overall_percent', 100)
        ->where('project.completed_count', 9));
});

test('only completed tasks of this project count', function () {
    $member = User::factory()->create();
    $project = projectWithMilestone(['new page' => 9], [$member]);
    tasksIn($project, 2, ['new page']);
    tasksIn($project, 3, ['new page'], 'Pending');
    tasksIn(Project::factory()->create(), 4, ['new page']);

    $this->actingAs($member)->get("/projects/{$project->id}")->assertInertia(fn ($page) => $page
        ->where('progress.milestones.0.tags.0.done', 2)
        ->where('project.tasks_count', 5)
        ->where('project.completed_count', 2));
});

test('a project with no milestones shows an empty progress', function () {
    $member = User::factory()->create();
    $project = Project::factory()->create();
    $project->members()->attach($member->id);

    $this->actingAs($member)->get("/projects/{$project->id}")->assertInertia(fn ($page) => $page
        ->where('progress.milestones', [])
        ->where('progress.tags', [])
        ->where('progress.overall_percent', 0));
});

test('an admin can open any project, an outsider gets 404 and a guest goes to login', function () {
    $project = Project::factory()->create();

    $this->actingAs(User::factory()->admin()->create())->get("/projects/{$project->id}")->assertOk();
    $this->actingAs(User::factory()->create())->get("/projects/{$project->id}")->assertNotFound();

    auth()->logout();
    $this->get("/projects/{$project->id}")->assertRedirect('/login');
});

test('managers get tag choices and milestone drafts, plain members do not', function () {
    $member = User::factory()->create();
    $project = projectWithMilestone(['new page' => 9], [$member]);

    $this->actingAs($member)->get("/projects/{$project->id}")->assertInertia(fn ($page) => $page
        ->where('project.can_manage', false)
        ->missing('tagChoices')
        ->missing('milestoneDrafts'));

    $this->actingAs($project->owner)->get("/projects/{$project->id}")->assertInertia(fn ($page) => $page
        ->where('project.can_manage', true)
        ->where('tagChoices.0.name', 'new page')
        ->where('milestoneDrafts.0.targets.0.target', 9));
});

test('an archived project can still be opened', function () {
    $project = Project::factory()->archived()->create();

    $this->actingAs($project->owner)->get("/projects/{$project->id}")->assertOk();
});

test('the number of queries does not grow with the milestones', function () {
    $project = Project::factory()->create();

    foreach (range(0, 3) as $position) {
        $milestone = Milestone::factory()->create(['project_id' => $project->id, 'position' => $position]);
        MilestoneTarget::factory()->create(['milestone_id' => $milestone->id, 'tag_id' => Tag::named('new page')->id, 'target' => ($position + 1) * 5]);
    }

    DB::enableQueryLog();
    $this->actingAs($project->owner)->get("/projects/{$project->id}")->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThan(25);
});
