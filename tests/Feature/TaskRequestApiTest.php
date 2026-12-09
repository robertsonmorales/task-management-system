<?php

use App\Models\Task;
use App\Models\User;
use Database\Seeders\UserRoleSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(UserRoleSeeder::class);
});

/**
 * @return array<string, string>
 */
function taskRequestPayload(array $overrides = []): array
{
    return array_merge([
        'form__name' => 'Fix the printer',
        'form__message' => 'It jams on every page.',
        'form__due_date' => now()->addDay()->toDateString(),
        'form__priority' => 'High',
    ], $overrides);
}

test('guests cannot request a task', function () {
    $this->postJson('/api/tasks/request', taskRequestPayload())->assertUnauthorized();

    expect(Task::count())->toBe(0);
});

test('an authenticated token user creates a pending task owned by and assigned to them', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/tasks/request', taskRequestPayload())
        ->assertCreated()
        ->assertJson(['success' => true]);

    $task = Task::sole();
    expect($task->task_name)->toBe('Fix the printer')
        ->and($task->priority)->toBe('High')
        ->and($task->status)->toBe('Pending')
        ->and($task->user_id)->toBe($user->id)
        ->and($task->assign_to)->toBe($user->id);
});

test('invalid task requests are rejected with validation errors', function (array $overrides, string $invalidField) {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/tasks/request', taskRequestPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($invalidField);

    expect(Task::count())->toBe(0);
})->with([
    'missing name' => [['form__name' => ''], 'task_name'],
    'invalid priority' => [['form__priority' => 'Someday'], 'priority'],
    'bad due date' => [['form__due_date' => 'not-a-date'], 'due_date'],
]);
