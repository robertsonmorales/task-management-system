<?php

use App\Models\Milestone;
use App\Models\MilestoneTarget;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use Database\Seeders\UserRoleSeeder;

beforeEach(function () {
    $this->seed(UserRoleSeeder::class);
});

test('a project lists its milestones in position order', function () {
    $project = Project::factory()->create();
    foreach ([2, 0, 1] as $position) {
        Milestone::factory()->create(['project_id' => $project->id, 'position' => $position]);
    }

    expect($project->milestones->pluck('position')->all())->toBe([0, 1, 2]);
});

test('deleting a project deletes its milestones and targets', function () {
    $project = Project::factory()->create();
    $milestone = Milestone::factory()->create(['project_id' => $project->id]);
    MilestoneTarget::factory()->create(['milestone_id' => $milestone->id]);

    $project->delete();

    expect(Milestone::count())->toBe(0)->and(MilestoneTarget::count())->toBe(0);
});

test('completedTagCounts counts only completed tasks of this project', function () {
    $project = Project::factory()->create();
    $tagA = Tag::named('a');
    $tagB = Tag::named('b');

    $completed = fn (Project $in, array $tags, string $status = 'Completed') => Task::factory()->create(['project_id' => $in->id, 'status' => $status])->syncTags($tags);
    $completed($project, ['a']);
    $completed($project, ['a', 'b']);
    $completed($project, ['a'], 'Pending');
    $completed(Project::factory()->create(), ['a']);

    expect($project->completedTagCounts())->toBe([$tagA->id => 2, $tagB->id => 1]);
});
