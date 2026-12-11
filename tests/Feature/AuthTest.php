<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/*
| POST /login, POST /logout, GET /api/user (Sanctum SPA session).
*/

/**
 * Session id the response hands back in the session cookie.
 */
function sessionIdFrom(TestResponse $response): ?string
{
    return $response->getCookie(config('session.cookie'))?->getValue();
}

/**
 * Next request as the browser would send it: no user cached in the guard and
 * no session data kept in memory from the previous request (only what the
 * database session driver stored), the session cookie, and a same-origin
 * Referer so Sanctum treats the API call as stateful.
 */
function asBrowserWithSession(string $sessionId): TestCase
{
    app('auth')->forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');

    return test()
        ->withCredentials()
        ->withHeader('Referer', config('app.url').'/')
        ->withCookie(config('session.cookie'), $sessionId);
}

beforeEach(function () {
    RateLimiter::clear('login');
    // Persist sessions in the (in-memory) database so a later request only
    // finds the session through its cookie.
    config(['session.driver' => 'database']);
});

describe('login', function () {
    it('signs in with valid credentials and returns the user', function () {
        $user = User::factory()->admin()->create(['email' => 'admin@example.com']);

        $response = $this->postJson('/login', ['email' => 'admin@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', 'admin@example.com')
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'role', 'created_at', 'updated_at']])
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');

        $this->assertAuthenticatedAs($user, 'web');
        expect($response->getContent())->not->toContain('password');
    });

    it('keeps the session across requests through the session cookie', function () {
        $user = User::factory()->create(['email' => 'staff@example.com']);

        $login = $this->postJson('/login', ['email' => 'staff@example.com', 'password' => 'password'])->assertOk();
        $sessionId = sessionIdFrom($login);
        expect($sessionId)->not->toBeNull();

        asBrowserWithSession($sessionId)->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    });

    it('regenerates the session id to prevent session fixation', function () {
        User::factory()->create(['email' => 'staff@example.com']);
        $fixated = str_repeat('a', 40);

        $response = $this->withCredentials()
            ->withCookie(config('session.cookie'), $fixated)
            ->postJson('/login', ['email' => 'staff@example.com', 'password' => 'password'])
            ->assertOk();

        expect(sessionIdFrom($response))->not->toBeNull()->not->toBe($fixated);
    });

    it('sets the remember-me cookie only when asked', function (?bool $remember, bool $expectCookie) {
        User::factory()->create(['email' => 'staff@example.com']);
        $rememberCookie = app('auth')->guard('web')->getRecallerName();

        $payload = ['email' => 'staff@example.com', 'password' => 'password'];
        if ($remember !== null) {
            $payload['remember'] = $remember;
        }

        $response = $this->postJson('/login', $payload)->assertOk();

        $expectCookie
            ? $response->assertCookie($rememberCookie)
            : $response->assertCookieMissing($rememberCookie);
    })->with([
        'remember true' => [true, true],
        'remember false' => [false, false],
        'remember omitted' => [null, false],
    ]);

    it('rejects a wrong password with 422 on email', function () {
        User::factory()->create(['email' => 'staff@example.com']);

        $this->postJson('/login', ['email' => 'staff@example.com', 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');

        $this->assertGuest('web');
    });

    it('rejects an unknown email with the same message', function () {
        $this->postJson('/login', ['email' => 'nobody@example.com', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');

        $this->assertGuest('web');
    });

    it('rejects a soft-deleted account', function () {
        User::factory()->create(['email' => 'gone@example.com'])->delete();

        $this->postJson('/login', ['email' => 'gone@example.com', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');

        $this->assertGuest('web');
    });

    it('validates input', function (array $payload, string $field) {
        $this->postJson('/login', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        $this->assertGuest('web');
    })->with([
        'missing email' => [['password' => 'password'], 'email'],
        'invalid email' => [['email' => 'not-an-email', 'password' => 'password'], 'email'],
        'missing password' => [['email' => 'a@example.com'], 'password'],
        'password not a string' => [['email' => 'a@example.com', 'password' => ['x']], 'password'],
        'remember not boolean' => [['email' => 'a@example.com', 'password' => 'password', 'remember' => 'yes'], 'remember'],
    ]);

    it('answers 429 after 5 attempts per minute for the same email', function () {
        User::factory()->create(['email' => 'staff@example.com']);

        foreach (range(1, 5) as $attempt) {
            $this->postJson('/login', ['email' => 'staff@example.com', 'password' => 'wrong'])->assertUnprocessable();
        }

        $this->postJson('/login', ['email' => 'staff@example.com', 'password' => 'password'])
            ->assertTooManyRequests()
            ->assertJsonPath('message', 'Too Many Attempts.');

        $this->assertGuest('web');

        // Another email is counted separately.
        User::factory()->create(['email' => 'other@example.com']);
        $this->postJson('/login', ['email' => 'other@example.com', 'password' => 'password'])->assertOk();
    });
});

it('treats the current request host as stateful (same-origin SPA)', function () {
    expect(config('sanctum.stateful'))->toContain(Sanctum::$currentRequestHostPlaceholder);
});

describe('logout', function () {
    it('ends the session and answers 204', function () {
        actingAsStaff();

        $this->postJson('/logout')->assertNoContent();

        $this->assertGuest('web');

        app('auth')->forgetGuards();
        $this->getJson('/api/user')->assertUnauthorized();
    });

    it('invalidates the old session id', function () {
        User::factory()->create(['email' => 'staff@example.com']);
        $sessionId = sessionIdFrom(
            $this->postJson('/login', ['email' => 'staff@example.com', 'password' => 'password'])->assertOk()
        );

        $logout = asBrowserWithSession($sessionId)->postJson('/logout')->assertNoContent();
        expect(sessionIdFrom($logout))->not->toBe($sessionId);

        asBrowserWithSession($sessionId)->getJson('/api/user')->assertUnauthorized();
    });

    it('rejects guests with 401', function () {
        $this->postJson('/logout')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    });
});

describe('password change', function () {
    it('keeps the current browser session signed in', function () {
        $user = User::factory()->create(['email' => 'staff@example.com']);
        $sessionId = sessionIdFrom(
            $this->postJson('/login', ['email' => 'staff@example.com', 'password' => 'password'])->assertOk()
        );

        asBrowserWithSession($sessionId)->putJson('/api/profile/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertNoContent();

        asBrowserWithSession($sessionId)->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    });
});

describe('current user', function () {
    it('returns the signed-in user', function () {
        $user = actingAsStaff();

        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', $user->name)
            ->assertJsonPath('data.role', 'staff')
            ->assertJsonMissingPath('data.password');
    });

    it('rejects guests with 401', function () {
        $this->getJson('/api/user')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    });
});
