<?php

namespace App\Http\Resources;

use App\Models\Lookups\Lookup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Lookup
 */
class LookupResource extends JsonResource
{
    /**
     * Common lookup columns plus whatever extra columns the table has (behavior, prefix, flags …).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $attributes = $this->resource->attributesToArray();
        unset($attributes['created_at'], $attributes['updated_at']);

        return $attributes;
    }
}
