<?php

namespace App\Models;

use App\Forms\Definition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Form extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['name' => 'array', 'is_active' => 'boolean', 'draft' => 'array', 'draft_updated_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    public function versions(): HasMany
    {
        return $this->hasMany(FormVersion::class)->orderByDesc('version');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(FormVersion::class, 'current_version_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    /** Forms people can fill in: switched on and published. */
    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true)->whereNotNull('current_version_id');
    }

    public function definition(): Definition
    {
        return $this->currentVersion->definition();
    }

    public function isPublished(): bool
    {
        return $this->current_version_id !== null;
    }

    public function hasDraft(): bool
    {
        return $this->draft !== null;
    }

    public function draftAuthor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'draft_by');
    }

    /** What the builder edits: the draft, or else the published definition. */
    public function draftOrCurrent(): array
    {
        if ($this->draft !== null) {
            return $this->draft;
        }

        return $this->isPublished() ? $this->definition()->d : [];
    }

    public function label(): string
    {
        return loc($this->name);
    }

    /** Save a definition as the current version, unless it is identical to it. */
    public function publish(array $definition, string $source = 'pack', ?User $by = null): FormVersion
    {
        $hash = hash('sha256', json_encode($definition, JSON_UNESCAPED_UNICODE));
        $current = $this->currentVersion;
        if ($current && $current->hash === $hash) {
            return $current;
        }
        $version = $this->versions()->create([
            'version' => (int) $this->versions()->max('version') + 1,
            'definition' => $definition,
            'hash' => $hash,
            'source' => $source,
            'created_by' => $by?->id,
            'created_at' => now(),
        ]);
        $this->forceFill(['current_version_id' => $version->id, 'name' => $definition['name']])->save();
        $this->setRelation('currentVersion', $version);

        return $version;
    }

    /** The next reference, e.g. INS-2026-0007 (safe against concurrent submissions). */
    public function nextNumber(): string
    {
        $year = (int) today_local()->format('Y');

        return DB::transaction(function () use ($year) {
            $row = DB::table('form_counters')->where('form_id', $this->id)->where('year', $year)->lockForUpdate()->first();
            $next = ($row->last ?? 0) + 1;
            $row
                ? DB::table('form_counters')->where('id', $row->id)->update(['last' => $next])
                : DB::table('form_counters')->insert(['form_id' => $this->id, 'year' => $year, 'last' => $next]);

            return $this->definition()->formatNumber($year, $next);
        });
    }
}
