<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\Request;

/**
 * Stub declared in wave 0. Filled in by ticket W1-B. Invoices are
 * create-only: there is no update or destroy.
 */
class InvoiceController extends Controller
{
    public function index(Request $request): mixed
    {
        abort(501, 'Not implemented yet (W1-B).');
    }

    public function store(Request $request): mixed
    {
        abort(501, 'Not implemented yet (W1-B).');
    }

    public function show(Request $request, Invoice $invoice): mixed
    {
        abort(501, 'Not implemented yet (W1-B).');
    }
}
