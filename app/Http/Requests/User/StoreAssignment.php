<?php

namespace App\Http\Requests\User;

use App\Models\Lookups\Role;
use App\Models\Store;

/**
 * The stores a person works in (`store_ids`). Everyone needs one, except roles that see every store anyway.
 */
trait StoreAssignment
{
    /**
     * With a single open store there is nothing to choose: new people work there.
     */
    protected function assignOnlyStore(): void
    {
        $openIds = Store::query()->where('is_active', true)->limit(2)->pluck('id');

        if (! $this->has('store_ids') && $openIds->count() === 1) {
            $this->merge(['store_ids' => $openIds->all()]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function storeRules(string $presence, ?string $role): array
    {
        $needsStore = $role === null || ! in_array('view-all-stores', Role::permissionsFor($role), true);

        return [
            'store_ids' => [$presence, 'array', ...($needsStore ? ['min:1'] : [])],
            'store_ids.*' => ['integer', 'distinct', 'exists:stores,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function storeMessages(): array
    {
        return array_fill_keys(['store_ids.required', 'store_ids.min', 'store_ids.present'], 'Pick at least one store.');
    }
}
