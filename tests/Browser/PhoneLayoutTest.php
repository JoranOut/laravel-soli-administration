<?php

use App\Models\Relatie;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Relatie::factory()->count(3)->create();

    $this->actingAs(User::factory()->create()->assignRole('admin'));
});

test('the admin pages fit a phone screen', function (string $path) {
    $page = visitOnPhone($path);

    $page->assertPathIs($path)->assertNoJavaScriptErrors();
    expect($page)->toFitViewportWidth();
})->with([
    'dashboard' => '/dashboard',
    'relaties' => '/admin/relaties',
]);
