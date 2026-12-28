<?php

namespace App\Services;

use App\Data\ProductMatches;
use App\Models\Product;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;
use stdClass;

/**
 * Finds products by name, SKU, brand and barcode: every typed word must be there, in any order. When nothing
 * matches as typed, the closest spellings count instead. Words with a digit are never guessed, or 10mm would find 12mm.
 *
 * `app/utils/search.ts` of the web app follows the same rules for the lists it holds itself: change both.
 *
 * @phpstan-type Row array{id: int, name: string, sku: string, plain_sku: string, barcode: string, brand: string}
 */
class ProductSearch
{
    private const SYMBOLS = ['½' => '1/2', '¼' => '1/4', '¾' => '3/4', '⅓' => '1/3', '⅔' => '2/3', '⅛' => '1/8', '⅜' => '3/8', '⅝' => '5/8', '⅞' => '7/8', '×' => 'x', '²' => '2', '³' => '3'];

    private const MIN_BARCODE_START = 6;

    private const MIN_PLAIN_SKU = 4;

    private const MAX_SIMILAR = 5;

    /**
     * Wrong letters per typed word and catalog word: many products share the same words.
     *
     * @var array<string, int>
     */
    private array $distances = [];

    public function find(string $term, bool $activeOnly = false): ProductMatches
    {
        $words = $this->typedWords($term);

        if ($words === []) {
            return new ProductMatches([]);
        }

        $rows = $this->catalog($activeOnly);
        $scores = [];

        foreach ($rows as $row) {
            if ($this->hasAll($row, $words)) {
                $scores[$row['id']] = $this->rank($row, $words);
            }
        }

        $isClose = $scores === [];

        if ($isClose) {
            foreach ($rows as $row) {
                $wrongLetters = $this->wrongLetters($row, $words);

                if ($wrongLetters !== null) {
                    $scores[$row['id']] = $wrongLetters;
                }
            }
        }

        // The catalog is in name order and the sort is stable, so ties stay in it.
        asort($scores);

        return new ProductMatches(array_keys($scores), $isClose && $scores !== []);
    }

    /**
     * Products that may be the same as one about to be added: same SKU (dashes aside), same barcode or a name like it.
     *
     * @return list<int>
     */
    public function similar(?string $sku, ?string $name, ?string $barcode): array
    {
        $plainSku = $this->plain($this->clean((string) $sku));
        $barcode = $this->clean((string) $barcode);
        $isOneWord = count($this->typedWords((string) $name)) === 1;
        $sameCode = [];
        $oneWordNames = [];

        foreach ($this->catalog() as $row) {
            if (($plainSku !== '' && $row['plain_sku'] === $plainSku) || ($barcode !== '' && $row['barcode'] === $barcode)) {
                $sameCode[] = $row['id'];
            }
            if (! str_contains($row['name'], ' ')) {
                $oneWordNames[] = $row['id'];
            }
        }

        $sameName = $this->find((string) $name)->ids;

        // One word is in the name of many different products.
        if ($isOneWord) {
            $sameName = array_intersect($sameName, $oneWordNames);
        }

        return array_slice(array_values(array_unique([...$sameCode, ...$sameName])), 0, self::MAX_SIMILAR);
    }

    /**
     * @return list<Row>
     */
    private function catalog(bool $activeOnly = false): array
    {
        return array_values(Product::query()->toBase()
            ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->when($activeOnly, fn (Builder $query) => $query->where('products.is_active', true))
            ->orderBy('products.name')->orderBy('products.id')
            ->get(['products.id', 'products.name', 'products.sku', 'products.barcode', 'brands.name as brand'])
            ->map(function (stdClass $row): array {
                $sku = $this->clean($row->sku);

                return [
                    'id' => (int) $row->id,
                    'name' => $this->clean($row->name),
                    'sku' => $sku,
                    'plain_sku' => $this->plain($sku),
                    'barcode' => $this->clean((string) $row->barcode),
                    'brand' => $this->clean((string) $row->brand),
                ];
            })->all());
    }

    /**
     * @param  Row  $row
     * @param  list<string>  $words
     */
    private function hasAll(array $row, array $words): bool
    {
        return array_all($words, fn (string $word): bool => $this->has($row, $word));
    }

    /**
     * @param  Row  $row
     */
    private function has(array $row, string $word): bool
    {
        if (str_contains($row['name'], $word) || str_contains($row['sku'], $word) || str_contains($row['brand'], $word) || $row['barcode'] === $word) {
            return true;
        }

        if (ctype_digit($word) && strlen($word) >= self::MIN_BARCODE_START && str_starts_with($row['barcode'], $word)) {
            return true;
        }

        $plain = $this->plain($word);

        // Only words that look like a SKU: "1/2" is not 12.
        return strlen($plain) >= self::MIN_PLAIN_SKU && preg_match('/^[a-z0-9-]+$/', $word) === 1 && str_contains($row['plain_sku'], $plain);
    }

    /**
     * 0 is the SKU or barcode itself, 1 a name that starts like this, 2 words that do, 3 letters somewhere inside.
     *
     * @param  Row  $row
     * @param  non-empty-list<string>  $words
     */
    private function rank(array $row, array $words): int
    {
        $term = implode(' ', $words);
        $text = " {$row['name']} {$row['sku']} {$row['brand']}";

        return match (true) {
            $term === $row['sku'], $term === $row['barcode'], preg_match('/^[a-z0-9 -]+$/', $term) === 1 && $this->plain($term) === $row['plain_sku'] => 0,
            str_starts_with($row['name'], $term) => 1,
            array_all($words, fn (string $word): bool => preg_match('/(?<![a-z0-9])'.preg_quote($word, '/').'/', $text) === 1) => 2,
            default => 3,
        };
    }

    /**
     * How far the typed words are from this product, `null` when one of them is nowhere near.
     *
     * @param  Row  $row
     * @param  list<string>  $words
     */
    private function wrongLetters(array $row, array $words): ?int
    {
        $total = 0;
        $catalogWords = preg_split('/[^a-z0-9]+/', "{$row['name']} {$row['brand']}", flags: PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($words as $word) {
            if ($this->has($row, $word)) {
                continue;
            }

            $allowed = $this->allowedWrongLetters($word);
            $best = PHP_INT_MAX;

            foreach ($allowed > 0 ? $catalogWords : [] as $catalogWord) {
                if (preg_match('/\d/', $catalogWord) === 0) {
                    $best = min($best, $this->distances["{$word} {$catalogWord}"] ??= $this->distance($word, $catalogWord));
                }
            }

            if ($best > $allowed) {
                return null;
            }

            $total += $best;
        }

        return $total;
    }

    private function allowedWrongLetters(string $word): int
    {
        return match (true) {
            preg_match('/^[a-z]+$/', $word) !== 1, strlen($word) < 4 => 0,
            strlen($word) < 6 => 1,
            default => 2,
        };
    }

    /**
     * Wrong, missing, extra or swapped letters between what was typed and the start of a word, since
     * the word may still be unfinished.
     */
    private function distance(string $typed, string $word): int
    {
        $width = strlen($word);
        $beforePrevious = [];
        $previous = range(0, $width);

        for ($i = 1; $i <= strlen($typed); $i++) {
            $current = [$i];

            for ($j = 1; $j <= $width; $j++) {
                $current[$j] = min(
                    $previous[$j] + 1,
                    $current[$j - 1] + 1,
                    $previous[$j - 1] + ($typed[$i - 1] === $word[$j - 1] ? 0 : 1),
                );

                if ($i > 1 && $j > 1 && $typed[$i - 1] === $word[$j - 2] && $typed[$i - 2] === $word[$j - 1]) {
                    $current[$j] = min($current[$j], $beforePrevious[$j - 2] + 1);
                }
            }

            $beforePrevious = $previous;
            $previous = $current;
        }

        return min($previous);
    }

    /**
     * @return list<string>
     */
    private function typedWords(string $term): array
    {
        return array_values(array_unique(preg_split('/\s+/', $this->clean($term), flags: PREG_SPLIT_NO_EMPTY) ?: []));
    }

    private function clean(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', Str::lower(Str::ascii(strtr($text, self::SYMBOLS)))));
    }

    private function plain(string $text): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', $text);
    }
}
