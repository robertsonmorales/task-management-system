<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;

class ProjectSeeder extends Seeder
{
    /**
     * Seed one sample project owned by the admin. Matched on name, so re-running does not duplicate it.
     */
    public function run(): void
    {
        $admin = User::where('email', 'robertsonmorales23@gmail.com')->firstOrFail();

        $project = Project::firstOrCreate(
            ['name' => 'Nurtured Thoughts website'],
            ['description' => 'ClickUp page contract', 'owner_id' => $admin->id],
        );

        $teammates = User::whereKeyNot($admin->id)->limit(2)->pluck('id');

        $project->members()->syncWithoutDetaching($teammates->push($admin->id)->all());
    }
}
