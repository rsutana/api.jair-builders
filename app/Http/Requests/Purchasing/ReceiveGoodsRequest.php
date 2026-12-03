<?php

namespace App\Http\Requests\Purchasing;

use App\Models\PurchaseOrder;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Receiving against a purchase order (route has {purchaseOrder}) or a direct receipt (supplier_id + unit costs).
 */
class ReceiveGoodsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-purchasing');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $direct = ! $this->route('purchaseOrder') instanceof PurchaseOrder;

        return [
            'supplier_id' => [$direct ? 'required' : 'prohibited', 'integer', 'exists:suppliers,id'],
            'delivery_receipt_no' => [$this->boolean('preview') ? 'nullable' : 'required', 'string', 'max:60'],
            'supplier_invoice_no' => ['nullable', 'string', 'max:60'],
            'freight' => ['nullable', 'numeric', 'gte:0'],
            'preview' => ['sometimes', 'boolean'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.purchase_order_line_id' => [$direct ? 'prohibited' : 'required', 'integer'],
            'lines.*.product_id' => [$direct ? 'required' : 'nullable', 'integer', 'exists:products,id'],
            'lines.*.unit_cost' => [$direct ? 'required' : 'nullable', 'numeric', 'gte:0'],
            'lines.*.qty_good' => ['nullable', 'numeric', 'gte:0'],
            'lines.*.qty_damaged' => ['nullable', 'numeric', 'gte:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['delivery_receipt_no.required' => 'Enter the number printed on the supplier’s delivery receipt.'];
    }

    /**
     * Lines with product and unit cost filled in from the purchase order when receiving against one.
     *
     * @return list<array{product_id: int, purchase_order_line_id: int|null, qty_good: float, qty_damaged: float, unit_cost: float}>
     */
    public function receiptLines(?PurchaseOrder $order): array
    {
        /** @var list<array{purchase_order_line_id?: int|string|null, product_id?: int|string|null, unit_cost?: float|int|string|null, qty_good?: float|int|string|null, qty_damaged?: float|int|string|null}> $lines */
        $lines = $this->validated('lines');
        $orderLines = $order?->lines()->get()->keyBy('id');

        return array_map(function (array $line) use ($orderLines): array {
            $orderLine = isset($line['purchase_order_line_id']) ? $orderLines?->get((int) $line['purchase_order_line_id']) : null;

            return [
                'product_id' => (int) ($orderLine->product_id ?? $line['product_id'] ?? 0),
                'purchase_order_line_id' => isset($line['purchase_order_line_id']) ? (int) $line['purchase_order_line_id'] : null,
                'qty_good' => (float) ($line['qty_good'] ?? 0),
                'qty_damaged' => (float) ($line['qty_damaged'] ?? 0),
                'unit_cost' => (float) ($orderLine->unit_cost ?? $line['unit_cost'] ?? 0),
            ];
        }, $lines);
    }
}
