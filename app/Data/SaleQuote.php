<?php

namespace App\Data;

use App\Models\Customer;

final readonly class SaleQuote
{
    /**
     * @param  list<QuoteLine>  $lines
     * @param  list<RequiredAuthorization>  $required
     * @param  list<string>  $blocked  rule failures no PIN can lift (stock policy "always block")
     */
    public function __construct(
        public Customer $customer,
        public array $lines,
        public float $subtotal,
        public float $discountTotal,
        public float $netOfDiscount,
        public float $vatTotal,
        public float $total,
        public float $vatRate,
        public bool $isVatInclusive,
        public array $required,
        public array $blocked,
    ) {}

    /**
     * Sales amount excluding VAT (what reports call net sales).
     */
    public function netSales(): float
    {
        return round($this->total - $this->vatTotal, 2);
    }

    /**
     * Share of the sale total (incl. VAT) per peso of line total, used to price refunds.
     */
    public function totalFactor(): float
    {
        return $this->netOfDiscount > 0 ? $this->total / $this->netOfDiscount : 1.0;
    }
}
