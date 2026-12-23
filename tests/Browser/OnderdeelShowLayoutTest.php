<?php

use App\Models\Onderdeel;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->onderdeel = Onderdeel::factory()->create([
        'naam' => 'Harmonie orkest',
        'afkorting' => 'HO',
        'beschrijving' => 'Het grote harmonieorkest van de vereniging',
        'actief' => true,
        'beheerd_in_admin' => true,
    ]);

    $this->actingAs(User::factory()->create()->assignRole('admin'));
});

test('the onderdeel header fits a phone screen', function () {
    $path = "/admin/onderdelen/{$this->onderdeel->id}";
    $page = visitOnPhone($path);

    $page->assertPathIs($path)
        ->assertNoJavaScriptErrors()
        ->assertSee('Bewerken')
        ->assertSee('Verwijderen');
    expect($page)->toFitViewportWidth();
});

test('the onderdeel header stays on one row on desktop', function () {
    $page = visit("/admin/onderdelen/{$this->onderdeel->id}");

    $offset = $page->script(<<<'JS'
        () => {
            const title = document.querySelector('h1').getBoundingClientRect();
            const button = [...document.querySelectorAll('button')]
                .find((el) => el.innerText.trim() === 'Bewerken')
                .getBoundingClientRect();

            return Math.abs((title.top + title.bottom) / 2 - (button.top + button.bottom) / 2);
        }
    JS);

    expect($page)->toFitViewportWidth();
    expect($offset)->toBeLessThan(40);
});
