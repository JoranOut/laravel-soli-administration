<?php

use App\Models\Instrument;
use App\Models\Relatie;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->actingAs(User::factory()->create()->assignRole('admin'));
});

dataset('list pages', [
    'relaties' => fn () => ['/admin/relaties', '/admin/relaties/'.Relatie::factory()->create()->id],
    'instrumenten' => fn () => ['/admin/instrumenten', '/admin/instrumenten/'.Instrument::factory()->create()->id],
]);

test('a phone shows the rows as cards that link to the detail page', function (array $paths) {
    [$index, $detail] = $paths;

    $page = visitOnPhone($index);

    $page->assertNoJavaScriptErrors()
        ->assertVisible('[data-slot="data-table-cards"] li')
        ->assertMissing('table > thead')
        ->assertVisible('[aria-label="Sorteren op"]');
    expect($page)->toFitViewportWidth();

    $page->click("[data-slot=\"data-table-cards\"] a[href$=\"{$detail}\"]")
        ->assertPathIs($detail);
})->with('list pages');

test('a desktop keeps the table', function (array $paths) {
    $page = visit($paths[0]);

    $page->assertNoJavaScriptErrors()
        ->assertVisible('table > thead')
        ->assertMissing('[data-slot="data-table-cards"]');
})->with('list pages');

test('the phone sort select sorts the list', function () {
    Relatie::factory()->create(['achternaam' => 'Aalbers']);
    Relatie::factory()->create(['achternaam' => 'Zwart']);

    $page = visitOnPhone('/admin/relaties');

    $page->assertSeeIn('[aria-label="Sorteren op"]', 'Naam (oplopend)')
        ->click('[aria-label="Sorteren op"]')
        ->click('[role="option"]:has-text("Naam (aflopend)")')
        ->assertQueryStringHas('sort', 'achternaam')
        ->assertQueryStringHas('direction', 'desc')
        ->assertSeeIn('[data-slot="data-table-cards"] li:first-child', 'Zwart');
});
