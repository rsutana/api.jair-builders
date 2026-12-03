<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Models\DocumentSequence;
use Illuminate\Support\Facades\DB;

class DocumentNumberService
{
    /**
     * Reserve the next number for a document type, e.g. INV-2026-00381.
     * Gaps are possible when an enclosing transaction rolls back; numbers are never reused.
     */
    public function next(DocumentType $type): string
    {
        $year = (int) now()->format('Y');

        $number = DB::transaction(function () use ($type, $year): int {
            DocumentSequence::query()->insertOrIgnore([
                'type' => $type->value,
                'year' => $year,
                'next_number' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DocumentSequence::query()
                ->where('type', $type->value)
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
    public function peek(DocumentType $type): string
    {
        $year = (int) now()->format('Y');

        $next = DocumentSequence::query()
            ->where('type', $type->value)
            ->where('year', $year)
            ->value('next_number') ?? 1;

        return $this->format($type, $year, (int) $next);
    }

    public function format(DocumentType $type, int $year, int $number): string
    {
        return sprintf('%s-%d-%05d', $type->value, $year, $number);
    }
}
