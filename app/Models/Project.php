<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'owner_id',
        'archived_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class)->orderBy('position');
    }

    /**
     * Completed tasks of this project per tag, keyed by tag id.
     *
     * @return array<int, int>
     */
    public function completedTagCounts(): array
    {
        return DB::table('tag_task')
            ->join('tasks', 'tasks.id', '=', 'tag_task.task_id')
            ->where('tasks.project_id', $this->id)
            ->where('tasks.status', 'Completed')
            ->groupBy('tag_task.tag_id')
            ->orderBy('tag_task.tag_id')
            ->selectRaw('tag_task.tag_id, count(*) as total')
            ->pluck('total', 'tag_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * Admins see every project; everyone else only the projects they are a member of.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isAdmin()
            ? $query
            : $query->whereHas('members', fn (Builder $members) => $members->whereKey($user->id));
    }

    /**
     * Projects that are not archived.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    /**
     * Only the owner and admins edit, archive or delete a project and change its members.
     */
    public function isManageableBy(User $user): bool
    {
        return $user->isAdmin() || $this->owner_id === $user->id;
    }

    /**
     * Admins and members can open the project and use it on tasks.
     */
    public function isAccessibleBy(User $user): bool
    {
        return $user->isAdmin() || $this->members()->whereKey($user->id)->exists();
    }
}
