<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A mistake found after an inspection (the inspector confirmed all was well, but the item was wrong).
 * It sits beside the inspection and never changes it. A wrong entry is voided with a reason, not deleted.
 */
class Finding extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['voided_at' => 'datetime'];
    }

    /** Findings that count: not voided. */
    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereNull('voided_at');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FindingCategory::class, 'category_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_id');
    }
}
