<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Sanctum SPA session login/logout. Stub declared in wave 0, filled in by
 * ticket W1-A.
 */
class SessionController extends Controller
{
    /** POST /login */
    public function store(Request $request): mixed
    {
        abort(501, 'Not implemented yet (W1-A).');
    }

    /** POST /logout */
    public function destroy(Request $request): mixed
    {
        abort(501, 'Not implemented yet (W1-A).');
    }
}
