<?php

use App\Models\Relatie;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->withoutVite();
});

test('a password change needs at least 12 characters', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('user-password.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'elevenchars',
            'password_confirmation' => 'elevenchars',
        ])
        ->assertSessionHasErrors('password');

    $this->actingAs($user)
        ->from(route('user-password.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'twelve-chars',
            'password_confirmation' => 'twelve-chars',
        ])
        ->assertSessionHasNoErrors();
});

test('a password reset needs at least 12 characters', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $this->post(route('password.update'), [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'elevenchars',
            'password_confirmation' => 'elevenchars',
        ])->assertSessionHasErrors('password');

        return true;
    });
});

test('an admin-set password needs at least 12 characters', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create()->assignRole('admin');
    $relatie = Relatie::factory()->create(['user_id' => User::factory()->create()->id]);

    $this->actingAs($admin)
        ->put("/admin/relaties/{$relatie->id}/account/password", ['password' => 'elevenchars'])
        ->assertSessionHasErrors('password');
});

test('an existing shorter password still logs in', function () {
    $user = User::factory()->create(['password' => Hash::make('short123')]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'short123',
    ]);

    $this->assertAuthenticatedAs($user);
});
