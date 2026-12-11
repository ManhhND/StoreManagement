<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

/**
 * Staff add and edit customers from the Sale screen, so every signed-in user
 * may read, create and update them. Only admins may delete.
 */
class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Customer $customer): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Customer $customer): bool
    {
        return true;
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $user->isAdmin();
    }
}
