<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Stub declared in wave 0. Filled in by ticket W1-A following
 * ProductTypeController. Replace Request with the FormRequests and return
 * API Resources as described in docs/API.md.
 */
class UserController extends Controller
{
    public function index(Request $request): mixed
    {
        abort(501, 'Not implemented yet (W1-A).');
    }

    public function store(Request $request): mixed
    {
        abort(501, 'Not implemented yet (W1-A).');
    }

    public function show(User $user): mixed
    {
        abort(501, 'Not implemented yet (W1-A).');
    }

    public function update(Request $request, User $user): mixed
    {
        abort(501, 'Not implemented yet (W1-A).');
    }

    public function destroy(User $user): Response
    {
        abort(501, 'Not implemented yet (W1-A).');
    }
}
