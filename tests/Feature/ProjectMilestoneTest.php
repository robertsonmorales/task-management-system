<?php

use App\Models\Milestone;
use App\Models\MilestoneTarget;
use App\Models\Project;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\UserRoleSeeder;

beforeEach(function () {
    $this->seed(UserRoleSeeder::class);
    $this->project = Project::factory()->create();
    $this->owner = $this->project->owner;
    $this->page = Tag::named('new page');
    $this->revamp = Tag::named('revamp');
});

/**
 * @param  array<int, array{0: int, 1: int}>  $targets  Pairs of [tag id, target].
 * @return array{name: string, targets: array<int, array{tag_id: int, target: int}>}
 */
function milestoneInput(string $name, array $targets): array
{
    return ['name' => $name, 'targets' => array_map(fn (array $pair) => ['tag_id' => $pair[0], 'target' => $pair[1]], $targets)];
}

function saveMilestones($test, User $user, Project $project, array $milestones)
{
    return $test->actingAs($user)->put("/projects/{$project->id}/milestones", ['milestones' => $milestones]);
}

test('the owner saves milestones', function () {
    saveMilestones($this, $this->owner, $this->project, [
        milestoneInput('First', [[$this->page->id, 9], [$this->revamp->id, 4]]),
        milestoneInput('Second', [[$this->page->id, 18]]),
    ])->assertSessionHas('success', true)->assertSessionHas('message', 'Milestones saved.');

    $milestones = $this->project->milestones()->with('targets')->get();
    expect($milestones->pluck('name')->all())->toBe(['First', 'Second'])
        ->and($milestones->pluck('position')->all())->toBe([0, 1])
        ->and($milestones[0]->targets->pluck('target', 'tag_id')->all())->toBe([$this->page->id => 9, $this->revamp->id => 4]);
});

test('an admin saves milestones', function () {
    saveMilestones($this, User::factory()->admin()->create(), $this->project, [milestoneInput('First', [[$this->page->id, 3]])])
        ->assertSessionHas('success', true);

    expect($this->project->milestones()->count())->toBe(1);
});

test('a plain member gets 403 and nothing changes, a guest goes to login', function () {
    $member = User::factory()->create();
    $this->project->members()->attach($member->id);

    saveMilestones($this, $member, $this->project, [milestoneInput('First', [[$this->page->id, 3]])])->assertForbidden();
    expect(Milestone::count())->toBe(0);

    auth()->logout();
    $this->put("/projects/{$this->project->id}/milestones", ['milestones' => []])->assertRedirect('/login');
});

test('saving again replaces the old list exactly', function () {
    saveMilestones($this, $this->owner, $this->project, [
        milestoneInput('A', [[$this->page->id, 1]]),
        milestoneInput('B', [[$this->page->id, 2]]),
    ]);
    saveMilestones($this, $this->owner, $this->project, [milestoneInput('C', [[$this->revamp->id, 5]])]);

    expect(Milestone::pluck('name')->all())->toBe(['C'])
        ->and(MilestoneTarget::count())->toBe(1);

    saveMilestones($this, $this->owner, $this->project, [])->assertSessionHas('success', true);

    expect(Milestone::count())->toBe(0)->and(MilestoneTarget::count())->toBe(0);
});

test('the order submitted is the order kept', function () {
    saveMilestones($this, $this->owner, $this->project, [
        milestoneInput('B', [[$this->page->id, 1]]),
        milestoneInput('A', [[$this->page->id, 2]]),
    ]);

    expect($this->project->milestones->pluck('name')->all())->toBe(['B', 'A']);
});

test('a milestone that skips a tag keeps the earlier target', function () {
    saveMilestones($this, $this->owner, $this->project, [
        milestoneInput('One', [[$this->page->id, 5], [$this->revamp->id, 2]]),
        milestoneInput('Two', [[$this->page->id, 8]]),
    ])->assertSessionHas('success', true);

    expect(Milestone::count())->toBe(2);
});

dataset('invalid milestone lists', [
    'a target that goes down' => [fn ($t) => [milestoneInput('A', [[$t->page->id, 9]]), milestoneInput('B', [[$t->page->id, 8]])], 'cannot go down'],
    'a milestone with no targets' => [fn ($t) => [milestoneInput('A', [])], 'targets'],
    'the same tag twice' => [fn ($t) => [milestoneInput('A', [[$t->page->id, 1], [$t->page->id, 2]])], 'duplicate'],
    'an unknown tag' => [fn ($t) => [milestoneInput('A', [[9999, 1]])], 'invalid'],
    'a target of zero' => [fn ($t) => [milestoneInput('A', [[$t->page->id, 0]])], 'at least 1'],
    'a target over 1,000,000' => [fn ($t) => [milestoneInput('A', [[$t->page->id, 1000001]])], 'greater than 1000000'],
    'a blank name' => [fn ($t) => [milestoneInput('', [[$t->page->id, 1]])], 'name'],
    'more than 50 milestones' => [fn ($t) => array_map(fn ($n) => milestoneInput("M{$n}", [[$t->page->id, $n]]), range(1, 51)), 'more than 50'],
]);

test('invalid lists are rejected and the stored list is unchanged', function (Closure $build, string $message) {
    saveMilestones($this, $this->owner, $this->project, [milestoneInput('Keep', [[$this->page->id, 1]])]);

    saveMilestones($this, $this->owner, $this->project, $build($this))
        ->assertSessionHas('success', false)
        ->assertSessionHas('message', fn (string $flash) => str_contains($flash, $message));

    expect(Milestone::pluck('name')->all())->toBe(['Keep'])->and(MilestoneTarget::count())->toBe(1);
})->with('invalid milestone lists');

test('a target of exactly 1,000,000 is accepted', function () {
    saveMilestones($this, $this->owner, $this->project, [milestoneInput('A', [[$this->page->id, 1000000]])])
        ->assertSessionHas('success', true);

    expect(MilestoneTarget::sole()->target)->toBe(1000000);
});
