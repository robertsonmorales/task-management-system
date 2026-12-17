<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Log;
use Session;
use Validator;

class TaskController extends Controller
{
    protected $task;

    protected static $PAGE_SIZE = 10;

    protected static $ALLOWED_PAGE_SIZES = [10, 25, 50, 100];

    protected static $PRIORITIES = ['Low', 'Normal', 'High', 'Urgent'];

    protected static $STATUSES = ['Pending', 'In Progress', 'Completed'];

    protected static $SORTABLE_COLUMNS = ['task_name', 'assignee', 'due_date', 'priority', 'status'];

    public function __construct(Task $task)
    {
        $this->task = $task;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = in_array((int) $request->input('per_page'), self::$ALLOWED_PAGE_SIZES, true)
            ? (int) $request->input('per_page')
            : self::$PAGE_SIZE;

        $query = $this->task->select([
            'id',
            'task_name',
            'task_description',
            'due_date',
            'priority',
            'status',
            'user_id',
            'assign_to',
            'project_id',
            'created_at',
            'updated_at',
        ])->with(['assignee:id,name', 'creator:id,name', 'project:id,name', 'tags:id,name'])->visibleTo($request->user());

        $canSortByAssignee = $request->user()->isAdmin();
        $sort = $this->resolveSort($request, $canSortByAssignee);

        $tasks = $this->sort($this->search($query, $request), $sort)->paginate($perPage)
            ->withQueryString()
            ->through(fn (Task $task) => $task->toListItem());

        return inertia('tasks/Index', [
            'tasks' => $tasks,
            'filters' => [
                'search' => $request->input('search'),
                'priority' => $request->input('priority'),
                'status' => $request->input('status'),
                'due' => $request->input('due'),
                'assignee' => $this->assigneeFilter($request),
                'project' => $this->projectFilter($request),
                'tag' => $this->tagFilter($request),
                'sort' => $sort['column'],
                'direction' => $sort['direction'],
            ],
            'canSortByAssignee' => $canSortByAssignee,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        try {
            $tags = $this->tagNames($request);
            $request->validate([
                'tags' => 'nullable|array|max:10',
                'tags.*' => 'string|max:50',
                'task_name' => 'bail|required|max:255|unique:tasks',
                'task_description' => 'nullable|max:5000',
                'due_date' => 'nullable|date',
                'priority' => 'required|in:Low,Normal,High,Urgent',
                'status' => 'nullable|in:Pending,In Progress,Completed',
                'project_id' => $this->projectRules($request),
                'assign_to' => $this->assigneeRules($request),
            ]);

            $task = DB::transaction(function () use ($request, $tags) {
                $task = $this->task->create([
                    'project_id' => $request->input('project_id'),
                    'task_name' => sanitizer($request->input('task_name')),
                    'task_description' => $request->input('task_description'),
                    'due_date' => sanitizer($request->input('due_date')),
                    'priority' => sanitizer($request->input('priority')),
                    'user_id' => auth()->id(),
                    'assign_to' => $this->resolveAssigneeId($request),
                    'status' => $request->input('status') ?? 'Pending',
                ]);
                $task->syncTags($tags ?? []);

                return $task;
            });

            return $this->goToLandingPage(true, 'Task added successfully.');

        } catch (\Throwable $th) {
            Log::error($th->getMessage());

            return $this->goToLandingPage(false, $th->getMessage());
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $task = $this->visibleTask($request, $id);

        try {
            $tags = $this->tagNames($request);
            $request->validate([
                'tags' => 'nullable|array|max:10',
                'tags.*' => 'string|max:50',
                'task_name' => ['bail', 'required', 'max:255', Rule::unique('tasks')->ignore($id)],
                'task_description' => 'nullable|max:5000',
                'due_date' => 'nullable|date',
                'priority' => 'required|in:Low,Normal,High,Urgent',
                'status' => 'required|in:Pending,In Progress,Completed',
                'project_id' => $this->projectRules($request, $task),
                'assign_to' => $this->assigneeRules($request, $task),
            ]);

            DB::transaction(function () use ($request, $task, $tags) {
                $task->update([
                    'task_name' => sanitizer($request->input('task_name')),
                    'task_description' => $request->input('task_description'),
                    'due_date' => sanitizer($request->input('due_date')),
                    'priority' => sanitizer($request->input('priority')),
                    'project_id' => $this->effectiveProject($request, $task)?->id,
                    'assign_to' => $this->resolveAssigneeId($request, $task),
                    'status' => sanitizer($request->input('status')),
                    'updated_by' => auth()->id(),
                ]);

                if ($tags !== null) {
                    $task->syncTags($tags);
                }
            });

            return $this->goToLandingPage(true, 'Task updated successfully.');
        } catch (\Throwable $th) {
            Log::error($th->getMessage());

            return $this->goToLandingPage(false, $th->getMessage());
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $task = $this->visibleTask($request, $id);

        abort_unless($this->canDelete($request->user(), $task), 403);

        try {
            $task->delete();

            return $this->goToLandingPage(true, 'Task deleted successfully.');
        } catch (\Throwable $th) {
            Log::error($th->getMessage());

            return $this->goToLandingPage(false, $th->getMessage());
        }
    }

    /**
     * Flash the outcome and return to the page the request came from (the Tasks page or the Dashboard).
     */
    private function goToLandingPage(bool $success, string $message): RedirectResponse
    {
        Session::flash('success', $success);
        Session::flash('message', $message);

        return back();
    }

    /**
     * Find a task the current user can see, or fail with a 404 so hidden tasks are never revealed.
     */
    private function visibleTask(Request $request, string $id): Task
    {
        return $this->task->visibleTo($request->user())->findOrFail($id);
    }

    /**
     * Only the task creator, the owner of its project and admins can delete a task.
     */
    private function canDelete(User $user, Task $task): bool
    {
        return $user->isAdmin() || $task->user_id === $user->id || $task->project?->owner_id === $user->id;
    }

    /**
     * The project the task will belong to: the submitted one, or the task's current one when none is submitted.
     */
    private function effectiveProject(Request $request, ?Task $task): ?Project
    {
        $projectId = $request->has('project_id') ? $request->input('project_id') : $task?->project_id;

        return $projectId ? Project::find($projectId) : null;
    }

    /**
     * Validation rules for the project. A project must be open to the user, and a task cannot be created in
     * or moved into an archived one (editing a task already in it is fine).
     *
     * @return array<int, mixed>
     */
    private function projectRules(Request $request, ?Task $task = null): array
    {
        return ['bail', 'nullable', 'integer', 'exists:projects,id', function (string $attribute, mixed $value, \Closure $fail) use ($request, $task): void {
            $project = Project::find($value);

            if (! $project->isAccessibleBy($request->user())) {
                $fail('You are not a member of that project.');
            } elseif ($project->archived_at && $project->id !== $task?->project_id) {
                $fail('That project is archived.');
            }
        }];
    }

    /**
     * Validation rules for the assignee. In a project the assignee is required and must be a project member
     * (or already the task's assignee). Outside a project only admins pick one, so it is required for them only.
     *
     * @return array<int, mixed>
     */
    private function assigneeRules(Request $request, ?Task $task = null): array
    {
        $project = $this->effectiveProject($request, $task);

        if (! $project) {
            return [Rule::requiredIf(fn () => $request->user()->isAdmin()), 'nullable', 'integer', 'exists:users,id'];
        }

        return ['bail', 'required', 'integer', 'exists:users,id', function (string $attribute, mixed $value, \Closure $fail) use ($project, $task): void {
            $isCurrentAssignee = $task?->project_id === $project->id && (int) $value === $task->assign_to;

            if (! $isCurrentAssignee && ! $project->members()->whereKey($value)->exists()) {
                $fail('The assignee must be a member of the project.');
            }
        }];
    }

    /**
     * In a project the chosen member is assigned. Otherwise admins assign the task to the selected user and
     * regular users are assigned to themselves, and an edited task keeps its current assignee.
     */
    private function resolveAssigneeId(Request $request, ?Task $task = null): int
    {
        return $request->user()->isAdmin() || $this->effectiveProject($request, $task)
            ? (int) $request->input('assign_to')
            : (int) ($task?->assign_to ?? auth()->id());
    }

    /**
     * The submitted tag names, trimmed, without blanks and without case-insensitive repeats, put back into the
     * request so validation sees them. Null when the request has no "tags" key (an update then keeps its tags).
     *
     * @return array<int, string>|null
     */
    private function tagNames(Request $request): ?array
    {
        if (! $request->has('tags')) {
            return null;
        }

        $names = $request->input('tags');

        if (! is_array($names)) {
            return null;
        }

        $unique = [];

        foreach ($names as $name) {
            $name = is_string($name) ? trim($name) : '';

            if ($name === '') {
                continue;
            }

            $unique[mb_strtolower($name)] ??= $name;
        }

        $request->merge(['tags' => array_values($unique)]);

        return array_values($unique);
    }

    /**
     * The stored name of the requested tag (matched whatever the case), or null when it does not exist.
     */
    private function tagFilter(Request $request): ?string
    {
        $tag = $request->input('tag');

        if (! is_string($tag) || trim($tag) === '') {
            return null;
        }

        return Tag::whereRaw('lower(name) = ?', [mb_strtolower(trim($tag))])->value('name');
    }

    /**
     * The active project filter with a display name for its chip, or null when not filtering by project.
     * "none" shows tasks without a project; ids of projects the user cannot see are ignored.
     *
     * @return array{id: string, name: string}|null
     */
    private function projectFilter(Request $request): ?array
    {
        $project = $request->input('project');

        if ($project === 'none') {
            return ['id' => 'none', 'name' => 'No project'];
        }

        if (! is_string($project) || ! ctype_digit($project)) {
            return null;
        }

        $name = Project::visibleTo($request->user())->whereKey($project)->value('name');

        return $name ? ['id' => $project, 'name' => $name] : null;
    }

    /**
     * Mark one of the current user's tasks as completed.
     */
    public function markAsCompleted(Request $request, string $id): RedirectResponse
    {
        $this->visibleTask($request, $id)->update([
            'status' => 'Completed',
            'updated_by' => auth()->id(),
        ]);

        return $this->goToLandingPage(true, 'Task marked as completed.');
    }

    /**
     * Apply the keyword search and the priority, status, and due date filters to the task query.
     * Unrecognized filter values are ignored.
     */
    private function search(Builder $query, Request $request): Builder
    {
        $keyword = trim((string) $request->input('search'));

        if ($keyword !== '') {
            $query->where('task_name', 'like', "%{$keyword}%");
        }

        if (in_array($request->input('priority'), self::$PRIORITIES, true)) {
            $query->priority($request->input('priority'));
        }

        if (in_array($request->input('status'), self::$STATUSES, true)) {
            $query->status($request->input('status'));
        }

        $query->due($request->input('due'));

        if ($project = $this->projectFilter($request)) {
            $project['id'] === 'none' ? $query->whereNull('project_id') : $query->where('project_id', $project['id']);
        }

        if ($tag = $this->tagFilter($request)) {
            $query->whereHas('tags', fn (Builder $tags) => $tags->where('name', $tag));
        }

        if ($request->user()->isAdmin() && $this->isValidAssigneeFilter($request->input('assignee'))) {
            $query->assignedTo($request->input('assignee'));
        }

        return $query;
    }

    /**
     * The active assignee filter with a display name for its chip, or null when not filtering by assignee.
     *
     * @return array{id: string, name: string}|null
     */
    private function assigneeFilter(Request $request): ?array
    {
        $assignee = $request->input('assignee');

        if (! $request->user()->isAdmin() || ! $this->isValidAssigneeFilter($assignee)) {
            return null;
        }

        if ($assignee === 'unassigned') {
            return ['id' => 'unassigned', 'name' => 'Unassigned'];
        }

        $name = User::whereKey($assignee)->value('name');

        return $name ? ['id' => $assignee, 'name' => $name] : null;
    }

    /**
     * The assignee filter accepts "unassigned" or a user id.
     */
    private function isValidAssigneeFilter(mixed $assignee): bool
    {
        return $assignee === 'unassigned' || (is_string($assignee) && ctype_digit($assignee));
    }

    /**
     * Read the requested sort column and direction, dropping anything not allowed.
     * Only admins may sort by assignee.
     *
     * @return array{column: ?string, direction: ?string}
     */
    private function resolveSort(Request $request, bool $canSortByAssignee): array
    {
        $column = $request->input('sort');
        $isAllowed = in_array($column, self::$SORTABLE_COLUMNS, true)
            && ($column !== 'assignee' || $canSortByAssignee);

        if (! $isAllowed) {
            return ['column' => null, 'direction' => null];
        }

        return [
            'column' => $column,
            'direction' => $request->input('direction') === 'desc' ? 'desc' : 'asc',
        ];
    }

    /**
     * Order the task query by the resolved sort, falling back to newest first.
     * Priority and status sort in their logical order rather than alphabetically.
     *
     * @param  array{column: ?string, direction: ?string}  $sort
     */
    private function sort(Builder $query, array $sort): Builder
    {
        $direction = $sort['direction'];

        match ($sort['column']) {
            'task_name', 'due_date' => $query->orderBy($sort['column'], $direction),
            'assignee' => $query->orderBy(User::select('name')->whereColumn('users.id', 'tasks.assign_to'), $direction),
            'priority' => $this->orderByList($query, 'priority', self::$PRIORITIES, $direction),
            'status' => $this->orderByList($query, 'status', self::$STATUSES, $direction),
            default => null,
        };

        return $query->latest()->orderByDesc('id');
    }

    /**
     * Order a column by the position of its value in the given list.
     *
     * @param  list<string>  $values
     */
    private function orderByList(Builder $query, string $column, array $values, string $direction): Builder
    {
        $cases = collect($values)->map(fn (string $value, int $position) => "WHEN ? THEN {$position}")->implode(' ');

        return $query->orderByRaw("CASE {$column} {$cases} END {$direction}", $values);
    }

    public function requestTask(Request $request)
    {
        $validated = Validator::make([
            'task_name' => $request->input('form__name'),
            'task_description' => $request->input('form__message'),
            'due_date' => $request->input('form__due_date'),
            'priority' => $request->input('form__priority'),
        ], [
            'task_name' => 'bail|required|max:255',
            'task_description' => 'nullable|max:5000',
            'due_date' => 'nullable|date',
            'priority' => 'required|in:Low,Normal,High,Urgent',
        ], [], [
            'task_name' => 'Task Name',
            'task_description' => 'Task Description',
            'due_date' => 'Due Date',
            'priority' => 'Priority',
        ])->validate();

        $this->task->create([
            'task_name' => sanitizer($validated['task_name']),
            'task_description' => $validated['task_description'],
            'due_date' => sanitizer($validated['due_date']),
            'priority' => sanitizer($validated['priority']),
            'user_id' => $request->user()->id,
            'assign_to' => $request->user()->id,
            'status' => 'Pending',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Task requested successfully.',
        ], 201);
    }
}
