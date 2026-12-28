<?php

namespace App\Http\Controllers\Customers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StorePaymentRequest;
use App\Http\Requests\Customer\UpdateCreditRequest;
use App\Http\Resources\CustomerDetailResource;
use App\Http\Resources\CustomerPaymentResource;
use App\Models\Customer;
use App\Services\CurrentStore;
use App\Services\CustomerAccountService;
use Illuminate\Http\JsonResponse;

class CustomerAccountController extends Controller
{
    public function __construct(private CustomerAccountService $accounts, private CurrentStore $store) {}

    public function credit(UpdateCreditRequest $request, Customer $customer): CustomerDetailResource
    {
        $this->accounts->changeCredit($request->user(), $customer, (float) $request->validated('credit_limit'), (int) ($request->validated('terms_days') ?? 0));

        return new CustomerDetailResource($customer->refresh());
    }

    /**
     * With `preview: true` the answer is how the amount would be applied, oldest invoice first.
     */
    public function payment(StorePaymentRequest $request, Customer $customer): JsonResponse
    {
        $amount = (float) $request->validated('amount');

        if ($request->boolean('preview')) {
            return response()->json(['allocations' => array_map(fn (array $row): array => [
                'sale_number' => $row['sale']->number,
                'open' => round($row['applied'] + $row['remaining'], 2),
                'applied' => $row['applied'],
                'remaining' => $row['remaining'],
            ], $this->accounts->allocate($customer, $amount))]);
        }

        $payment = $this->accounts->postPayment(
            $request->user(), $this->store->require(), $customer, $amount,
            (string) $request->validated('method'),
            $request->validated('reference'),
        );

        return (new CustomerPaymentResource($payment->load('allocations.sale')))
            ->additional(['number' => $payment->number, 'customer' => new CustomerDetailResource($customer->refresh())])
            ->response()
            ->setStatusCode(201);
    }
}
