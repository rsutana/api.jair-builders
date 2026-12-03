<?php

namespace App\Http\Resources;

use App\Data\QuoteLine;
use App\Data\RequiredAuthorization;
use App\Data\SaleQuote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property SaleQuote $resource
 */
class SaleQuoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $quote = $this->resource;
        $isOwner = (bool) $request->user()?->canAuthorizeOverrides();

        return [
            'customer' => new CustomerResource($quote->customer),
            'lines' => array_map(fn (QuoteLine $line): array => $line->toArray(), $quote->lines),
            'subtotal' => $quote->subtotal,
            'discount_total' => $quote->discountTotal,
            'net_of_discount' => $quote->netOfDiscount,
            'vat_rate' => $quote->vatRate,
            'is_vat_inclusive' => $quote->isVatInclusive,
            'vat_total' => $quote->vatTotal,
            'total' => $quote->total,
            'required_authorizations' => array_map(fn (RequiredAuthorization $need): array => $need->toArray(), $quote->required),
            'needs_pin' => ! $isOwner && $quote->required !== [],
            'blocked' => $quote->blocked,
        ];
    }
}
