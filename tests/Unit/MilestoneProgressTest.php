<?php

use App\Support\MilestoneProgress;

/**
 * The tracker's milestones: tag 1 is "new page", tag 2 is "revamp".
 *
 * @return array<int, array{name: string, targets: array<int, int>}>
 */
function trackerMilestones(): array
{
    return [
        ['name' => 'M1', 'targets' => [1 => 9, 2 => 4]],
        ['name' => 'M2', 'targets' => [1 => 18, 2 => 8]],
        ['name' => 'M3', 'targets' => [1 => 27, 2 => 12]],
        ['name' => 'M4', 'targets' => [1 => 35, 2 => 15]],
    ];
}

test("the tracker's own numbers", function () {
    $progress = MilestoneProgress::for(trackerMilestones(), [1 => 22, 2 => 10]);

    expect(array_column($progress['milestones'], 'state'))->toBe(['ready', 'ready', 'not_ready', 'locked'])
        ->and($progress['milestones'][2]['percent'])->toBe(46)
        ->and($progress['milestones'][2]['tags'][1]['percent'])->toBe(44)
        ->and($progress['milestones'][2]['tags'][2]['percent'])->toBe(50)
        ->and($progress['milestones'][2]['tags'][1]['remaining'])->toBe(5)
        ->and($progress['milestones'][2]['tags'][2]['remaining'])->toBe(2)
        ->and($progress['milestones'][3]['percent'])->toBe(0)
        ->and($progress['milestones'][3]['tags'][1]['percent'])->toBe(0)
        ->and($progress['overall_percent'])->toBe(64)
        ->and($progress['tags'][1])->toBe(['done' => 22, 'target' => 35, 'percent' => 63]);
});

test("the user's real counts", function () {
    $progress = MilestoneProgress::for(trackerMilestones(), [1 => 23, 2 => 11]);

    expect($progress['milestones'][2]['percent'])->toBe(62)
        ->and($progress['milestones'][2]['tags'][1]['remaining'])->toBe(4)
        ->and($progress['milestones'][2]['tags'][2]['remaining'])->toBe(1)
        ->and($progress['overall_percent'])->toBe(68);
});

test('empty inputs give zeros, never NaN', function () {
    expect(MilestoneProgress::for([], []))->toBe(['overall_percent' => 0, 'tags' => [], 'milestones' => []]);

    $progress = MilestoneProgress::for(trackerMilestones(), []);

    expect($progress['milestones'][0]['percent'])->toBeInt()->toBe(0)
        ->and($progress['milestones'][0]['state'])->toBe('not_ready')
        ->and($progress['overall_percent'])->toBe(0);
});

test('a milestone that adds no width for a tag inherits its target', function () {
    $progress = MilestoneProgress::for([
        ['name' => 'M1', 'targets' => [1 => 5, 2 => 3]],
        ['name' => 'M2', 'targets' => [2 => 6]],
    ], [1 => 5, 2 => 6]);

    expect($progress['milestones'][1]['tags'][1])->toMatchArray(['target' => 5, 'percent' => 100, 'remaining' => 0])
        ->and($progress['milestones'][1]['state'])->toBe('ready');
});

test('done above the target is capped', function () {
    $progress = MilestoneProgress::for([['name' => 'M1', 'targets' => [1 => 35]]], [1 => 99]);

    expect($progress['tags'][1]['percent'])->toBe(100)
        ->and($progress['overall_percent'])->toBe(100)
        ->and($progress['milestones'][0]['percent'])->toBe(100);
});

test('a milestone stays locked while an earlier one is not ready, even if its own counts are met', function () {
    $progress = MilestoneProgress::for([
        ['name' => 'M1', 'targets' => [1 => 5]],
        ['name' => 'M2', 'targets' => [1 => 8]],
        ['name' => 'M3', 'targets' => [1 => 9]],
    ], [1 => 9]);

    expect(array_column($progress['milestones'], 'state'))->toBe(['ready', 'ready', 'ready']);

    $progress = MilestoneProgress::for([
        ['name' => 'M1', 'targets' => [1 => 5, 2 => 1]],
        ['name' => 'M2', 'targets' => [1 => 8, 2 => 1]],
        ['name' => 'M3', 'targets' => [1 => 9, 2 => 1]],
    ], [1 => 9]);

    expect(array_column($progress['milestones'], 'state'))->toBe(['not_ready', 'locked', 'locked']);
});

test('splitEvenly gives cumulative targets', function () {
    expect(MilestoneProgress::splitEvenly(35, 4))->toBe([9, 18, 27, 35])
        ->and(MilestoneProgress::splitEvenly(15, 4))->toBe([4, 8, 12, 15])
        ->and(MilestoneProgress::splitEvenly(10, 3))->toBe([4, 7, 10])
        ->and(MilestoneProgress::splitEvenly(5, 0))->toBe([]);
});
