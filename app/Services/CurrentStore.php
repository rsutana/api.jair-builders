<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Store;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use WeakMap;

/**
 * The store a request is about, from its `store_id` (body or query). Without one: every store the user may
 * see for reading, and their only store for writing. An action on a record that has a store uses that one.
 */
class CurrentStore
{
    /**
     * What each request's user may open, looked up once.
     *
     * @var WeakMap<Request, list<int>>
     */
    private WeakMap $accessible;

    public function __construct()
    {
        $this->accessible = new WeakMap;
    }

    /**
     * Stores to read from.
     *
     * @return list<int>
     */
    public function ids(): array
    {
        $chosen = $this->chosenId();

        return $chosen === null ? $this->accessibleIds() : [$chosen];
    }

    /**
     * Every store the user may open, whichever was picked.
     *
     * @return list<int>
     */
    public function accessibleIds(): array
    {
        return $this->accessible[$this->request()] ??= $this->user()->accessibleStoreIds();
    }

    /**
     * No store was picked and the user sees every one, so nothing is left out.
     */
    public function isWholeCompany(): bool
    {
        return $this->chosenId() === null && $this->user()->seesAllStores();
    }

    /**
     * The one store read from, or null when there are several.
     */
    public function single(): ?Store
    {
        $ids = $this->ids();

        return count($ids) === 1 ? Store::query()->find($ids[0]) : null;
    }

    /**
     * What the figures cover, for a report's heading. Null while the company has one store.
     */
    public function label(): ?string
    {
        if (Store::query()->count() < 2) {
            return null;
        }

        return $this->single()->name ?? ($this->user()->seesAllStores() ? 'All stores' : 'All your stores');
    }

    /**
     * The one open store to write to.
     */
    public function require(): Store
    {
        $chosen = $this->chosenId();
        $stores = Store::query()
            ->whereIn('id', $chosen === null ? $this->accessibleIds() : [$chosen])
            ->where('is_active', true)
            ->limit(2)
            ->get();

        if ($stores->count() === 1) {
            return $stores->firstOrFail();
        }

        $message = match (true) {
            $stores->isNotEmpty() => 'Pick a store first.',
            $chosen !== null => 'This store is closed.',
            default => 'You are not assigned to a store yet. Ask the Owner.',
        };

        throw new BusinessRuleException($message, ['store_id' => [$message]]);
    }

    private function chosenId(): ?int
    {
        $value = $this->request()->input('store_id');

        if ($value === null || $value === '') {
            return null;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT);

        if ($id === false || ! in_array($id, $this->accessibleIds(), true)) {
            throw new AuthorizationException('You can’t open this store.');
        }

        return $id;
    }

    private function user(): User
    {
        return $this->request()->user() ?? throw new AuthenticationException;
    }

    private function request(): Request
    {
        return request();
    }
}
