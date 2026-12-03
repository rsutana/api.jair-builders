<?php

namespace App\Http\Requests\Sale;

use App\Enums\PaymentMethod;
use App\Http\Requests\Pos\CartRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleRequest extends FormRequest
{
    use CartRules;

    public function authorize(): bool
    {
        return $this->user()->can('use-pos');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->cartRules(),
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'amount_received' => ['nullable', 'required_if:payment_method,cash', 'numeric', 'gte:0', 'max:99999999'],
            'payment_reference' => ['nullable', 'string', 'max:40'],
            'authorization_ids' => ['nullable', 'array'],
            'authorization_ids.*' => ['integer'],
            'override_reason' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['amount_received.required_if' => 'Enter the cash received.'];
    }

    /**
     * @return array{customer_id: int, lines: list<array{product_id: int, qty: float, discount_pct: float}>, payment_method: string, amount_received: float|null, payment_reference: string|null, authorization_ids: list<int>, override_reason: string|null}
     */
    public function saleData(): array
    {
        return [
            'customer_id' => (int) $this->validated('customer_id'),
            'lines' => $this->cartLines(),
            'payment_method' => (string) $this->validated('payment_method'),
            'amount_received' => $this->validated('amount_received') !== null ? (float) $this->validated('amount_received') : null,
            'payment_reference' => $this->validated('payment_reference'),
            'authorization_ids' => array_map(intval(...), array_values((array) $this->validated('authorization_ids', []))),
            'override_reason' => $this->validated('override_reason'),
        ];
    }

    public function idempotencyKey(): ?string
    {
        $key = $this->header('Idempotency-Key');

        return is_string($key) && $key !== '' ? substr($key, 0, 120) : null;
    }
}
