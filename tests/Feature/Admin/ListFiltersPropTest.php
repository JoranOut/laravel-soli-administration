<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

// An empty PHP array serializes to [], and [].sort is Array.prototype.sort in the page.
test('the list pages send their filters as an object, also without a query string', function (string $path) {
    $admin = User::factory()->create()->assignRole('admin');

    $response = $this->actingAs($admin)->get($path);

    $response->assertOk();
    expect(json_encode($response->viewData('page')['props']['filters']))->toBe('{}');
})->with([
    'relaties' => '/admin/relaties',
    'instrumenten' => '/admin/instrumenten',
]);
