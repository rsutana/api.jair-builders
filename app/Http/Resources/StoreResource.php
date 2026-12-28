<?php

namespace App\Http\Resources;

use App\Models\Store;
use App\Services\StoreService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Store
 */
class StoreResource extends JsonResource
{
    /**
     * Everyone signed in may know the names (transfers go there); the rest is for the settings screen.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = ['id' => $this->id, 'code' => $this->code, 'name' => $this->name, 'is_active' => $this->is_active];

        if (! $request->user()?->can('manage-settings')) {
            return $data;
        }

        return [
            ...$data,
            'address' => $this->address,
            'phone' => $this->phone,
            'tin' => $this->tin,
            'receipt_footer' => $this->receipt_footer,
            'is_code_locked' => app(StoreService::class)->isCodeLocked($this->code),
            'user_count' => $this->whenCounted('users'),
        ];
    }
}
