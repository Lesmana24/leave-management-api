<?php

namespace App\Http\Resources;

use App\Models\LeaveQuota;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LeaveQuota
 */
class LeaveQuotaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'year' => $this->year,
            'annual_limit' => $this->annual_limit,
            'used_days' => $this->used_days,
            'pending_days' => $this->pending_days,
            'available_days' => $this->available_days,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
