<?php

use App\Models\Relatie;
use App\Models\RelatieType;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $lid = RelatieType::factory()->create(['naam' => 'lid']);
    RelatieType::factory()->create(['naam' => 'donateur']);

    Relatie::factory()->create(['voornaam' => 'Anna', 'achternaam' => 'Lidmaat'])
        ->types()->attach($lid->id, ['van' => now()->subYear()->toDateString()]);
    Relatie::factory()->create(['voornaam' => 'Bram', 'achternaam' => 'Losser']);
    Relatie::factory()->inactief()->create(['voornaam' => 'Ida', 'achternaam' => 'Vertrokken']);

    $this->actingAs(User::factory()->create()->assignRole('admin'));
});

test('on a phone the relatie list starts near the top of the page', function () {
    $page = visitOnPhone('/admin/relaties');

    $top = $page->script(<<<'JS'
        () => Math.round(document.querySelector('tbody tr').getBoundingClientRect().top)
    JS);

    expect($top)->toBeLessThan(260);
    expect($page)->toFitViewportWidth();
});

test('on a phone the type and inactive filters sit behind the filters button', function () {
    $page = visitOnPhone('/admin/relaties');

    $page->assertMissing('@relaties-show-inactive')
        ->click('@relaties-filters-toggle')
        ->assertVisible('@relaties-show-inactive');

    $page->click('@relaties-type-filter')
        ->click('Lid')
        ->assertQueryStringHas('type', 'lid')
        ->assertSee('Lidmaat')
        ->assertDontSee('Losser')
        ->assertSeeIn('@relaties-filters-toggle', '1');

    $page->click('@relaties-show-inactive')
        ->assertQueryStringHas('show_inactive', '1')
        ->assertQueryStringHas('type', 'lid')
        ->assertSeeIn('@relaties-filters-toggle', '2')
        ->assertNoJavaScriptErrors();
});

test('on a phone show inactive reveals inactive relaties', function () {
    $page = visitOnPhone('/admin/relaties');

    $page->assertDontSee('Vertrokken')
        ->click('@relaties-filters-toggle')
        ->click('@relaties-show-inactive')
        ->assertQueryStringHas('show_inactive', '1')
        ->assertSee('Vertrokken');
});
