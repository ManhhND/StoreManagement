<?php

namespace App\Http\Controllers\Api;

use App\Actions\CreateInvoice;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Invoices are create-only: there is no update or destroy. Admins see every
 * invoice, staff only their own (others' invoices answer 404, not 403).
 */
class InvoiceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Invoice::class);

        /** @var User $user */
        $user = $request->user();
        $search = trim($request->string('search')->toString());

        $invoices = Invoice::query()
            ->visibleTo($user)
            ->with(['customer', 'user'])
            ->withCount('items')
            ->when($search !== '', function (Builder $query) use ($search) {
                // Grouped so the OR never escapes the visibleTo() condition.
                $query->where(function (Builder $query) use ($search) {
                    // Customer name or phone contains the term, soft-deleted
                    // customers included (the relation is withTrashed()).
                    $query->whereHas('customer', function (Builder $customer) use ($search) {
                        /** @var Builder<Customer> $customer */
                        $customer->search($search, ['name', 'phone']);
                    });

                    // An all-digit term also matches that exact invoice id.
                    if (ctype_digit($search) && strlen($search) <= 18) {
                        $query->orWhere('id', (int) $search);
                    }
                });
            })
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return InvoiceResource::collection($invoices);
    }

    public function store(StoreInvoiceRequest $request, CreateInvoice $createInvoice): InvoiceResource
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{customer_id?: int|null, discount?: int|null, note?: string|null, items: array<int, array{product_id: int, quantity: int}>} $data */
        $data = $request->validated();

        $invoice = $createInvoice->handle($user, $data);

        return new InvoiceResource($this->loadDetail($invoice));
    }

    public function show(Request $request, Invoice $invoice): InvoiceResource
    {
        // Answer exactly like a missing invoice so staff cannot learn which
        // ids belong to other people.
        if (Gate::denies('view', $invoice)) {
            throw (new ModelNotFoundException)->setModel(Invoice::class, [$invoice->getKey()]);
        }

        return new InvoiceResource($this->loadDetail($invoice));
    }

    private function loadDetail(Invoice $invoice): Invoice
    {
        return $invoice
            ->load(['customer', 'user', 'items' => fn ($query) => $query->orderBy('id'), 'items.product'])
            ->loadCount('items');
    }
}
