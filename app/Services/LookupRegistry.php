<?php

namespace App\Services;

use App\Models\Lookups\Lookup;
use Illuminate\Support\Collection;

/**
 * Request-scoped cache of lookup tables (one query per table per request or job).
 * Lookup models clear their entry whenever a row is saved or deleted.
 */
class LookupRegistry
{
    /**
     * @var array<string, array<array-key, Lookup>>
     */
    private array $rows = [];

    /**
     * @template T of Lookup
     *
     * @param  class-string<T>  $class
     * @return Collection<string, T>
     */
    public function rows(string $class): Collection
    {
        if (! isset($this->rows[$class])) {
            $this->rows[$class] = $class::query()->orderBy('sort_order')->orderBy('name')->get()->keyBy('code')->all();
        }

        /** @var Collection<string, T> $rows */
        $rows = new Collection($this->rows[$class]);

        return $rows;
    }

    /**
     * @param  class-string<Lookup>|null  $class
     */
    public function forget(?string $class = null): void
    {
        if ($class === null) {
            $this->rows = [];

            return;
        }

        unset($this->rows[$class]);
    }
}
