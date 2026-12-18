<?php

namespace App\Models;

use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements HasLocalePreference
{
    use HasFactory, Notifiable;

    /**
     * submitter: fills in inspections and sees and edits their own (never deletes).
     * reviewer: sees every submission and exports them, changes nothing.
     * admin: everything, including users, forms and settings.
     */
    public const ROLES = ['submitter', 'reviewer', 'admin'];

    public const THEMES = ['system', 'light', 'dark'];

    /** The fictional company of the public demo pack. Its accounts must never stay active in production. */
    public const DEMO_DOMAIN = 'helios-foods.example';

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'signature_saved_at' => 'datetime',
            'deactivated_by_sync_at' => 'datetime',
        ];
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class)->withPivot('is_lead')->withTimestamps()->orderBy('sort_order');
    }

    public function isDemo(): bool
    {
        return str_ends_with(strtolower((string) $this->email), '@'.self::DEMO_DOMAIN);
    }

    public function scopeDemo(Builder $q): Builder
    {
        return $q->where('email', 'like', '%@'.self::DEMO_DOMAIN);
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** Sees every submission, not only their own (reviewers and admins). */
    public function seesAllSubmissions(): bool
    {
        return $this->hasRole('reviewer', 'admin');
    }

    public function canCreateSubmissions(): bool
    {
        return $this->hasRole('submitter', 'admin');
    }

    /** @return int[] */
    public function departmentIds(): array
    {
        return $this->relationLoaded('departments')
            ? $this->departments->pluck('id')->all()
            : $this->departments()->pluck('departments.id')->all();
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name)) ?: [];
        $first = mb_substr($parts[0] ?? '?', 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';

        return mb_strtoupper($first.$last);
    }

    /** Emails are written in the language the person chose, else the company default. */
    public function preferredLocale(): string
    {
        return $this->locale ?: (string) setting('default_locale', config('app.locale'));
    }
}
