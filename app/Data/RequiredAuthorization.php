<?php

namespace App\Data;

use App\Models\Lookups\AuthorizationAction;

/**
 * An override a request needs before the server will accept it.
 * An authorization matches when its action and subject are equal and each of its
 * context thresholds is at least the value needed here.
 */
final readonly class RequiredAuthorization
{
    /**
     * @param  array<string, float>  $thresholds  e.g. ['discount_pct' => 10] or ['qty' => 12]
     */
    public function __construct(
        public string $action,
        public string $message,
        public ?int $productId = null,
        public ?int $saleId = null,
        public array $thresholds = [],
        public ?float $amount = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return array_filter([
            'product_id' => $this->productId,
            'sale_id' => $this->saleId,
            ...$this->thresholds,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @return array{action: string, action_label: string, message: string, context: array<string, mixed>, amount: float|null}
     */
    public function toArray(): array
    {
        return [
            'action' => $this->action,
            'action_label' => AuthorizationAction::label($this->action),
            'message' => $this->message,
            'context' => $this->context(),
            'amount' => $this->amount,
        ];
    }
}
