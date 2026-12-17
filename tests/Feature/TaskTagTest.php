<?php

use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\UserRoleSeeder;

beforeEach(function () {
    $this->seed(UserRoleSeeder::class);
});

/**
 * @return array<string, mixed>
 */
function tagTaskPayload(array $overrides = []): array
{
    return array_merge([
        'task_name' => 'Draft the launch plan',
        'task_description' => 'Outline the steps.',
        'due_date' => now()->addDay()->toDateString(),
        'priority' => 'Normal',
        'status' => 'Pending',
    ], $overrides);
}

test('creating a task stores its tags and reuses existing ones', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/tasks', tagTaskPayload(['tags' => ['Revamp', 'ads']]))
        ->assertSessionHas('success', true);
    $this->actingAs($user)->post('/tasks', tagTaskPayload(['task_name' => 'Second', 'tags' => ['revamp']]))
        ->assertSessionHas('success', true);

    expect(Tag::count())->toBe(2)
        ->and(Task::where('task_name', 'Draft the launch plan')->sole()->tags()->count())->toBe(2);
});

test('tags are trimmed and a repeated tag collapses', function () {
    $this->actingAs(User::factory()->create())->post('/tasks', tagTaskPayload(['tags' => [' ads ', 'ADS', 'ads']]));

    expect(Tag::pluck('name')->all())->toBe(['ads'])
        ->and(Task::sole()->tags()->count())->toBe(1);
});

test('blank tags are dropped', function () {
    $this->actingAs(User::factory()->create())->post('/tasks', tagTaskPayload(['tags' => ['', '   ', 'ads']]));

    expect(Tag::pluck('name')->all())->toBe(['ads']);
});

test('more than 10 tags or a tag over 50 characters is rejected and nothing is saved', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/tasks', tagTaskPayload(['tags' => array_map(fn ($i) => "tag{$i}", range(1, 11))]))
        ->assertSessionHas('success', false);
    $this->actingAs($user)->post('/tasks', tagTaskPayload(['tags' => [str_repeat('a', 51)]]))
        ->assertSessionHas('success', false);

    expect(Task::count())->toBe(0)->and(Tag::count())->toBe(0);
});

test('updating with tags replaces them and updating without tags keeps them', function () {
    $user = User::factory()->create();
    $task = Task::factory()->create(['user_id' => $user->id, 'assign_to' => $user->id]);
    $task->syncTags(['old']);
    $payload = tagTaskPayload(['task_name' => $task->task_name, 'assign_to' => $user->id]);

    $this->actingAs($user)->put("/tasks/{$task->id}", $payload)->assertSessionHas('success', true);
    expect($task->tags()->pluck('name')->all())->toBe(['old']);

    $this->actingAs($user)->put("/tasks/{$task->id}", $payload + ['tags' => ['x']])->assertSessionHas('success', true);
    expect($task->tags()->pluck('name')->all())->toBe(['x']);
});

test('the task list carries sorted tags and every tag is shared as an option', function () {
    $user = User::factory()->create();
    $task = Task::factory()->create(['user_id' => $user->id, 'assign_to' => $user->id]);
    $task->syncTags(['zeta', 'alpha']);
    Tag::named('mid');

    $this->actingAs($user)->get('/tasks')->assertInertia(fn ($page) => $page
        ->where('tasks.data.0.tags', ['alpha', 'zeta'])
        ->where('tagOptions', ['alpha', 'mid', 'zeta']));
});

function taggedTask(User $assignee, string $name, array $tags): Task
{
    $task = Task::factory()->create(['task_name' => $name, 'user_id' => $assignee->id, 'assign_to' => $assignee->id]);
    $task->syncTags($tags);

    return $task;
}

test('filtering by tag narrows the list whatever the case', function () {
    $user = User::factory()->create();
    taggedTask($user, 'With tag', ['revamp']);
    taggedTask($user, 'Without tag', ['ads']);

    $this->actingAs($user)->get('/tasks?tag=REVAMP')->assertInertia(fn ($page) => $page
        ->has('tasks.data', 1)
        ->where('tasks.data.0.task_name', 'With tag')
        ->where('filters.tag', 'revamp'));
});

test('an unknown tag is ignored', function () {
    $user = User::factory()->create();
    taggedTask($user, 'One', ['revamp']);
    taggedTask($user, 'Two', []);

    $this->actingAs($user)->get('/tasks?tag=nope')->assertInertia(fn ($page) => $page
        ->has('tasks.data', 2)
        ->where('filters.tag', null));
});

test('the tag filter never shows tasks the user cannot see', function () {
    $user = User::factory()->create();
    taggedTask(User::factory()->create(), 'Hidden', ['revamp']);
    taggedTask($user, 'Mine', ['revamp']);

    $this->actingAs($user)->get('/tasks?tag=revamp')->assertInertia(fn ($page) => $page
        ->has('tasks.data', 1)
        ->where('tasks.data.0.task_name', 'Mine'));
});

test('a tag name with a percent sign matches literally', function () {
    $user = User::factory()->create();
    taggedTask($user, 'Exact', ['100%']);
    taggedTask($user, 'Near', ['100x']);

    $this->actingAs($user)->get('/tasks?tag='.urlencode('100%'))->assertInertia(fn ($page) => $page
        ->has('tasks.data', 1)
        ->where('tasks.data.0.task_name', 'Exact'));
});

test('tag names are not shared with guests', function () {
    Tag::named('secret-client');

    $this->get('/login')->assertOk()->assertDontSee('secret-client', false);
});

test('updating with an empty tag list clears all tags', function () {
    $user = User::factory()->create();
    $task = taggedTask($user, 'Tagged', ['a', 'b']);

    $this->actingAs($user)->put("/tasks/{$task->id}", tagTaskPayload(['task_name' => 'Tagged', 'assign_to' => $user->id, 'tags' => []]))
        ->assertSessionHas('success', true);

    expect($task->tags()->count())->toBe(0);
});
