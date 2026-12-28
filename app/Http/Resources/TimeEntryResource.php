<?php

namespace App\Http\Resources;

use App\Models\Lookups\TimeEntryType;
use App\Models\TimeEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TimeEntry
 */
class TimeEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'work_date' => $this->shift?->work_date->toDateString(),
            'store' => $this->shift?->relationLoaded('store') ? $this->shift->store->name : null,
            'type' => $this->type,
            'type_label' => TimeEntryType::label($this->type),
            'is_counted' => TimeEntryType::isCounted($this->type),
            'started_at' => $this->started_at->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'hours' => $this->hours(),
            'state' => $this->state(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'correction' => $this->corrected_at === null ? null : [
                'at' => $this->corrected_at->toIso8601String(),
                'by' => $this->corrector?->name,
                'reason' => $this->correction_reason,
            ],
            // Loaded for the back office only: employees see their times, not the tracking data.
            'employee' => new EmployeeResource($this->whenLoaded('user')),
            'start_punch' => new TimePunchResource($this->whenLoaded('startPunch')),
            'end_punch' => new TimePunchResource($this->whenLoaded('endPunch')),
        ];
    }
}
