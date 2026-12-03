<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\BarcodeService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

#[Signature('products:assign-barcodes')]
#[Description('Give every product without a barcode a store-generated EAN-13 (safe to re-run).')]
class AssignBarcodes extends Command
{
    public function handle(BarcodeService $barcodes): int
    {
        $count = 0;

        Product::query()
            ->where(fn ($query) => $query->whereNull('barcode')->orWhere('barcode', ''))
            ->chunkById(200, function (Collection $products) use ($barcodes, &$count): void {
                foreach ($products as $product) {
                    $barcodes->assign($product);
                    $count++;
                }
            });

        $this->info("Assigned {$count} barcode(s).");

        return self::SUCCESS;
    }
}
