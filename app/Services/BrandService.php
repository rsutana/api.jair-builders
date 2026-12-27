<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Brand;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class BrandService
{
    public function __construct(private AuditService $audit) {}

    /**
     * @param  array{name: string, category_ids?: list<int>}  $data
     */
    public function create(User $actor, array $data): Brand
    {
        return DB::transaction(function () use ($actor, $data): Brand {
            $brand = Brand::query()->create(['name' => $data['name']]);
            $brand->categories()->sync($data['category_ids'] ?? []);
            $this->audit->record($actor, 'brand.created', $brand, [], $this->auditValues($brand));

            return $brand;
        });
    }

    /**
     * @param  array{name?: string, category_ids?: list<int>}  $data  categories stay as they are when left out
     */
    public function update(User $actor, Brand $brand, array $data): Brand
    {
        return DB::transaction(function () use ($actor, $brand, $data): Brand {
            $old = $this->auditValues($brand);

            if (isset($data['name'])) {
                $brand->update(['name' => $data['name']]);
            }

            if (isset($data['category_ids'])) {
                $brand->categories()->sync($data['category_ids']);
            }

            $new = $this->auditValues($brand);

            if ($new !== $old) {
                $this->audit->record($actor, 'brand.updated', $brand, $old, $new);
            }

            return $brand;
        });
    }

    public function delete(User $actor, Brand $brand): void
    {
        DB::transaction(function () use ($actor, $brand): void {
            $count = $brand->products()->count();

            if ($count > 0) {
                throw new BusinessRuleException($count === 1
                    ? "1 product still uses “{$brand->name}”. Change its brand first."
                    : "{$count} products still use “{$brand->name}”. Change their brand first.");
            }

            $brand->delete();
            $this->audit->record($actor, 'brand.deleted', null, $brand->only(['id', 'name']));
        });
    }

    /**
     * @return array{name: string, categories: list<string>}
     */
    private function auditValues(Brand $brand): array
    {
        $categories = $brand->load('categories')->categories->sortBy('id')->map(fn (Category $category): string => $category->name);

        return ['name' => $brand->name, 'categories' => array_values($categories->all())];
    }
}
