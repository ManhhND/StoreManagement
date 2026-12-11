<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/*
| /api/users: admin only. No self-delete (403); the last active admin cannot
| be deleted or demoted (409). User JSON never contains the password.
*/

function userPayload(array $overrides = []): array
{
    return [
        'name' => 'Staff Member',
        'email' => 'staff@example.com',
        'role' => 'staff',
        'password' => 'secret-password',
        ...$overrides,
    ];
}

describe('access', function () {
    it('rejects guests with 401', function () {
        $user = User::factory()->create();

        $this->getJson('/api/users')->assertUnauthorized();
        $this->getJson("/api/users/{$user->id}")->assertUnauthorized();
        $this->postJson('/api/users', userPayload())->assertUnauthorized();
        $this->putJson("/api/users/{$user->id}", userPayload())->assertUnauthorized();
        $this->deleteJson("/api/users/{$user->id}")->assertUnauthorized();
    });

    it('forbids staff from every action', function () {
        $staff = actingAsStaff();
        $other = User::factory()->create(['name' => 'Other']);

        $this->getJson('/api/users')->assertForbidden();
        $this->getJson("/api/users/{$other->id}")->assertForbidden();
        $this->getJson("/api/users/{$staff->id}")->assertForbidden();
        $this->postJson('/api/users', userPayload(['email' => 'new@example.com']))->assertForbidden();
        $this->putJson("/api/users/{$other->id}", userPayload(['name' => 'Hacked', 'email' => $other->email]))->assertForbidden();
        $this->putJson("/api/users/{$staff->id}", userPayload(['role' => 'admin', 'email' => $staff->email]))->assertForbidden();
        $this->deleteJson("/api/users/{$other->id}")->assertForbidden();

        expect(User::query()->count())->toBe(2)
            ->and($other->fresh()->name)->toBe('Other')
            ->and($staff->fresh()->isAdmin())->toBeFalse();
    });

    it('answers 403 before 422 for staff sending invalid data', function () {
        $staff = actingAsStaff();

        $this->postJson('/api/users', [])->assertForbidden();
        $this->putJson("/api/users/{$staff->id}", [])->assertForbidden();
    });
});

describe('index', function () {
    it('lists newest first without passwords', function () {
        $admin = actingAsAdmin();
        $staff = User::factory()->create();

        $response = $this->getJson('/api/users')
            ->assertOk()
            ->assertJsonPath('data.0.id', $staff->id)
            ->assertJsonPath('data.1.id', $admin->id)
            ->assertJsonPath('data.0.role', 'staff')
            ->assertJsonPath('data.1.role', 'admin')
            ->assertJsonStructure([
                'data' => [['id', 'name', 'email', 'role', 'created_at', 'updated_at']],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);

        expect($response->getContent())->not->toContain('password')->not->toContain('remember_token');
    });

    it('searches name and email case-insensitively', function (string $term, string $expected) {
        actingAsAdmin();
        User::factory()->create(['name' => 'Nguyen Van An', 'email' => 'an@shop.vn']);
        User::factory()->create(['name' => 'Tran Thi Binh', 'email' => 'binh@store.vn']);

        $this->getJson('/api/users?search='.urlencode($term))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', $expected);
    })->with([
        'name' => ['VAN AN', 'Nguyen Van An'],
        'email' => ['store.vn', 'Tran Thi Binh'],
    ]);

    it('paginates with ?page= and ?per_page=', function () {
        actingAsAdmin();
        User::factory()->count(2)->create();

        $this->getJson('/api/users?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 2);
    });

    it('hides soft-deleted rows', function () {
        $admin = actingAsAdmin();
        User::factory()->create()->delete();

        $this->getJson('/api/users')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $admin->id);
    });
});

describe('store', function () {
    it('lets an admin create a user with a hashed password', function (string $role) {
        actingAsAdmin();

        $response = $this->postJson('/api/users', userPayload(['role' => $role]))
            ->assertCreated()
            ->assertJsonPath('data.name', 'Staff Member')
            ->assertJsonPath('data.email', 'staff@example.com')
            ->assertJsonPath('data.role', $role)
            ->assertJsonMissingPath('data.password');

        expect($response->getContent())->not->toContain('secret-password')->not->toContain('password');

        $user = User::query()->where('email', 'staff@example.com')->sole();
        expect($user->role)->toBe(Role::from($role))
            ->and($user->getAuthPassword())->not->toBe('secret-password')
            ->and(Hash::check('secret-password', $user->getAuthPassword()))->toBeTrue();
    })->with(['staff', 'admin']);

    it('lets the new user sign in', function () {
        actingAsAdmin();
        $this->postJson('/api/users', userPayload())->assertCreated();

        app('auth')->forgetGuards();
        $this->postJson('/login', ['email' => 'staff@example.com', 'password' => 'secret-password'])
            ->assertOk()
            ->assertJsonPath('data.email', 'staff@example.com');
    });

    it('validates input', function (array $payload, string $field) {
        actingAsAdmin();

        $this->postJson('/api/users', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        expect(User::query()->count())->toBe(1);
    })->with([
        'missing name' => [userPayload(['name' => null]), 'name'],
        'name too long' => [userPayload(['name' => str_repeat('a', 256)]), 'name'],
        'missing email' => [userPayload(['email' => null]), 'email'],
        'invalid email' => [userPayload(['email' => 'not-an-email']), 'email'],
        'email too long' => [userPayload(['email' => str_repeat('a', 250).'@example.com']), 'email'],
        'missing role' => [userPayload(['role' => null]), 'role'],
        'unknown role' => [userPayload(['role' => 'owner']), 'role'],
        'missing password' => [userPayload(['password' => null]), 'password'],
        'password too short' => [userPayload(['password' => 'short12']), 'password'],
    ]);

    it('rejects an email already used, by an active or a soft-deleted account', function (bool $deleted) {
        actingAsAdmin();
        $existing = User::factory()->create(['email' => 'staff@example.com']);
        if ($deleted) {
            $existing->delete();
        }

        $this->postJson('/api/users', userPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        expect(User::withTrashed()->where('email', 'staff@example.com')->count())->toBe(1);
    })->with(['active account' => false, 'soft-deleted account' => true]);
});

describe('update', function () {
    it('lets an admin update a user and change the password', function () {
        actingAsAdmin();
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->putJson("/api/users/{$user->id}", userPayload([
            'name' => 'Renamed',
            'email' => 'new@example.com',
            'role' => 'admin',
            'password' => 'another-password',
        ]))
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', 'Renamed')
            ->assertJsonPath('data.email', 'new@example.com')
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonMissingPath('data.password');

        $fresh = $user->fresh();
        expect($fresh)->name->toBe('Renamed')->email->toBe('new@example.com')
            ->and($fresh->isAdmin())->toBeTrue()
            ->and(Hash::check('another-password', $fresh->getAuthPassword()))->toBeTrue();
    });

    it('keeps the password when it is blank or null', function (array $passwordField) {
        actingAsAdmin();
        $user = User::factory()->create(['email' => 'keep@example.com']);
        $hash = $user->getAuthPassword();
        $payload = ['name' => 'Kept', 'email' => 'keep@example.com', 'role' => 'staff', ...$passwordField];

        $this->putJson("/api/users/{$user->id}", $payload)->assertOk();

        $fresh = $user->fresh();
        expect($fresh->name)->toBe('Kept')
            ->and($fresh->getAuthPassword())->toBe($hash)
            ->and(Hash::check('password', $fresh->getAuthPassword()))->toBeTrue();
    })->with([
        'omitted' => [[]],
        'null' => [['password' => null]],
        'empty string' => [['password' => '']],
    ]);

    it('keeps the own email allowed', function () {
        actingAsAdmin();
        $user = User::factory()->create(['email' => 'same@example.com']);

        $this->putJson("/api/users/{$user->id}", userPayload(['email' => 'same@example.com', 'password' => null]))
            ->assertOk();
    });

    it('rejects an email used by another account, deleted ones included', function (bool $deleted) {
        actingAsAdmin();
        $user = User::factory()->create(['email' => 'mine@example.com']);
        $other = User::factory()->create(['email' => 'taken@example.com']);
        if ($deleted) {
            $other->delete();
        }

        $this->putJson("/api/users/{$user->id}", userPayload(['email' => 'taken@example.com']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        expect($user->fresh()->email)->toBe('mine@example.com');
    })->with(['active account' => false, 'soft-deleted account' => true]);

    it('validates updates', function (array $overrides, string $field) {
        actingAsAdmin();
        $user = User::factory()->create(['name' => 'Keep']);

        $this->putJson("/api/users/{$user->id}", userPayload(['email' => $user->email, ...$overrides]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        expect($user->fresh()->name)->toBe('Keep');
    })->with([
        'missing name' => [['name' => null], 'name'],
        'unknown role' => [['role' => 'owner'], 'role'],
        'password too short' => [['password' => 'short'], 'password'],
    ]);

    it('answers 409 when demoting the last admin', function () {
        $admin = actingAsAdmin();

        $this->putJson("/api/users/{$admin->id}", userPayload(['email' => $admin->email, 'role' => 'staff', 'name' => 'Changed']))
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $fresh = $admin->fresh();
        expect($fresh->isAdmin())->toBeTrue()
            ->and($fresh->name)->not->toBe('Changed');
    });

    it('counts only active admins when deciding who is the last one', function () {
        $admin = actingAsAdmin();
        User::factory()->admin()->create()->delete();

        $this->putJson("/api/users/{$admin->id}", userPayload(['email' => $admin->email, 'role' => 'staff']))
            ->assertConflict();

        expect($admin->fresh()->isAdmin())->toBeTrue();
    });

    it('lets an admin demote themselves while another admin remains', function () {
        $admin = actingAsAdmin();
        User::factory()->admin()->create();

        $this->putJson("/api/users/{$admin->id}", userPayload(['email' => $admin->email, 'role' => 'staff']))
            ->assertOk()
            ->assertJsonPath('data.role', 'staff');

        expect($admin->fresh()->isAdmin())->toBeFalse();
    });

    it('lets an admin demote another admin', function () {
        actingAsAdmin();
        $other = User::factory()->admin()->create();

        $this->putJson("/api/users/{$other->id}", userPayload(['email' => $other->email, 'role' => 'staff']))
            ->assertOk()
            ->assertJsonPath('data.role', 'staff');

        expect($other->fresh()->role)->toBe(Role::Staff);
    });

    it('lets the last admin edit their own account without demoting', function () {
        $admin = actingAsAdmin();

        $this->putJson("/api/users/{$admin->id}", userPayload(['email' => $admin->email, 'role' => 'admin', 'name' => 'Boss']))
            ->assertOk()
            ->assertJsonPath('data.name', 'Boss');

        expect($admin->fresh()->name)->toBe('Boss');
    });
});

describe('show', function () {
    it('returns one user without the password', function () {
        actingAsAdmin();
        $user = User::factory()->create(['name' => 'Staff Member']);

        $response = $this->getJson("/api/users/{$user->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', 'Staff Member')
            ->assertJsonPath('data.role', 'staff');

        expect($response->json('data'))->toHaveKeys(['id', 'name', 'email', 'role', 'created_at', 'updated_at'])
            ->not->toHaveKeys(['password', 'remember_token']);
    });

    it('answers 404 for a soft-deleted user', function () {
        actingAsAdmin();
        $user = User::factory()->create();
        $user->delete();

        $this->getJson("/api/users/{$user->id}")->assertNotFound();
        $this->putJson("/api/users/{$user->id}", userPayload())->assertNotFound();
        $this->deleteJson("/api/users/{$user->id}")->assertNotFound();
    });
});

describe('destroy', function () {
    it('soft deletes a staff account, which can no longer sign in', function () {
        actingAsAdmin();
        $user = User::factory()->create(['email' => 'leaving@example.com']);

        $this->deleteJson("/api/users/{$user->id}")->assertNoContent();

        $this->assertSoftDeleted($user);

        app('auth')->forgetGuards();
        $this->postJson('/login', ['email' => 'leaving@example.com', 'password' => 'password'])
            ->assertUnprocessable();
    });

    it('lets an admin delete another admin', function () {
        actingAsAdmin();
        $other = User::factory()->admin()->create();

        $this->deleteJson("/api/users/{$other->id}")->assertNoContent();

        $this->assertSoftDeleted($other);
    });

    it('answers 403 when an admin deletes themselves', function () {
        $admin = actingAsAdmin();
        User::factory()->admin()->create();

        $this->deleteJson("/api/users/{$admin->id}")
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $this->assertNotSoftDeleted($admin);
    });

    it('answers 403 (not 409) when the last admin deletes themselves', function () {
        $admin = actingAsAdmin();

        $this->deleteJson("/api/users/{$admin->id}")->assertForbidden();

        $this->assertNotSoftDeleted($admin);
    });

    it('answers 409 when deleting the last active admin', function () {
        // The acting admin was removed meanwhile (e.g. by a concurrent
        // request), so the target is now the only active admin.
        $actor = actingAsAdmin();
        $target = User::factory()->admin()->create();
        $actor->delete();

        $this->deleteJson("/api/users/{$target->id}")
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertNotSoftDeleted($target);
    });
});
