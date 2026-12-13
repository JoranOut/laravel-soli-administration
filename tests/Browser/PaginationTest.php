<?php

use App\Models\Activity;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

// Creating the user logs activity too, so the 275 rows go in afterwards.
function actingAsAdminWithLocale(string $locale): void
{
    test()->actingAs(User::factory()->create(['locale' => $locale])->assignRole('admin'));

    Activity::query()->delete();
    Activity::insert(array_fill(0, 275, [
        'log_name' => 'default',
        'description' => 'updated',
        'created_at' => now(),
        'updated_at' => now(),
    ]));
}

function resultsTextOverlapsControls($page): bool
{
    return $page->script(<<<'JS'
        () => {
            const text = [...document.querySelectorAll('p')].find((p) => /\d+–\d+/.test(p.textContent));
            const nav = [...document.querySelectorAll('nav[aria-label]')].find((n) => n.checkVisibility());
            const a = text.getBoundingClientRect();
            const b = nav.getBoundingClientRect();

            return a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom;
        }
        JS);
}

test('the activity log pagination fits a phone screen', function () {
    actingAsAdminWithLocale('nl');

    $page = visitOnPhone('/admin/activity-log?page=6');

    expect($page)->toFitViewportWidth();
    $page->assertNoJavaScriptErrors()
        ->assertSee('126–150 van 275 resultaten')
        ->assertSee('Pagina 6 van 11')
        ->assertSee('Vorige')
        ->assertSee('Volgende');
    expect(resultsTextOverlapsControls($page))->toBeFalse();
});

test('the activity log pagination lists every page link on a desktop screen', function (string $locale, string $previous, string $next) {
    actingAsAdminWithLocale($locale);

    $page = visit('/admin/activity-log?page=6');

    $page->assertNoJavaScriptErrors()
        ->assertSeeLink('11')
        ->assertSee($previous)
        ->assertSee($next)
        ->assertDontSee('«')
        ->assertDontSee('»');
    expect($page)->toFitViewportWidth();
    expect(resultsTextOverlapsControls($page))->toBeFalse();
})->with([
    'nl' => ['nl', 'Vorige', 'Volgende'],
    'en' => ['en', 'Previous', 'Next'],
]);
