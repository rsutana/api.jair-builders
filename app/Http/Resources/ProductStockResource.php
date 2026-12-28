<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Models\ProductStock;
use App\Services\CurrentStore;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row of Stock on hand and Damaged (`GET /products?view=stock`), with the user's own open stores one by one.
 *
 * @mixin Product
 */
class ProductStockResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'unit' => $this->unit,
            'qty_on_hand' => (float) $this->qty_on_hand,
            'qty_reserved' => (float) $this->qty_reserved,
            'qty_available' => $this->availableQty(),
            'qty_damaged' => (float) $this->qty_damaged,
            'reorder_level' => (float) $this->reorder_level,
            'stock_status' => $this->stockStatus(),
            'stores' => $this->storeRows(),
        ];

        return ! ($request->user()?->can('view-cost') ?? false) ? $data : [
            ...$data,
            'average_cost' => $this->average_cost !== null ? (float) $this->average_cost : null,
            'stock_value' => $this->resource->stockValue(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function storeRows(): array
    {
        $ownIds = app(CurrentStore::class)->accessibleIds();

        return array_values($this->stocks
            ->filter(fn (ProductStock $stock): bool => $stock->store->is_active && in_array($stock->store_id, $ownIds, true))
            ->sortBy('store_id')
            ->map(fn (ProductStock $stock): array => [
                'store_id' => $stock->store_id,
                'name' => $stock->store->name,
                'is_stocked' => $stock->is_stocked,
                'is_low' => $stock->isLow(),
                'is_out' => $stock->isOut(),
                'qty_on_hand' => (float) $stock->qty_on_hand,
                'qty_damaged' => (float) $stock->qty_damaged,
            ])->all());
    }
}
