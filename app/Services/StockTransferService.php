<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\DocumentType;
use App\Models\Lookups\StockBucket;
use App\Models\Lookups\StockMovementType;
use App\Models\Lookups\TransferStatus;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\StockTransferLine;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Moves stock between stores: out of the sender at once, into the receiver when counted there.
 * What was sent but not found is recorded on the transfer and enters no store.
 */
class StockTransferService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private StockService $stock,
    ) {}

    /**
     * @param  list<array{product_id: int, qty: float}>  $lines
     */
    public function send(User $user, Store $from, Store $to, array $lines, ?string $note = null): StockTransfer
    {
        if ($from->is($to)) {
            throw $this->refuse('to_store_id', 'Pick another store to send to.');
        }

        if (! $to->is_active) {
            throw $this->refuse('to_store_id', "{$to->name} is closed.");
        }

        return DB::transaction(function () use ($user, $from, $to, $lines, $note): StockTransfer {
            $products = Product::query()->whereIn('id', array_column($lines, 'product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $transfer = StockTransfer::query()->create([
                'number' => $this->numbers->next(DocumentType::TRANSFER, $from),
                'from_store_id' => $from->id,
                'to_store_id' => $to->id,
                'status' => TransferStatus::IN_TRANSIT,
                'note' => $note,
                'sent_by' => $user->id,
            ]);

            foreach ($lines as $index => $line) {
                $product = $products->get($line['product_id']) ?? throw $this->refuse("lines.{$index}.product_id", 'Unknown product.');
                $this->ensureWhole($product, $line['qty'], "lines.{$index}.qty");
                $available = $this->stock->lock($product, $from)->availableQty();

                if ($line['qty'] > $available + 0.0005) {
                    throw $this->refuse("lines.{$index}.qty", "Only {$available} {$product->unit} of {$product->name} can be sent from {$from->name}.");
                }

                $transfer->lines()->create(['product_id' => $product->id, 'qty_sent' => $line['qty'], 'unit_cost' => $product->average_cost]);
                $this->stock->move($product, $from, StockMovementType::TRANSFER_OUT, StockBucket::SELLABLE, -$line['qty'], $user, $transfer, $transfer->number, "To {$to->name}");
            }

            return $transfer;
        });
    }

    /**
     * One count closes the transfer. Every line is counted, and missing units need a note.
     *
     * @param  list<array{line_id: int, qty_good: float, qty_damaged: float}>  $counts
     */
    public function receive(User $user, StockTransfer $transfer, array $counts, ?string $note = null): StockTransfer
    {
        return DB::transaction(function () use ($user, $transfer, $counts, $note): StockTransfer {
            $transfer = $this->lockOpen($transfer);
            $counted = array_column($counts, null, 'line_id');
            $missing = 0.0;

            foreach ($transfer->lines as $line) {
                $index = array_search($line->id, array_column($counts, 'line_id'), true);
                $count = $counted[$line->id] ?? throw $this->refuse('lines', "Count {$line->product->name} too. Enter 0 when none arrived.");
                $this->ensureWhole($line->product, $count['qty_good'], "lines.{$index}.qty_good");
                $this->ensureWhole($line->product, $count['qty_damaged'], "lines.{$index}.qty_damaged");
                $line->fill(['qty_received' => $count['qty_good'], 'qty_damaged' => $count['qty_damaged']]);

                if ((float) $line->qty_sent + 0.0005 < $count['qty_good'] + $count['qty_damaged']) {
                    throw $this->refuse("lines.{$index}.qty_good", 'More than was sent. Receive what was sent, then adjust the stock.');
                }

                $missing += $line->missingQty();
            }

            if ($missing > 0 && trim((string) $note) === '') {
                throw $this->refuse('note', 'Say what happened to the missing items.');
            }

            foreach ($transfer->lines as $line) {
                $line->save();
                $moves = [
                    [StockMovementType::TRANSFER_IN, StockBucket::SELLABLE, (float) $line->qty_received],
                    [StockMovementType::TRANSFER_IN_DAMAGED, StockBucket::DAMAGED, (float) $line->qty_damaged],
                ];

                foreach ($moves as [$type, $bucket, $qty]) {
                    if ($qty > 0) {
                        $this->stock->move($line->product, $transfer->toStore, $type, $bucket, $qty, $user, $transfer, $transfer->number, "From {$transfer->fromStore->name}");
                    }
                }
            }

            return $this->close($user, $transfer, TransferStatus::RECEIVED, $note);
        });
    }

    /**
     * Everything goes back to the store that sent it.
     */
    public function cancel(User $user, StockTransfer $transfer, ?string $note = null): StockTransfer
    {
        return DB::transaction(function () use ($user, $transfer, $note): StockTransfer {
            $transfer = $this->lockOpen($transfer);

            foreach ($transfer->lines as $line) {
                $this->stock->move($line->product, $transfer->fromStore, StockMovementType::TRANSFER_CANCELLED, StockBucket::SELLABLE, (float) $line->qty_sent, $user, $transfer, $transfer->number, "Not sent to {$transfer->toStore->name}");
            }

            return $this->close($user, $transfer, TransferStatus::CANCELLED, $note);
        });
    }

    /**
     * Value at the cost when sent of what is on its way to these stores.
     *
     * @param  list<int>  $toStoreIds
     */
    public function inTransitValue(array $toStoreIds): float
    {
        return round((float) StockTransferLine::query()->inTransit()
            ->whereHas('transfer', fn (Builder $query) => $query->whereIn('to_store_id', $toStoreIds))
            ->get()
            ->sum(fn (StockTransferLine $line): float => (float) $line->qty_sent * (float) ($line->unit_cost ?? 0)), 2);
    }

    private function lockOpen(StockTransfer $transfer): StockTransfer
    {
        $locked = StockTransfer::query()->lockForUpdate()->findOrFail($transfer->id);

        if (! $locked->isInTransit()) {
            throw new BusinessRuleException("{$locked->number} is already ".strtolower(TransferStatus::label($locked->status)).'.');
        }

        // Products first, as everywhere else, so two documents never wait for each other.
        Product::query()->whereIn('id', $locked->lines()->select('product_id'))->orderBy('id')->lockForUpdate()->get();

        return $locked->load(['fromStore', 'toStore', 'lines' => fn ($query) => $query->with('product')->orderBy('product_id')]);
    }

    private function close(User $user, StockTransfer $transfer, string $status, ?string $note): StockTransfer
    {
        $transfer->update(['status' => $status, 'closed_by' => $user->id, 'closed_at' => now(), 'closing_note' => $note]);

        return $transfer;
    }

    private function ensureWhole(Product $product, float $qty, string $field): void
    {
        if (! $product->is_decimal_qty && floor($qty) !== $qty) {
            throw $this->refuse($field, "{$product->name} is counted in whole units.");
        }
    }

    private function refuse(string $field, string $message): BusinessRuleException
    {
        return new BusinessRuleException($message, [$field => [$message]]);
    }
}
