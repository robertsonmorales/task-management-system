<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
