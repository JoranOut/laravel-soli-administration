<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->actingAs(User::factory()->create()->assignRole('admin'));
});

test('every permission checkbox on the roles page is a full-width tap target on a phone', function () {
    $page = visitOnPhone('/admin/roles');

    $page->assertNoJavaScriptErrors();
    expect($page)->toFitViewportWidth();

    $targets = $page->script(<<<'JS'
        () => {
            const viewport = document.documentElement.clientWidth;

            return [...document.querySelectorAll('[role="checkbox"]')]
                .filter((box) => box.getClientRects().length > 0)
                .map((box) => {
                    const rect = (box.closest('label') ?? box).getBoundingClientRect();

                    return { height: rect.height, inView: rect.left >= 0 && rect.right <= viewport };
                });
        }
    JS);

    expect($targets)->not->toBeEmpty();
    foreach ($targets as $target) {
        expect($target['inView'])->toBeTrue()
            ->and($target['height'])->toBeGreaterThanOrEqual(44);
    }
});

test('a role beyond the first columns can be toggled on a phone', function () {
    $page = visitOnPhone('/admin/roles');

    $page->click('[role="combobox"]')
        ->click('[role="option"]:has-text("contactpersoon")')
        ->click('label:has-text("dashboard.view")');

    $page->script(<<<'JS'
        async () => {
            const deadline = Date.now() + 5000;
            const box = () => [...document.querySelectorAll('label')]
                .find((label) => label.textContent.trim() === 'dashboard.view')
                ?.querySelector('[role="checkbox"]');
            while (box()?.dataset.state !== 'checked' && Date.now() < deadline) {
                await new Promise((resolve) => setTimeout(resolve, 50));
            }
        }
    JS);

    expect(Role::findByName('contactpersoon')->permissions()->pluck('name')->sort()->values()->all())
        ->toBe(['contact.view', 'dashboard.view', 'ledenverloop.view', 'onderdelen.view', 'relaties.view']);
});

test('the desktop keeps the full matrix', function () {
    $page = visit('/admin/roles');

    $page->assertScript('document.querySelector("table").getClientRects().length > 0', true)
        ->assertScript('document.querySelector(\'[role="combobox"]\').getClientRects().length', 0);
});
