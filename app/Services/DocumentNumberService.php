<?php

namespace App\Services;

use App\Models\DocumentSequence;
use App\Models\Lookups\DocumentType;
use Illuminate\Support\Facades\DB;

class DocumentNumberService
{
    /**
     * Reserve the next number for a document type, e.g. INV-2026-00381.
     * Gaps are possible when an enclosing transaction rolls back; numbers are never reused.
     */
    public function next(string $type): string
    {
        $year = (int) now()->format('Y');

        $number = DB::transaction(function () use ($type, $year): int {
            DocumentSequence::query()->insertOrIgnore([
                'type' => $type,
                'year' => $year,
                'next_number' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DocumentSequence::query()
                ->where('type', $type)
                ->where('year', $year)
                ->lockForUpdate()
                ->firstOrFail();

            $current = $sequence->next_number;
            $sequence->update(['next_number' => $current + 1]);

            return $current;
        });

        return $this->format($type, $year, $number);
    }

    /**
     * The number the next document of this type will get, without reserving it.
     */
    public function peek(string $type): string
    {
        $year = (int) now()->format('Y');

        $next = DocumentSequence::query()
            ->where('type', $type)
            ->where('year', $year)
            ->value('next_number') ?? 1;

        return $this->format($type, $year, (int) $next);
    }

    public function format(string $type, int $year, int $number): string
    {
        $document = DocumentType::option($type);

        return sprintf('%s-%d-%0'.$document->pad_length.'d', $document->prefix, $year, $number);
    }
}
