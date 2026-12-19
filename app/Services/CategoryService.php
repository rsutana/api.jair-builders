<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CategoryService
{
    public function __construct(private AuditService $audit) {}

    /**
     * A blank order puts the category last.
     *
     * @param  array{name: string, icon?: string|null, sort_order?: int|null}  $data
     */
    public function create(User $actor, array $data): Category
    {
        return DB::transaction(function () use ($actor, $data): Category {
            $category = Category::query()->create([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['name']),
                'icon' => $data['icon'] ?? null,
                'sort_order' => $data['sort_order'] ?? $this->nextOrder(),
            ]);
            $this->audit->record($actor, 'category.created', $category, [], $category->only(['name', 'icon', 'sort_order']));

            return $category;
        });
    }

    /**
     * The slug never changes: CSV imports may refer to it. A blank order moves the category last.
     *
     * @param  array{name?: string, icon?: string|null, sort_order?: int|null}  $data
     */
    public function update(User $actor, Category $category, array $data): Category
    {
        if (array_key_exists('sort_order', $data)) {
            $data['sort_order'] ??= $this->nextOrder($category);
        }

        return DB::transaction(function () use ($actor, $category, $data): Category {
            $old = $category->only(array_keys($data));
            $category->update($data);

            if ($category->wasChanged()) {
                $this->audit->record($actor, 'category.updated', $category, $old, $data);
            }

            return $category;
        });
    }

    public function delete(User $actor, Category $category): void
    {
        DB::transaction(function () use ($actor, $category): void {
            $count = $category->products()->count();

            if ($count > 0) {
                throw new BusinessRuleException($count === 1
                    ? "1 product still uses “{$category->name}”. Move it to another category first."
                    : "{$count} products still use “{$category->name}”. Move them to another category first.");
            }

            $category->delete();
            $this->audit->record($actor, 'category.deleted', null, $category->only(['id', 'name', 'slug']));
        });
    }

    private function nextOrder(?Category $except = null): int
    {
        return (int) Category::query()->whereKeyNot($except?->getKey())->max('sort_order') + 1;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;

        for ($suffix = 2; Category::query()->where('slug', $slug)->exists(); $suffix++) {
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }
}
