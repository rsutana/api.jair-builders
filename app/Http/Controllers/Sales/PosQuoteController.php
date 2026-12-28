<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\QuoteRequest;
use App\Http\Resources\SaleQuoteResource;
use App\Models\Customer;
use App\Services\CurrentStore;
use App\Services\PricingService;

class PosQuoteController extends Controller
{
    public function __construct(private PricingService $pricing, private CurrentStore $store) {}

    /**
     * Server-side totals and the Owner overrides the cart needs, before anything is posted.
     */
    public function __invoke(QuoteRequest $request): SaleQuoteResource
    {
        return new SaleQuoteResource($this->pricing->quote(
            $request->user(),
            $this->store->require(),
            Customer::query()->findOrFail((int) $request->validated('customer_id')),
            $request->cartLines(),
        ));
    }
}
