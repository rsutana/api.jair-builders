<?php

namespace App\Http\Controllers\Customers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\IndexCustomerRequest;
use App\Http\Requests\Customer\StoreCustomerRequest;
use App\Http\Requests\Customer\UpdateCustomerRequest;
use App\Http\Resources\CustomerDetailResource;
use App\Http\Resources\CustomerListResource;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Services\CustomerAccountService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerController extends Controller
{
    public function __construct(private CustomerAccountService $accounts) {}

    public function index(IndexCustomerRequest $request): AnonymousResourceCollection
    {
        $search = trim((string) $request->validated('search'));
        $digits = preg_replace('/\D/', '', $search);

        $customers = Customer::query()
            ->where('is_active', true)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('name', 'like', "%{$search}%")
                ->when($digits !== '', fn (Builder $phone) => $phone->orWhereRaw("REPLACE(phone, ' ', '') like ?", ["%{$digits}%"]))))
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->limit((int) ($request->validated('per_page') ?? 100))
            ->get();

        $balances = $this->accounts->balancesFor($customers);
        $customers->each(fn (Customer $customer) => $customer->setAttribute('account', $balances[$customer->id]));

        $filter = $request->validated('filter') ?? 'all';
        $filtered = $customers->filter(fn (Customer $customer): bool => match ($filter) {
            'credit' => (float) $customer->credit_limit > 0,
            'overdue' => $balances[$customer->id]['overdue'] > 0,
            'nocredit' => (float) $customer->credit_limit <= 0 && ! $customer->is_system,
            default => true,
        })->values();

        return CustomerListResource::collection($filtered)->additional(['meta' => [
            'counts' => [
                'all' => $customers->count(),
                'credit' => $customers->filter(fn (Customer $c): bool => (float) $c->credit_limit > 0)->count(),
                'overdue' => $customers->filter(fn (Customer $c): bool => $balances[$c->id]['overdue'] > 0)->count(),
                'nocredit' => $customers->filter(fn (Customer $c): bool => (float) $c->credit_limit <= 0 && ! $c->is_system)->count(),
            ],
            'totals' => $request->user()->can('manage-customers') ? [
                'owed' => round(array_sum(array_column($balances, 'balance')), 2),
                'overdue' => round(array_sum(array_column($balances, 'overdue')), 2),
                'accounts_with_balance' => count(array_filter($balances, fn (array $row): bool => $row['balance'] > 0)),
                'collected_this_month' => round((float) CustomerPayment::query()->where('created_at', '>=', today()->startOfMonth())->sum('amount'), 2),
            ] : null,
        ]]);
    }

    public function show(Request $request, Customer $customer): CustomerDetailResource
    {
        abort_unless($request->user()->can('manage-customers'), 403);

        return new CustomerDetailResource($customer);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): CustomerDetailResource
    {
        abort_if($customer->is_system, 422, 'The walk-in customer can’t be edited.');
        $customer->update($request->validated());

        return new CustomerDetailResource($customer);
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $customer = Customer::query()->create([...$request->validated(), 'credit_limit' => 0, 'terms_days' => 0]);

        return (new CustomerResource($customer))->response()->setStatusCode(201);
    }
}
