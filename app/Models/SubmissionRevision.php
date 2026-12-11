<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A saved state of a submission. Append-only: the database rejects updates and deletes. */
class SubmissionRevision extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['answers' => 'array', 'changed' => 'array', 'created_at' => 'datetime'];

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
