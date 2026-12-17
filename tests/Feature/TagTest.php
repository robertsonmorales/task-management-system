<?php

use App\Models\Tag;
use App\Models\Task;
use Database\Seeders\UserRoleSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(UserRoleSeeder::class);
});

test('named reuses an existing tag whatever the case', function () {
    $first = Tag::named('revamp');

    expect(Tag::named('Revamp')->id)->toBe($first->id)
        ->and(Tag::named(' revamp ')->id)->toBe($first->id)
        ->and(Tag::count())->toBe(1);
});

test('syncTags replaces the tags of a task', function () {
    $task = Task::factory()->create();
    $task->syncTags(['a', 'b']);
    $task->syncTags(['b', 'c']);

    expect($task->tags()->pluck('name')->sort()->values()->all())->toBe(['b', 'c']);
});

test('deleting a task removes its links but keeps the tag', function () {
    $task = Task::factory()->create();
    $task->syncTags(['a']);

    $task->delete();

    expect(DB::table('tag_task')->count())->toBe(0)
        ->and(Tag::count())->toBe(1);
});
