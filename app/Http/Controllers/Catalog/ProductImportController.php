<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\ImportProductsRequest;
use App\Services\CurrentStore;
use App\Services\ProductImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProductImportController extends Controller
{
    public function __construct(private ProductImportService $importer) {}

    public function store(ImportProductsRequest $request, CurrentStore $store): JsonResponse
    {
        return response()->json($this->importer->import($request->user(), $store->require(), $request->file('file')));
    }

    public function template(Request $request): Response
    {
        abort_unless($request->user()->can('manage-products'), 403);

        return response($this->importer->template(), 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="products-template.csv"',
        ]);
    }
}
