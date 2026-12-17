<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Tag;
use App\Models\User;
use App\Support\MilestoneProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Log;
use Session;

class ProjectController extends Controller
{
    /**
     * List the projects the user can see. Archived projects are hidden unless ?archived=1 is given.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $showArchived = $request->boolean('archived');

        $projects = Project::visibleTo($user)
            ->when($showArchived, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->active())
            ->with(['owner:id,name', 'members:id,name,email'])
            ->withCount('tasks')
            ->orderBy('name')
            ->get()
            ->map(fn (Project $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'description' => $project->description,
                'owner' => $project->owner?->only(['id', 'name']),
                'members' => $project->members->map->only(['id', 'name', 'email'])->values(),
                'tasks_count' => $project->tasks_count,
                'archived_at' => $project->archived_at?->toDateTimeString(),
                'can_manage' => $project->isManageableBy($user),
            ]);

        return inertia('projects/Index', [
            'projects' => $projects,
            'showArchived' => $showArchived,
        ]);
    }

    /**
     * The project page: milestone progress for everyone who can open it, plus the editor data for managers.
     */
    public function show(Request $request, Project $project)
    {
        abort_unless($project->isAccessibleBy($request->user()), 404);

        $milestones = $project->milestones()->with('targets')->get()->map(fn ($milestone): array => [
            'name' => $milestone->name,
            'targets' => $milestone->targets->sortBy('tag_id')->pluck('target', 'tag_id')->map(fn ($target) => (int) $target)->all(),
        ])->all();
        $progress = MilestoneProgress::for($milestones, $project->completedTagCounts());
        $canManage = $project->isManageableBy($request->user());

        return inertia('projects/Show', [
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
                'description' => $project->description,
                'owner' => $project->owner?->only(['id', 'name']),
                'archived_at' => $project->archived_at?->toDateTimeString(),
                'can_manage' => $canManage,
                'tasks_count' => $project->tasks()->count(),
                'completed_count' => $project->tasks()->where('status', 'Completed')->count(),
            ],
            'progress' => $this->progressForPage($progress),
            ...($canManage ? [
                'tagChoices' => Tag::orderBy('name')->get(['id', 'name']),
                'milestoneDrafts' => array_map(fn (array $milestone): array => [
                    'name' => $milestone['name'],
                    'targets' => array_map(fn (int $tagId, int $target): array => ['tag_id' => $tagId, 'target' => $target], array_keys($milestone['targets']), $milestone['targets']),
                ], $milestones),
            ] : []),
        ]);
    }

    /**
     * Turn the tag-id keyed progress into lists that carry each tag's id and name.
     *
     * @param  array<string, mixed>  $progress
     * @return array<string, mixed>
     */
    private function progressForPage(array $progress): array
    {
        $names = Tag::whereIn('id', array_keys($progress['tags']))->pluck('name', 'id');
        $label = fn (array $tags): array => array_values(array_map(
            fn (array $tag, int $tagId): array => ['id' => $tagId, 'name' => $names[$tagId], ...$tag],
            $tags,
            array_keys($tags),
        ));

        return [
            'overall_percent' => $progress['overall_percent'],
            'tags' => $label($progress['tags']),
            'milestones' => array_map(fn (array $milestone): array => [...$milestone, 'tags' => $label($milestone['tags'])], $progress['milestones']),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        try {
            $validated = $request->validate([
                'name' => 'bail|required|max:255|unique:projects',
                'description' => 'nullable|max:5000',
            ]);

            $project = Project::create([
                'name' => sanitizer($validated['name']),
                'description' => $validated['description'] ?? null,
                'owner_id' => $request->user()->id,
            ]);
            $project->members()->attach($request->user()->id);

            return $this->flashAndBack(true, 'Project created successfully.');
        } catch (\Throwable $th) {
            return $this->failAndBack($th);
        }
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeManage($request, $project);

        try {
            $validated = $request->validate([
                'name' => ['bail', 'required', 'max:255', Rule::unique('projects')->ignore($project->id)],
                'description' => 'nullable|max:5000',
            ]);

            $project->update([
                'name' => sanitizer($validated['name']),
                'description' => $validated['description'] ?? null,
            ]);

            return $this->flashAndBack(true, 'Project updated successfully.');
        } catch (\Throwable $th) {
            return $this->failAndBack($th);
        }
    }

    /**
     * Projects with tasks are archived instead of deleted so no task is ever lost.
     */
    public function destroy(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeManage($request, $project);

        if ($project->tasks()->exists()) {
            return $this->flashAndBack(false, 'This project still has tasks. Archive it instead.');
        }

        $project->delete();

        return $this->flashAndBack(true, 'Project deleted successfully.');
    }

    /**
     * Replace the project's whole milestone list, in the order submitted.
     */
    public function updateMilestones(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeManage($request, $project);

        try {
            $validated = $request->validate([
                'milestones' => 'present|array|max:50',
                'milestones.*.name' => 'required|string|max:255',
                'milestones.*.targets' => 'required|array|min:1',
                'milestones.*.targets.*.tag_id' => 'required|integer|exists:tags,id',
                'milestones.*.targets.*.target' => 'required|integer|min:1|max:1000000',
            ]);
            $milestones = array_values($validated['milestones']);

            $this->assertTargetsNeverGoDown($milestones);

            DB::transaction(function () use ($project, $milestones): void {
                $project->milestones()->delete();

                foreach ($milestones as $position => $milestone) {
                    $created = $project->milestones()->create(['name' => sanitizer($milestone['name']), 'position' => $position]);
                    $created->targets()->createMany($milestone['targets']);
                }
            });

            return $this->flashAndBack(true, 'Milestones saved.');
        } catch (\Throwable $th) {
            return $this->failAndBack($th);
        }
    }

    /**
     * A tag may appear once per milestone, and its target must not drop from one milestone to the next.
     *
     * @param  array<int, array{name: string, targets: array<int, array{tag_id: int, target: int}>}>  $milestones
     */
    private function assertTargetsNeverGoDown(array $milestones): void
    {
        $previous = [];

        foreach ($milestones as $milestone) {
            $seen = [];

            foreach ($milestone['targets'] as $target) {
                if (isset($seen[$target['tag_id']])) {
                    $tagName = Tag::whereKey($target['tag_id'])->value('name');

                    throw ValidationException::withMessages(['milestones' => "Milestone \"{$milestone['name']}\" has a duplicate target for {$tagName}."]);
                }

                if ($target['target'] < ($previous[$target['tag_id']] ?? 0)) {
                    $tagName = Tag::whereKey($target['tag_id'])->value('name');

                    throw ValidationException::withMessages(['milestones' => "Targets for {$tagName} cannot go down from one milestone to the next."]);
                }

                $seen[$target['tag_id']] = true;
                $previous[$target['tag_id']] = $target['target'];
            }
        }
    }

    public function archive(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeManage($request, $project);
        $project->update(['archived_at' => now()]);

        return $this->flashAndBack(true, 'Project archived.');
    }

    public function unarchive(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeManage($request, $project);
        $project->update(['archived_at' => null]);

        return $this->flashAndBack(true, 'Project unarchived.');
    }

    public function storeMember(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeManage($request, $project);

        try {
            $validated = $request->validate(['user_id' => 'required|integer|exists:users,id']);

            $project->members()->syncWithoutDetaching([$validated['user_id']]);

            return $this->flashAndBack(true, 'Member added.');
        } catch (\Throwable $th) {
            return $this->failAndBack($th);
        }
    }

    public function destroyMember(Request $request, Project $project, User $user): RedirectResponse
    {
        $this->authorizeManage($request, $project);

        if ($project->owner_id === $user->id) {
            return $this->flashAndBack(false, 'The project owner cannot be removed.');
        }

        $project->members()->detach($user->id);

        return $this->flashAndBack(true, 'Member removed.');
    }

    private function authorizeManage(Request $request, Project $project): void
    {
        abort_unless($project->isManageableBy($request->user()), 403);
    }

    private function failAndBack(\Throwable $th): RedirectResponse
    {
        Log::error($th->getMessage());

        return $this->flashAndBack(false, $th->getMessage());
    }

    private function flashAndBack(bool $success, string $message): RedirectResponse
    {
        Session::flash('success', $success);
        Session::flash('message', $message);

        return back();
    }
}
