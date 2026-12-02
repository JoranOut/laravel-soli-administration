<?php

use App\Models\User;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('a user cannot change their own name or email', function () {
    $user = User::factory()->create();
    $original = $user->only(['name', 'email']);

    $this
        ->actingAs($user)
        ->patch('/settings/profile', [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ])
        ->assertStatus(405);

    expect($user->refresh()->only(['name', 'email']))->toBe($original);
});

// Self-service account deletion has been removed.
// Account deletion is now admin-only via the relatie account tab.
// See Tests\Feature\Admin\RelatieAccountTest for coverage.
