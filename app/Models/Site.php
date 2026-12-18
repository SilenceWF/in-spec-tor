<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A place where inspections are made. Its code is the middle part of the document number (ΤΔΑ-Ν25-56217). */
class Site extends Model
{
    /** Letters (Greek too) and digits only: it is typed into document numbers. */
    public const CODE_PATTERN = '/^[\p{L}\p{N}]{1,12}$/u';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('sort_order')->orderBy('code');
    }

    /** The name for a code (the code itself if it is unknown), looked up once per request. */
    public static function nameFor(?string $code): string
    {
        static $names = null;
        if ($names === null || app()->runningUnitTests()) {
            $names = static::query()->pluck('name', 'code')->all();
        }

        return (string) ($names[(string) $code] ?? $code);
    }
}
