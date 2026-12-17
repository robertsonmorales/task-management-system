<?php

namespace App\Models;

use Database\Factories\MilestoneTargetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MilestoneTarget extends Model
{
    /** @use HasFactory<MilestoneTargetFactory> */
    use HasFactory;

    protected $fillable = ['milestone_id', 'tag_id', 'target'];

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }
}
