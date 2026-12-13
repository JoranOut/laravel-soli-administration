<?php

use App\Models\Instrument;
use App\Models\Onderdeel;
use App\Models\Relatie;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

const HEADER_BREADCRUMB = 'header [data-slot="breadcrumb-page"]';

// Checks only the top bar, so layout problems elsewhere on a page don't fail these tests.
function expectHeaderFitsPhone(mixed $page): void
{
    $overflow = $page->script(<<<'JS'
        () => {
            const header = document.querySelector('header');
            const viewport = document.documentElement.clientWidth;
            const offenders = [...header.querySelectorAll('*')]
                .filter((el) => el.getClientRects().length > 0)
                .filter((el) => el.getBoundingClientRect().right > viewport + 1)
                .map((el) => `<${el.tagName.toLowerCase()}> "${(el.innerText || '').trim().slice(0, 40)}"`);

            return { offenders, height: header.getBoundingClientRect().height };
        }
    JS);

    expect($overflow['offenders'])->toBe([])
        ->and($overflow['height'])->toBeLessThanOrEqual(64);
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('every admin page names itself in the header on a phone', function (Closure $path, string $title) {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $path = $path();

    $page = visitOnPhone($path);

    $page->assertPathIs($path)
        ->assertNoJavaScriptErrors()
        ->assertSeeIn(HEADER_BREADCRUMB, __($title));
    expectHeaderFitsPhone($page);
})->with([
    'relaties' => [fn () => '/admin/relaties', 'Relations'],
    'relatie' => [fn () => '/admin/relaties/'.Relatie::factory()->create(['voornaam' => 'Anna', 'tussenvoegsel' => null, 'achternaam' => 'Jansen'])->id, 'Anna Jansen'],
    'new relatie' => [fn () => '/admin/relaties/create', 'New relation'],
    'onderdelen' => [fn () => '/admin/onderdelen', 'Sections'],
    'onderdeel' => [fn () => '/admin/onderdelen/'.Onderdeel::factory()->create(['naam' => 'Harmonie orkest'])->id, 'Harmonie orkest'],
    'instrumenten' => [fn () => '/admin/instrumenten', 'Instruments'],
    'instrument' => [fn () => '/admin/instrumenten/'.Instrument::factory()->create(['nummer' => 'T-042'])->id, 'T-042'],
    'instrumentsoorten' => [fn () => '/admin/instrumentsoorten', 'Instrument types'],
    'ledenverloop' => [fn () => '/admin/ledenverloop', 'Member changes'],
    'contact' => [fn () => '/contact', 'Contact'],
]);

test('a relatie with a very long name keeps the header within a phone screen', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $relatie = Relatie::factory()->create([
        'voornaam' => 'Wilhelmina Theodora Henriëtte Margaretha',
        'tussenvoegsel' => 'van der',
        'achternaam' => 'Kampen-Schoonhoven-Brederode-Oldenbarnevelt',
    ]);

    $page = visitOnPhone("/admin/relaties/{$relatie->id}");

    $page->assertNoJavaScriptErrors()
        ->assertSeeIn('header [data-slot="breadcrumb-link"]', __('Relations'))
        ->assertSeeIn(HEADER_BREADCRUMB, 'Wilhelmina');
    expectHeaderFitsPhone($page);
    expect($page)->toFitViewportWidth();
});

test('a member without a relatie sees where they are on a phone', function () {
    $this->actingAs(User::factory()->create()->assignRole('minimal'));

    $page = visitOnPhone('/admin/relaties');

    $page->assertNoJavaScriptErrors()->assertSeeIn(HEADER_BREADCRUMB, __('My data'));
    expectHeaderFitsPhone($page);
});
