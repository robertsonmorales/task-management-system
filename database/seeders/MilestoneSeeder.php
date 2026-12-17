<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\Tag;
use App\Support\MilestoneProgress;
use Illuminate\Database\Seeder;

class MilestoneSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $project = Project::where('name', 'Nurtured Thoughts website')->first();

        if (! $project || $project->milestones()->exists()) {
            return;
        }

        $contracts = ['new page' => 35, 'revamp' => 15];
        $parts = 4;

        foreach (range(1, $parts) as $step) {
            $milestone = $project->milestones()->create(['name' => "Milestone {$step}", 'position' => $step - 1]);

            foreach ($contracts as $tagName => $contract) {
                $milestone->targets()->create([
                    'tag_id' => Tag::named($tagName)->id,
                    'target' => MilestoneProgress::splitEvenly($contract, $parts)[$step - 1],
                ]);
            }
        }
    }
}
