<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/*
| PUT /api/profile and PUT /api/profile/password: a user edits their own account.
*/

describe('access', function () {
    it('rejects guests with 401', function () {
        $this->putJson('/api/profile', ['name' => 'X', 'email' => 'x@example.com'])->assertUnauthorized();
        $this->putJson('/api/profile/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertUnauthorized();
    });
});

describe('update profile', function () {
    it('lets staff update their own name and email', function () {
        $user = actingAsStaff();

        $this->putJson('/api/profile', ['name' => 'New Name', 'email' => 'new@example.com'])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.email', 'new@example.com')
            ->assertJsonPath('data.role', 'staff')
            ->assertJsonMissingPath('data.password');

        expect($user->fresh())->name->toBe('New Name')->email->toBe('new@example.com');
    });

    it('ignores role and other fields', function () {
        $user = actingAsStaff();
        $other = User::factory()->create(['name' => 'Other']);

        $this->putJson('/api/profile', [
            'name' => 'Me',
            'email' => $user->email,
            'role' => 'admin',
            'id' => $other->id,
            'password' => 'hacked-password',
        ])
            ->assertOk()
            ->assertJsonPath('data.role', 'staff');

        $fresh = $user->fresh();
        expect($fresh->isAdmin())->toBeFalse()
            ->and(Hash::check('password', $fresh->getAuthPassword()))->toBeTrue()
            ->and($other->fresh()->name)->toBe('Other');
    });

    it('keeps the own email allowed', function () {
        $user = actingAsStaff();

        $this->putJson('/api/profile', ['name' => 'Same Email', 'email' => $user->email])->assertOk();

        expect($user->fresh()->name)->toBe('Same Email');
    });

    it('rejects an email used by another account, deleted ones included', function (bool $deleted) {
        $user = actingAsStaff();
        $other = User::factory()->create(['email' => 'taken@example.com']);
        if ($deleted) {
            $other->delete();
        }

        $this->putJson('/api/profile', ['name' => 'Me', 'email' => 'taken@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        expect($user->fresh()->email)->not->toBe('taken@example.com');
    })->with(['active account' => false, 'soft-deleted account' => true]);

    it('validates input', function (array $payload, string $field) {
        $user = actingAsStaff();
        $before = $user->only(['name', 'email']);

        $this->putJson('/api/profile', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        expect($user->fresh()->only(['name', 'email']))->toBe($before);
    })->with([
        'missing name' => [['email' => 'a@example.com'], 'name'],
        'name too long' => [['name' => str_repeat('a', 256), 'email' => 'a@example.com'], 'name'],
        'missing email' => [['name' => 'A'], 'email'],
        'invalid email' => [['name' => 'A', 'email' => 'not-an-email'], 'email'],
        'email too long' => [['name' => 'A', 'email' => str_repeat('a', 250).'@example.com'], 'email'],
    ]);
});

describe('update password', function () {
    it('changes the password and keeps the user signed in', function () {
        $user = actingAsStaff();

        $this->putJson('/api/profile/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertNoContent();

        expect(Hash::check('new-password', $user->fresh()->getAuthPassword()))->toBeTrue();
        $this->assertAuthenticatedAs($user, 'web');
        $this->getJson('/api/user')->assertOk()->assertJsonPath('data.id', $user->id);
    });

    it('rejects a wrong current password on current_password', function () {
        $user = actingAsStaff();

        $this->putJson('/api/profile/password', [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password'])
            ->assertJsonMissingValidationErrors(['password']);

        expect(Hash::check('password', $user->fresh()->getAuthPassword()))->toBeTrue();
    });

    it('validates the new password', function (array $payload, string $field) {
        $user = actingAsStaff();

        $this->putJson('/api/profile/password', ['current_password' => 'password', ...$payload])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        expect(Hash::check('password', $user->fresh()->getAuthPassword()))->toBeTrue();
    })->with([
        'missing password' => [['password_confirmation' => 'new-password'], 'password'],
        'too short' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
        'not confirmed' => [['password' => 'new-password'], 'password'],
        'confirmation mismatch' => [['password' => 'new-password', 'password_confirmation' => 'other-password'], 'password'],
    ]);

    it('requires the current password', function () {
        actingAsStaff();

        $this->putJson('/api/profile/password', ['password' => 'new-password', 'password_confirmation' => 'new-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);
    });
});
