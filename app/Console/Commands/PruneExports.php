<?php

namespace App\Console\Commands;

use App\Models\DataExport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('exports:prune')]
#[Description('Delete backup files older than a week: each one holds the whole company.')]
class PruneExports extends Command
{
    public const KEEP_DAYS = 7;

    public function handle(): int
    {
        $exports = DataExport::query()->whereNotNull('path')->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->get();

        foreach ($exports as $export) {
            Storage::disk('local')->delete((string) $export->path);
            $export->update(['status' => 'expired', 'path' => null]);
        }

        $this->info("Deleted {$exports->count()} backup(s).");

        return self::SUCCESS;
    }
}
