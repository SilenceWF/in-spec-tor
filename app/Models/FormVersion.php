<?php

namespace App\Models;

use App\Forms\Definition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormVersion extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['definition' => 'array', 'created_at' => 'datetime'];

    private ?Definition $parsed = null;

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function definition(): Definition
    {
        return $this->parsed ??= new Definition($this->definition);
    }
}
