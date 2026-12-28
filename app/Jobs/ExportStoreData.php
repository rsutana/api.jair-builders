<?php

namespace App\Jobs;

use App\Models\DataExport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Backup: every business table as CSV inside one zip on the local disk.
 */
class ExportStoreData implements ShouldQueue
{
    use Queueable;

    /**
     * @var list<string>
     */
    public const TABLES = [
        'stores', 'users', 'store_user', 'store_settings', 'categories', 'brands', 'brand_category', 'suppliers', 'products', 'product_stocks', 'price_changes', 'stock_movements', 'stock_adjustments', 'stock_transfers', 'stock_transfer_lines',
        'customers', 'sales', 'sale_lines', 'sale_returns', 'sale_return_lines', 'held_sales', 'held_sale_lines',
        'purchase_orders', 'purchase_order_lines', 'goods_receipts', 'goods_receipt_lines', 'customer_payments', 'payment_allocations',
        'owner_authorizations', 'time_shifts', 'time_entries', 'time_punches', 'audit_logs',
    ];

    /**
     * @var list<string>
     */
    private const SECRET_COLUMNS = ['password', 'pin', 'login_pin', 'remember_token'];

    public function __construct(public DataExport $export) {}

    public function handle(): void
    {
        $this->export->update(['status' => 'running']);
        $path = 'exports/jair-builders-'.now()->format('Ymd-His').'.zip';
        $disk = Storage::disk('local');
        $disk->makeDirectory('exports');
        $zip = new ZipArchive;

        if ($zip->open($disk->path($path), ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->export->update(['status' => 'failed']);

            throw new RuntimeException('Could not create the export file.');
        }

        foreach (self::TABLES as $table) {
            $zip->addFromString("{$table}.csv", $this->csv($table));
        }

        $zip->close();
        $this->export->update(['status' => 'done', 'path' => $path, 'completed_at' => now()]);
    }

    private function csv(string $table): string
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            return '';
        }

        $header = false;

        foreach (DB::table($table)->orderBy('id')->cursor() as $row) {
            $values = array_diff_key((array) $row, array_flip(self::SECRET_COLUMNS));

            if (! $header) {
                fputcsv($handle, array_keys($values), escape: '\\');
                $header = true;
            }

            fputcsv($handle, array_map(fn (mixed $value): string => (string) $value, $values), escape: '\\');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
