<?php

namespace App\Policies;

use App\Models\ProductType;
use App\Models\User;

/**
 * Reference policy: every signed-in user may read the catalogue, only
 * admins may change it. Roles come from the users.role column.
 */
class ProductTypePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ProductType $productType): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, ProductType $productType): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, ProductType $productType): bool
    {
        return $user->isAdmin();
    }
}
