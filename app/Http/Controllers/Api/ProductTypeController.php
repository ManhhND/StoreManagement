<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductTypeRequest;
use App\Http\Requests\UpdateProductTypeRequest;
use App\Http\Resources\ProductTypeResource;
use App\Models\ProductType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Reference resource controller. Every other CRUD controller follows this
 * shape: Gate::authorize for read/delete, FormRequest::authorize for writes,
 * API Resources for output, soft delete with 409 when still in use.
 */
class ProductTypeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ProductType::class);

        $productTypes = ProductType::query()
            ->search($request->string('search')->toString(), ['name'])
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return ProductTypeResource::collection($productTypes);
    }

    public function store(StoreProductTypeRequest $request): ProductTypeResource
    {
        $productType = ProductType::query()->create($request->validated());

        return new ProductTypeResource($productType);
    }

    public function show(ProductType $productType): ProductTypeResource
    {
        Gate::authorize('view', $productType);

        return new ProductTypeResource($productType);
    }

    public function update(UpdateProductTypeRequest $request, ProductType $productType): ProductTypeResource
    {
        $productType->update($request->validated());

        return new ProductTypeResource($productType);
    }

    public function destroy(ProductType $productType): Response
    {
        Gate::authorize('delete', $productType);

        if ($productType->products()->exists()) {
            abort(409, 'This product type still has products. Move or delete them first.');
        }

        $productType->delete();

        return response()->noContent();
    }
}
