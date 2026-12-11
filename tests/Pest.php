<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
| Shared helpers. They sign in through the session ("web") guard, which is
| exactly what Sanctum's SPA authentication checks for /api routes.
| Only the main thread edits this file; add ticket-specific helpers inside
| your own test files.
*/

function actingAsAdmin(): User
{
    $user = User::factory()->admin()->create();
    test()->actingAs($user);

    return $user;
}

function actingAsStaff(): User
{
    $user = User::factory()->staff()->create();
    test()->actingAs($user);

    return $user;
}
