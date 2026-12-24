<?php

namespace App\Policies;

use App\Models\Submission;
use App\Models\User;

/**
 * Who may do what with a submission. Server-side, whatever the screen shows.
 *
 * - Submitter: creates, sees and edits their own until it is locked (by an admin, or automatically when a
 *   reviewer opens it: see Submissions::lockForReview). Never deletes.
 * - Reviewer: sees everything, changes nothing (the automatic lock is a server action, not a permission).
 * - Admin: everything.
 */
class SubmissionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Submission $s): bool
    {
        if (! $user->is_active) {
            return false;
        }

        // A deleted submission is only for admins (to restore it).
        return match (true) {
            $user->isAdmin() => true,
            $s->trashed() => false,
            $user->hasRole('reviewer') => ! $s->isDraft(),
            default => $s->submitter_id === $user->id,
        };
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->hasRole('submitter', 'admin');
    }

    public function update(User $user, Submission $s): bool
    {
        if (! $user->is_active || $s->trashed()) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }

        return $user->hasRole('submitter') && $s->submitter_id === $user->id && ! $s->isLocked();
    }

    /** Add photos to a submission (same rule as editing). */
    public function attach(User $user, Submission $s): bool
    {
        return $this->update($user, $s);
    }

    /** Soft delete, restore, lock, unlock and removing a photo: admins only. */
    public function administer(User $user, Submission $s): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    public function delete(User $user, Submission $s): bool
    {
        return $this->administer($user, $s);
    }

    public function restore(User $user, Submission $s): bool
    {
        return $this->administer($user, $s);
    }

    public function lock(User $user, Submission $s): bool
    {
        return $this->administer($user, $s);
    }

    /** Record or void a mistake found afterwards: admins only, on a record that was submitted. */
    public function addFinding(User $user, Submission $s): bool
    {
        return $this->administer($user, $s) && ! $s->isDraft() && ! $s->trashed();
    }

    public function export(User $user, Submission $s): bool
    {
        return $this->view($user, $s);
    }
}
