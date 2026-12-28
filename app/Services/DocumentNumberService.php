<?php

namespace App\Services;

use App\Models\DocumentSequence;
use App\Models\Lookups\DocumentType;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use LogicException;

class DocumentNumberService
{
    /**
     * Reserve the next number for a document type, e.g. INV-MAIN-2026-00381. Each store has its own series;
     * company-wide documents (PRC, AUD) have none in their number.
     * Gaps are possible when an enclosing transaction rolls back; numbers are never reused.
     */
    public function next(string $type, ?Store $store = null): string
    {
        $year = (int) now()->format('Y');
        $series = $this->series($type, $store);

        $number = DB::transaction(function () use ($type, $series, $year): int {
            DocumentSequence::query()->insertOrIgnore([
                'type' => $type,
                'series' => $series,
                'year' => $year,
                'next_number' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DocumentSequence::query()
                ->where('type', $type)
                ->where('series', $series)
                ->where('year', $year)
                ->lockForUpdate()
                ->firstOrFail();

            $current = $sequence->next_number;
            $sequence->update(['next_number' => $current + 1]);

            return $current;
        });

        return $this->format($type, $series, $year, $number);
    }

    /**
     * The number the next document of this type will get, without reserving it.
     */
    public function peek(string $type, ?Store $store = null): string
    {
        $year = (int) now()->format('Y');
        $series = $this->series($type, $store);

        $next = DocumentSequence::query()
            ->where('type', $type)
            ->where('series', $series)
            ->where('year', $year)
            ->value('next_number') ?? 1;

        return $this->format($type, $series, $year, (int) $next);
    }

    public function format(string $type, string $series, int $year, int $number): string
    {
        $document = DocumentType::option($type);

        return sprintf('%s-%d-%0'.$document->pad_length.'d', implode('-', array_filter([$document->prefix, $series])), $year, $number);
    }

    private function series(string $type, ?Store $store): string
    {
        if (! DocumentType::option($type)->is_per_store) {
            return '';
        }

        return $store->code ?? throw new LogicException("{$type} is numbered per store.");
    }
}
