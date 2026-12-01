<?php

use Database\Seeders\DatabaseSeeder;
use Database\Seeders\GoogleContactSyncLogSeeder;
use Database\Seeders\OauthClientSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SampleDataSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Role;

afterEach(function () {
    Request::setTrustedHosts([]);
});

// What an operator would type on the server; without --force db:seed cancels in production.
function seedInProduction(string $seeder): int
{
    app()->detectEnvironment(fn () => 'production');

    return Artisan::call('db:seed', ['--class' => $seeder, '--force' => true]);
}

test('access tokens last an hour and refresh tokens 30 days', function () {
    $now = new DateTimeImmutable('2026-01-01 00:00:00');

    expect($now->add(Passport::tokensExpireIn()))->toEqual(new DateTimeImmutable('2026-01-01 01:00:00'))
        ->and($now->add(Passport::refreshTokensExpireIn()))->toEqual(new DateTimeImmutable('2026-01-31 00:00:00'));
});

test('expired tokens and old activity log entries are pruned daily', function () {
    $events = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn ($event) => [preg_replace('/^.*artisan.? /', '', $event->command) => $event->expression]);

    expect($events->get('passport:purge'))->toBe('0 0 * * *')
        ->and($events->get('activitylog:clean --force'))->toBe('0 0 * * *');
});

test('a forged Host header is rejected outside local and testing', function () {
    config(['app.url' => 'https://admin.soli.nl']);
    app()->detectEnvironment(fn () => 'production');

    $this->withoutVite()
        ->get('http://evil.example/forgot-password')
        ->assertBadRequest();
});

test('the APP_URL host is accepted outside local and testing', function () {
    config(['app.url' => 'https://admin.soli.nl']);
    app()->detectEnvironment(fn () => 'production');

    $this->withoutVite()
        ->get('https://admin.soli.nl/up')
        ->assertOk();
});

test('dummy-data seeders refuse to run in production', function (string $seeder) {
    expect(fn () => seedInProduction($seeder))->toThrow(RuntimeException::class, 'refuses to run in production');
})->with([
    DatabaseSeeder::class,
    OauthClientSeeder::class,
    SampleDataSeeder::class,
    GoogleContactSyncLogSeeder::class,
]);

test('the OAuth client seeder creates no clients in production', function () {
    rescue(fn () => seedInProduction(OauthClientSeeder::class), report: false);

    expect(Client::count())->toBe(0);
});

test('the roles and permissions seeder still runs in production', function () {
    expect(seedInProduction(RolesAndPermissionsSeeder::class))->toBe(0)
        ->and(Role::where('name', 'admin')->exists())->toBeTrue();
});
