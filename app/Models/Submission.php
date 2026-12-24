<?php

namespace App\Models;

use App\Forms\Definition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One filled-in form. It is never hard-deleted: only an admin can delete it, softly, and every
 * saved state stays in submission_revisions.
 */
class Submission extends Model
{
    use SoftDeletes;

    public const DRAFT = 'draft';

    public const SUBMITTED = 'submitted';

    public const LOCKED = 'locked';

    /** Why a submission is locked: a reviewer opened it, or an administrator did it by hand. */
    public const LOCK_REVIEW = 'review';

    public const LOCK_ADMIN = 'admin';

    public const STATUSES = [self::DRAFT, self::SUBMITTED, self::LOCKED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'has_deviation' => 'boolean',
            'inspected_at' => 'datetime',
            'submitted_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(FormVersion::class, 'form_version_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitter_id');
    }

    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(SubmissionRevision::class)->orderByDesc('number');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /** Mistakes an admin recorded after the inspection, oldest first (voided ones included). */
    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class)->orderBy('id');
    }

    /** The form definition this submission was filled in on (not the form's current one). */
    public function definition(): Definition
    {
        return $this->version->definition();
    }

    /**
     * The code of the controlled form ("Ε13-1"): the one of the version this record was filled on, or, when that
     * version had none (the code was set later), the form's current one. Edition is never borrowed this way.
     */
    public function formCode(): string
    {
        return $this->definition()->recordCode() ?: ($this->form?->isPublished() ? $this->form->definition()->recordCode() : '');
    }

    /** The document (παραστατικό) number typed on the form, if the form has one. */
    public function documentNumber(): ?string
    {
        $key = $this->version ? $this->definition()->documentField() : null;
        $value = $key ? ($this->answers[$key] ?? null) : null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function isSubmitted(): bool
    {
        return $this->status === self::SUBMITTED;
    }

    public function isLocked(): bool
    {
        return $this->status === self::LOCKED;
    }

    /**
     * What a person is allowed to see: admins everything, reviewers every submitted record (not
     * other people's unfinished drafts), submitters their own.
     */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        return match (true) {
            $user->isAdmin() => $q,
            $user->hasRole('reviewer') => $q->where('status', '!=', self::DRAFT),
            default => $q->where('submitter_id', $user->id),
        };
    }

    public function scopeDeviations(Builder $q): Builder
    {
        return $q->where('has_deviation', true);
    }
}
