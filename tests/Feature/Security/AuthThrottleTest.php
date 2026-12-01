<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->withoutVite();
});

function postFromIp(string $ip, string $route, array $data)
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->post(route($route), $data);
}

test('login attempts on one account are limited across IP addresses', function () {
    $user = User::factory()->create();

    foreach (range(1, 10) as $i) {
        postFromIp("10.0.0.$i", 'login.store', ['email' => $user->email, 'password' => 'wrong'])
            ->assertStatus(302);
    }

    postFromIp('10.0.1.1', 'login.store', ['email' => strtoupper($user->email), 'password' => 'wrong'])
        ->assertTooManyRequests();
});

test('the per-account login limit does not reveal whether the account exists', function () {
    foreach (range(1, 10) as $i) {
        postFromIp("10.0.0.$i", 'login.store', ['email' => 'nobody@example.com', 'password' => 'wrong']);
    }

    postFromIp('10.0.1.1', 'login.store', ['email' => 'nobody@example.com', 'password' => 'wrong'])
        ->assertTooManyRequests();
});

test('reset-link requests for one address are limited across IP addresses', function () {
    Notification::fake();
    $user = User::factory()->create();

    foreach (range(1, 5) as $i) {
        postFromIp("10.0.0.$i", 'password.email', ['email' => $user->email])->assertStatus(302);
    }

    postFromIp('10.0.1.1', 'password.email', ['email' => $user->email])->assertTooManyRequests();
});

test('reset-link requests from one IP address are limited', function () {
    foreach (range(1, 5) as $i) {
        postFromIp('10.0.0.1', 'password.email', ['email' => "user$i@example.com"])->assertStatus(302);
    }

    postFromIp('10.0.0.1', 'password.email', ['email' => 'user6@example.com'])->assertTooManyRequests();
});

test('the reset-link response is the same for known, unknown and throttled addresses', function () {
    Notification::fake();
    $user = User::factory()->create();

    $known = postFromIp('10.0.0.1', 'password.email', ['email' => $user->email]);
    $throttledByBroker = postFromIp('10.0.0.2', 'password.email', ['email' => $user->email]);
    $unknown = postFromIp('10.0.0.3', 'password.email', ['email' => 'nobody@example.com']);

    Notification::assertSentToTimes($user, ResetPassword::class, 1);

    foreach ([$known, $throttledByBroker, $unknown] as $response) {
        $response->assertSessionHasNoErrors()
            ->assertSessionHas('status', __('If an account exists for this email address, we have emailed a password reset link.'));
    }
});
