<?php

use App\Models\Relatie;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('every relatie tab is reachable on a phone without sideways scrolling', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $relatie = Relatie::factory()->create();

    $page = visitOnPhone("/admin/relaties/{$relatie->id}");
    $page->assertNoJavaScriptErrors();
    expect($page)->toFitViewportWidth();

    $clippedTabs = $page->script(<<<'JS'
        () => [...document.querySelectorAll('nav[aria-label="Tabs"] button')]
            .filter((el) => el.checkVisibility() && el.getBoundingClientRect().right > document.documentElement.clientWidth + 1)
            .map((el) => el.innerText)
        JS);
    expect($clippedTabs)->toBeEmpty('Tabs cut off at the right edge: '.implode(', ', $clippedTabs));

    $page->click('button[role="combobox"]')
        ->click('[role="option"]:has-text("'.__('Account').'")')
        ->assertSee(__('Linked user account'));
});

test('wider screens keep the tab row', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $relatie = Relatie::factory()->create();

    visit("/admin/relaties/{$relatie->id}")
        ->assertVisible('nav[aria-label="Tabs"]')
        ->assertMissing('button[role="combobox"]')
        ->click('nav[aria-label="Tabs"] button:has-text("'.__('Account').'")')
        ->assertSee(__('Linked user account'));
});

test('the relatie switcher stacks below the name on a phone', function () {
    $user = User::factory()->create()->assignRole('minimal');
    Relatie::factory()->count(2)->create(['user_id' => $user->id]);
    $this->actingAs($user);

    $page = visitOnPhone('/dashboard');
    $page->assertNoJavaScriptErrors();
    expect($page)->toFitViewportWidth();

    $layout = $page->script(<<<'JS'
        () => {
            const heading = document.querySelector('h2').getBoundingClientRect();
            const switcher = document.querySelector('button[role="combobox"]').getBoundingClientRect();

            return { headingBottom: heading.bottom, switcherTop: switcher.top, switcherWidth: switcher.width };
        }
        JS);

    expect($layout['switcherTop'])->toBeGreaterThanOrEqual($layout['headingBottom'])
        ->and($layout['switcherWidth'])->toBeGreaterThan(220);
});
