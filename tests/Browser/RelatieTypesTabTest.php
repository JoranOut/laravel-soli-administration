<?php

use App\Models\Onderdeel;
use App\Models\Relatie;
use App\Models\RelatieType;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->relatie = Relatie::factory()->create();
    $this->relatie->types()->attach(RelatieType::firstOrCreate(['naam' => 'bestuur'])->id, [
        'van' => '2023-09-07',
        'functie' => 'Voorzitter',
        'email' => 'voorzitter.harmonieorkest@soli.nl',
        'onderdeel_id' => Onderdeel::factory()->create(['naam' => 'Harmonie orkest'])->id,
    ]);

    $this->actingAs(User::factory()->create()->assignRole('admin'));
});

function typeRowOverflow($page): array
{
    return $page->script(<<<'JS'
        () => {
            const email = [...document.querySelectorAll('span')].find((el) => el.textContent === 'voorzitter.harmonieorkest@soli.nl');
            const row = email.closest('.rounded-md.border');
            const edge = row.getBoundingClientRect().right;

            return [...row.querySelectorAll('*')]
                .filter((el) => el.getBoundingClientRect().right > edge + 1)
                .map((el) => `${el.tagName.toLowerCase()} "${el.textContent.trim().slice(0, 40)}"`);
        }
        JS);
}

test('a type row with function, email and dates fits a phone screen', function () {
    $page = visitOnPhone("/admin/relaties/{$this->relatie->id}");
    $page->click('button[role="combobox"]')
        ->click('[role="option"]:has-text("'.__('Types').'")')
        ->assertSee('Voorzitter')
        ->assertNoJavaScriptErrors();

    expect($page)->toFitViewportWidth();
    expect(typeRowOverflow($page))->toBeEmpty();
});

test('a type row keeps its desktop layout', function () {
    $page = visit("/admin/relaties/{$this->relatie->id}")->resize(1280, 900);
    $page->click('nav[aria-label="Tabs"] button:has-text("'.__('Types').'")')
        ->assertSee('Voorzitter')
        ->assertNoJavaScriptErrors();

    expect($page)->toFitViewportWidth();
    expect(typeRowOverflow($page))->toBeEmpty();
});
