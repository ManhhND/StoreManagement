<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreVendorRequest;
use App\Http\Requests\UpdateVendorRequest;
use App\Http\Resources\VendorResource;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class VendorController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Vendor::class);

        $vendors = Vendor::query()
            ->search($request->string('search')->toString(), ['name', 'phone'])
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return VendorResource::collection($vendors);
    }

    public function store(StoreVendorRequest $request): VendorResource
    {
        $vendor = Vendor::query()->create($request->validated());

        return new VendorResource($vendor);
    }

    public function show(Vendor $vendor): VendorResource
    {
        Gate::authorize('view', $vendor);

        return new VendorResource($vendor);
    }

    public function update(UpdateVendorRequest $request, Vendor $vendor): VendorResource
    {
        $vendor->update($request->validated());

        return new VendorResource($vendor);
    }

    public function destroy(Vendor $vendor): Response
    {
        Gate::authorize('delete', $vendor);

        if ($vendor->products()->exists()) {
            abort(409, 'This vendor still has products. Move or delete them first.');
        }

        $vendor->delete();

        return response()->noContent();
    }
}
