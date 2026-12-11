<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Stub declared in wave 0. Filled in by ticket W1-A.
 */
class ProfileController extends Controller
{
    /** GET /api/user */
    public function show(Request $request): mixed
    {
        abort(501, 'Not implemented yet (W1-A).');
    }

    /** PUT /api/profile */
    public function update(Request $request): mixed
    {
        abort(501, 'Not implemented yet (W1-A).');
    }

    /** PUT /api/profile/password */
    public function updatePassword(Request $request): mixed
    {
        abort(501, 'Not implemented yet (W1-A).');
    }
}
