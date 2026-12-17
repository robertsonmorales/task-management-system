<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ClickUpTaskSeeder extends Seeder
{
    /**
     * Tasks exported from ClickUp. Rows are [name, tags, status, priority, due date, completed date, assigned].
     * Tasks are matched on name, so re-running the seeder does not create duplicates.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: ?string, 5: ?string, 6?: bool}>
     */
    private const TASKS = [
        ['ADHD Assessment & Treatment Landing Page', 'ads, new page', 'Completed', 'Urgent', null, '2026-06-06'],
        ['ADHD Landing Page v2', 'ads, new page', 'Completed', 'High', null, '2026-06-10'],
        ['ADHD Landing Page v1', 'ads, new page', 'Completed', 'High', null, '2026-06-10'],
        ['ADHD Contact Us Page', 'new page', 'Completed', 'Urgent', null, '2026-06-09'],
        ['ADHD Assessment and Diagnosis', 'revamp', 'Completed', 'Urgent', null, '2026-05-29'],
        ['Psychiatry Clinic - Main', 'new page', 'Completed', 'High', null, '2026-06-10'],
        ['Psychiatry Landing Page', 'ads, new page', 'Completed', 'Urgent', null, '2026-06-02'],
        ['ADHD Fees Page', 'new page', 'Completed', 'High', null, null],
        ['Fees', 'revamp', 'Completed', 'Normal', null, '2026-06-17'],
        ['ADHD Clinic - Perth/WA', 'dynamic page, new page', 'Completed', 'Normal', null, '2026-06-17'],
        ['ADHD Clinic - Sydney', 'dynamic page, new page', 'Completed', 'Normal', null, '2026-06-17'],
        ['ADHD Clinic - Melbourne', 'dynamic page, new page', 'Completed', 'Normal', null, '2026-06-17'],
        ['ADHD Clinic - Brisbane', 'dynamic page, new page', 'Completed', 'Normal', null, '2026-06-17'],
        ['ADHD Clinic - Main', 'dynamic page, new page', 'Completed', 'Normal', null, '2026-06-17'],
        ['ADHD Clinic Locations', 'dynamic page, new page', 'Completed', 'Normal', null, null],
        ['Dr Stephanie Ferguson', 'new page', 'Completed', 'Normal', null, null],
        ['Dr Kay Walls', 'new page', 'Completed', 'Normal', null, null],
        ['Practitioners', 'dynamic page, revamp', 'Completed', 'Urgent', null, null],
        ['Practitioners Profile Page', 'dynamic page, revamp', 'Completed', 'Normal', null, null],
        ['Psychiatry Clinic Locations', 'dynamic page, new page', 'Completed', 'Normal', null, null],
        ['Home Page', 'request, revamp', 'Completed', 'Urgent', null, null],
        ['Assessments', 'new page', 'Completed', 'Normal', '2026-08-07', null],
        ['Who We Help', 'new page', 'Completed', 'Normal', '2026-08-07', null],
        ['Therapies', 'new page', 'Completed', 'Normal', '2026-08-07', null],
        ['Conditions', 'new page', 'Completed', 'Normal', '2026-08-07', null],
        ['ADHD LP v3 / ADHD Split Test page', 'ads, new page', 'Completed', 'Urgent', '2026-09-04', null],
        ['Adult Counselling', 'request, revamp', 'Completed', 'Normal', null, null],
        ['WorkCover Psychology', 'request, revamp', 'Completed', 'Normal', null, null],
        ['Psychiatry Clinic & Care (Website Changes)', 'request, revamp', 'Completed', 'Normal', null, null],
        ['Fees (New)', 'request, revamp', 'Completed', 'Normal', null, null],
        ['Blogs', 'new page, request', 'Completed', 'Normal', null, null],
        ['Practitioners + Footer', 'request, revamp', 'Completed', 'Normal', null, null],
        ['Fees Page (Add ADHD & Neurodivergent Coaching)', 'request, revamp', 'Completed', 'Normal', null, null],
        ['Exam Reports Page', 'new page', 'Completed', 'Normal', null, null],
        ['About Us', 'request, revamp', 'In Progress', 'Normal', null, null],
        ['ADHD VSL', 'ads, new page', 'In Progress', 'Normal', null, null],
        ['ADHD (Ads 3) VSL', 'ads, new page', 'In Progress', 'Normal', null, null],
        ['ADHD in Women', 'request, revamp', 'Pending', 'Normal', null, null],
        ['Psychiatry LP', 'request, revamp', 'Pending', 'Normal', null, null],
        ['ADHD Coaching', 'request, revamp', 'Pending', 'Normal', null, null],
        ['NT blog - inattentive ADHD article', 'new page, request', 'Pending', 'Normal', null, null, false],
        ['NT Blog - rejection sensitive dysphoria article', 'new page, request', 'Pending', 'Normal', null, null, false],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call(ProjectSeeder::class);

        $projectId = Project::where('name', 'Nurtured Thoughts website')->value('id');
        $assigneeId = User::where('email', 'robertsonmorales23@gmail.com')->firstOrFail()->id;

        foreach (self::TASKS as $row) {
            [$name, $tags, $status, $priority, $dueDate, $completedAt, $isAssigned] = array_pad($row, 7, true);

            // Completed tasks carry their ClickUp completion date as the timestamp; the rest are stamped now.
            $timestamp = $completedAt ? Carbon::parse($completedAt) : now();

            DB::table('tasks')->updateOrInsert(['task_name' => $name], [
                'task_description' => "Tags: {$tags}",
                'due_date' => $dueDate,
                'priority' => $priority,
                'status' => $status,
                'project_id' => $projectId,
                'user_id' => $assigneeId,
                'assign_to' => $isAssigned ? $assigneeId : null,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            Task::where('task_name', $name)->sole()->syncTags(array_map('trim', explode(',', $tags)));
        }
    }
}
