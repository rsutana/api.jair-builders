<?php

namespace App\Console\Commands;

use App\Services\HeldSaleService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pos:release-held-sales')]
#[Description('Release the stock reserved by held sales (runs at the end of each day).')]
class ReleaseHeldSales extends Command
{
    public function handle(HeldSaleService $held): int
    {
        $count = $held->releaseAll();
        $this->info("Released {$count} held sale(s).");

        return self::SUCCESS;
    }
}
