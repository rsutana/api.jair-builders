<?php

namespace App\Http\Resources;

use App\Models\Lookups\TimePunchType;
use App\Models\TimePunch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TimePunch
 */
class TimePunchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => TimePunchType::label($this->type),
            'punched_at' => $this->punched_at->toIso8601String(),
            'device_time' => $this->device_time?->toIso8601String(),
            'ip_address' => $this->ip_address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'location_accuracy_m' => $this->location_accuracy_m,
            'device_id' => $this->device_id,
            'device_model' => $this->device_model,
            'platform' => $this->platform,
            'user_agent' => $this->user_agent,
        ];
    }
}
