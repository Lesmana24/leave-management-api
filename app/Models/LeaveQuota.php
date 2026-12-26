<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveQuota extends Model
{
    use HasUuids;

    public const CREATED_AT = null;

    protected $fillable = [
        'user_id',
        'year',
        'annual_limit',
        'pending_days',
        'used_days',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'annual_limit' => 'integer',
            'pending_days' => 'integer',
            'used_days' => 'integer',
            'updated_at' => 'datetime',
        ];
    }

    protected function availableDays(): Attribute
    {
        return Attribute::make(
            get: fn () => max(0, $this->annual_limit - ($this->used_days + $this->pending_days)),
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
