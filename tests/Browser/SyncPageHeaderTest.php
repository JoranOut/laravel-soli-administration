<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->actingAs(User::factory()->create()->assignRole('admin'));
});

dataset('sync pages', [
    'google contacts sync' => '/admin/google-contacts-sync',
    'sad sync' => '/admin/sad-sync',
]);

test('the sync page header fits a phone screen', function (string $path) {
    $page = visitOnPhone($path);

    $page->assertPathIs($path)->assertNoJavaScriptErrors();
    expect($page)->toFitViewportWidth();
})->with('sync pages');

test('the sync button stays beside the title on desktop', function (string $path) {
    $page = visit($path)->resize(1280, 800);

    $page->assertPathIs($path)->assertNoJavaScriptErrors();

    $layout = $page->script(<<<'JS'
        () => {
            const heading = document.querySelector('h2');
            const button = [...document.querySelectorAll('button')]
                .find((b) => /full sync|volledige sync/i.test(b.textContent));
            const h = heading.getBoundingClientRect();
            const b = button.getBoundingClientRect();

            return { desktop: window.innerWidth >= 1024, beside: b.left > h.right, sameRow: b.top < h.bottom };
        }
    JS);

    expect($layout)->toBe(['desktop' => true, 'beside' => true, 'sameRow' => true]);
})->with('sync pages');
