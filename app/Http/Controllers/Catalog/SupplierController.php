<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SupplierController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('manage-products') || $request->user()->can('manage-purchasing'), 403);

        return SupplierResource::collection(Supplier::query()->where('is_active', true)->orderBy('name')->get());
    }
}
