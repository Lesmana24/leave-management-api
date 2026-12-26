<?php

namespace App\Http\Resources;

use App\Models\LeaveAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LeaveAuditLog
 */
class LeaveAuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action?->value,
            'from_status' => $this->from_status,
            'to_status' => $this->to_status,
            'note' => $this->note,
            'metadata' => $this->metadata,
            'actor' => $this->whenLoaded('actor', fn () => [
                'id' => $this->actor->id,
                'name' => $this->actor->name,
                'role' => $this->actor->role?->value,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
