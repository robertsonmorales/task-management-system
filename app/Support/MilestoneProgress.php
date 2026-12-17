<?php

namespace App\Support;

final class MilestoneProgress
{
    /**
     * Work out each milestone's state and percentages from its cumulative targets and the completed count per tag.
     * Nothing is stored; call this on every page load.
     *
     * @param  array<int, array{name: string, targets: array<int, int>}>  $milestones  In order; targets keyed by tag id.
     * @param  array<int, int>  $done  Completed tasks per tag id.
     * @return array{overall_percent: int, tags: array<int, array{done: int, target: int, percent: int}>, milestones: array<int, array{name: string, state: string, percent: int, tags: array<int, array{done: int, target: int, percent: int, remaining: int}>}>}
     */
    public static function for(array $milestones, array $done): array
    {
        $previous = [];
        $previousReady = true;
        $cards = [];

        foreach ($milestones as $milestone) {
            $targets = $milestone['targets'] + $previous;
            $locked = ! $previousReady;
            $ready = ! $locked;
            $clipped = 0;
            $width = 0;
            $tags = [];

            foreach ($targets as $tagId => $target) {
                $count = $done[$tagId] ?? 0;
                $before = $previous[$tagId] ?? 0;
                $tagWidth = $target - $before;
                $tagClipped = max(0, min($count - $before, $tagWidth));

                $tags[$tagId] = [
                    'done' => $count,
                    'target' => $target,
                    'percent' => $locked ? 0 : self::percent($tagWidth > 0 ? $tagClipped : (int) ($count >= $target), $tagWidth > 0 ? $tagWidth : 1),
                    'remaining' => max(0, $target - $count),
                ];
                $clipped += $tagClipped;
                $width += $tagWidth;
                $ready = $ready && $count >= $target;
            }

            $cards[] = [
                'name' => $milestone['name'],
                'state' => $locked ? 'locked' : ($ready ? 'ready' : 'not_ready'),
                'percent' => $locked ? 0 : ($width > 0 ? self::percent($clipped, $width) : (int) $ready * 100),
                'tags' => $tags,
            ];
            $previous = $targets;
            $previousReady = $ready;
        }

        $tags = self::finalTags($previous, $done);

        return [
            'overall_percent' => self::percent(array_sum(array_map(fn (array $tag) => min($tag['done'], $tag['target']), $tags)), array_sum($previous)),
            'tags' => $tags,
            'milestones' => $cards,
        ];
    }

    /**
     * Cumulative targets that split a contract number evenly over a number of milestones.
     *
     * @return array<int, int>
     */
    public static function splitEvenly(int $contract, int $parts): array
    {
        if ($parts < 1) {
            return [];
        }

        return array_map(fn (int $step) => intdiv($contract * $step + $parts - 1, $parts), range(1, $parts));
    }

    /**
     * @param  array<int, int>  $targets
     * @param  array<int, int>  $done
     * @return array<int, array{done: int, target: int, percent: int}>
     */
    private static function finalTags(array $targets, array $done): array
    {
        $tags = [];

        foreach ($targets as $tagId => $target) {
            $count = $done[$tagId] ?? 0;
            $tags[$tagId] = ['done' => $count, 'target' => $target, 'percent' => self::percent(min($count, $target), $target)];
        }

        return $tags;
    }

    private static function percent(int $part, int $whole): int
    {
        return $whole > 0 ? (int) round($part / $whole * 100) : 0;
    }
}
