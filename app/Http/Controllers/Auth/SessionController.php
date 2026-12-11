<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Sanctum SPA session login/logout. The `login` rate limiter is attached in
 * routes/web.php.
 */
class SessionController extends Controller
{
    /** POST /login */
    public function store(LoginRequest $request): JsonResponse
    {
        $guard = Auth::guard('web');

        // The Eloquent user provider skips soft-deleted accounts, so they fail here too.
        if (! $guard->attempt($request->safe()->only(['email', 'password']), $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        // New session id after login: prevents session fixation.
        $request->session()->regenerate();

        /** @var User $user */
        $user = $guard->user();

        return (new UserResource($user))->response()->setStatusCode(200);
    }

    /** POST /logout */
    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
