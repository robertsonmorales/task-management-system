<?php

use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\ClickUpTaskSeeder;
use Database\Seeders\UserRoleSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(UserRoleSeeder::class);
    $this->admin = User::factory()->admin()->create(['email' => 'robertsonmorales23@gmail.com']);
});

test('the seeder imports every ClickUp task with its status, priority and assignee', function () {
    $this->seed(ClickUpTaskSeeder::class);

    expect(Task::count())->toBe(42)
        ->and(Task::where('status', 'Completed')->count())->toBe(34)
        ->and(Task::where('status', 'In Progress')->count())->toBe(3)
        ->and(Task::where('status', 'Pending')->count())->toBe(5)
        ->and(Task::whereNull('assign_to')->pluck('task_name')->all())->toBe([
            'NT blog - inattentive ADHD article',
            'NT Blog - rejection sensitive dysphoria article',
        ]);

    $task = Task::where('task_name', 'ADHD Landing Page v1')->sole();
    expect($task->priority)->toBe('High')
        ->and($task->due_date)->toBeNull()
        ->and($task->user_id)->toBe($this->admin->id)
        ->and($task->assign_to)->toBe($this->admin->id)
        ->and($task->updated_at->toDateString())->toBe('2026-06-10');
});

test('running the seeder twice does not duplicate tasks', function () {
    $this->seed(ClickUpTaskSeeder::class);
    $this->seed(ClickUpTaskSeeder::class);

    expect(Task::count())->toBe(42);
});

test('tasks without a due date are listed with a null due date', function () {
    $this->seed(ClickUpTaskSeeder::class);

    $tasks = $this->actingAs($this->admin)->get('/tasks?search=Dr Kay Walls')->viewData('page')['props']['tasks']['data'];

    expect($tasks)->toHaveCount(1)
        ->and($tasks[0]['due_date'])->toBeNull();
});

test('the seeder puts the tasks in the Nurtured Thoughts project with real tags', function () {
    $this->seed(ClickUpTaskSeeder::class);

    $project = Project::where('name', 'Nurtured Thoughts website')->sole();
    $tagged = fn (string $tag) => Task::whereHas('tags', fn ($tags) => $tags->where('name', $tag));

    expect($project->tasks()->count())->toBe(42)
        ->and($tagged('new page')->count())->toBe(27)
        ->and($tagged('new page')->where('status', 'Completed')->count())->toBe(23)
        ->and($tagged('revamp')->count())->toBe(15)
        ->and($tagged('revamp')->where('status', 'Completed')->count())->toBe(11)
        ->and(Task::where('task_name', 'ADHD Landing Page v1')->sole()->tags()->pluck('name')->sort()->values()->all())->toBe(['ads', 'new page'])
        ->and(Task::where('task_name', 'ADHD Landing Page v1')->sole()->task_description)->toBe('Tags: ads, new page');
});

test('running the seeder twice leaves the tags and links unchanged', function () {
    $this->seed(ClickUpTaskSeeder::class);
    $tags = Tag::count();
    $links = DB::table('tag_task')->count();

    $this->seed(ClickUpTaskSeeder::class);

    expect(Tag::count())->toBe($tags)->and(DB::table('tag_task')->count())->toBe($links);
});
