<?php

use App\Models\Task;
use App\Models\User;
use Database\Seeders\ClickUpTaskSeeder;
use Database\Seeders\UserRoleSeeder;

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
