<?php

namespace App\Models;

use App\Enums\LeaveStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveRequest extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id',
        'quota_year',
        'start_date',
        'end_date',
        'total_days',
        'reason',
        'attachment_path',
        'attachment_original_name',
        'attachment_mime',
        'attachment_size',
        'review_note',
    ];

    protected function casts(): array
    {
        return [
            'quota_year' => 'integer',
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'total_days' => 'integer',
            'attachment_size' => 'integer',
            'status' => LeaveStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(LeaveAuditLog::class)->orderBy('created_at');
    }
}
