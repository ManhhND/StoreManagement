<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

/**
 * Everyone may sell and list invoices; staff only ever see their own
 * (the list is filtered with Invoice::visibleTo). Invoices are create-only,
 * so there are no update/delete abilities.
 */
class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $user->isAdmin() || $invoice->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }
}
