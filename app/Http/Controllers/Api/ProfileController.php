<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProfilePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The signed-in user's own account. Responses force 200: the resource would
 * otherwise answer 201 for a user model created during the same request
 * lifecycle (e.g. in tests).
 */
class ProfileController extends Controller
{
    /** GET /api/user */
    public function show(Request $request): JsonResponse
    {
        return (new UserResource($this->currentUser($request)))->response()->setStatusCode(200);
    }

    /** PUT /api/profile */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->currentUser($request);

        $user->update($request->safe()->only(['name', 'email']));

        return (new UserResource($user))->response()->setStatusCode(200);
    }

    /** PUT /api/profile/password */
    public function updatePassword(UpdateProfilePasswordRequest $request): Response
    {
        // The "hashed" cast hashes the new password. Sanctum's AuthenticateSession
        // stores the new hash in this session, so the user stays signed in.
        $this->currentUser($request)->update([
            'password' => $request->validated('password'),
        ]);

        return response()->noContent();
    }

    private function currentUser(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
