<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Staff management (admin only). The store must always keep at least one
 * active admin: demoting or deleting the last one answers 409.
 */
class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        $users = User::query()
            ->search($request->string('search')->toString(), ['name', 'email'])
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request): UserResource
    {
        $user = User::query()->create($request->validated());

        return new UserResource($user);
    }

    public function show(User $user): UserResource
    {
        Gate::authorize('view', $user);

        return new UserResource($user);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $data = $request->validated();

        // Blank password: keep the current one (never write null).
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        DB::transaction(function () use ($user, $data) {
            if (Role::from($data['role']) !== Role::Admin && $this->isLastAdmin($user)) {
                abort(409, 'This is the last admin account. Make another user an admin first.');
            }

            $user->update($data);
        });

        return new UserResource($user);
    }

    public function destroy(Request $request, User $user): Response
    {
        Gate::authorize('delete', $user);

        if ($request->user()?->is($user)) {
            abort(403, 'You cannot delete your own account.');
        }

        DB::transaction(function () use ($user) {
            if ($this->isLastAdmin($user)) {
                abort(409, 'This is the last admin account. Make another user an admin first.');
            }

            $user->delete();
        });

        return response()->noContent();
    }

    /**
     * Whether $user is the only active (not soft-deleted) admin. Locks the
     * admin rows so two concurrent requests cannot both remove an admin and
     * leave none.
     */
    private function isLastAdmin(User $user): bool
    {
        if (! $user->isAdmin()) {
            return false;
        }

        $activeAdmins = User::query()
            ->where('role', Role::Admin->value)
            ->lockForUpdate()
            ->count();

        return $activeAdmins <= 1;
    }
}
