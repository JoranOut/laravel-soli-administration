<?php

use App\Models\Onderdeel;
use App\Models\Relatie;
use App\Models\RelatieType;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('admin can view onderdelen index', function () {
    $admin = User::factory()->create()->assignRole('admin');
    Onderdeel::factory(3)->create();

    $response = $this->actingAs($admin)->get('/admin/onderdelen');

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('admin/onderdelen/index')
        ->has('onderdelen', 3)
    );
});

test('admin can create onderdeel', function () {
    $admin = User::factory()->create()->assignRole('admin');

    $response = $this->actingAs($admin)->post('/admin/onderdelen', [
        'naam' => 'Harmonie orkest',
        'type' => 'muziekgroep',
        'beschrijving' => 'Het hoofdorkest',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('soli_onderdelen', [
        'naam' => 'Harmonie orkest',
        'type' => 'muziekgroep',
    ]);
});

test('admin can view onderdeel detail', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $onderdeel = Onderdeel::factory()->create();

    $response = $this->actingAs($admin)->get("/admin/onderdelen/{$onderdeel->id}");

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('admin/onderdelen/show')
        ->has('onderdeel')
    );
});

test('admin can update onderdeel', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $onderdeel = Onderdeel::factory()->create();

    $response = $this->actingAs($admin)->put("/admin/onderdelen/{$onderdeel->id}", [
        'naam' => 'Bijgewerkt Orkest',
        'type' => 'commissie',
        'beschrijving' => 'Nieuwe beschrijving',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('soli_onderdelen', [
        'id' => $onderdeel->id,
        'naam' => 'Bijgewerkt Orkest',
        'type' => 'commissie',
    ]);
});

test('admin can delete onderdeel', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $onderdeel = Onderdeel::factory()->create();

    $response = $this->actingAs($admin)->delete("/admin/onderdelen/{$onderdeel->id}");

    $response->assertRedirect('/admin/onderdelen');
    $this->assertSoftDeleted('soli_onderdelen', ['id' => $onderdeel->id]);
});

test('member cannot access onderdelen', function () {
    $member = User::factory()->create()->assignRole('minimal');

    $response = $this->actingAs($member)->get('/admin/onderdelen');
    $response->assertForbidden();
});

test('bestuur can view onderdelen', function () {
    $bestuur = User::factory()->create()->assignRole('bestuur');
    Onderdeel::factory()->create();

    $response = $this->actingAs($bestuur)->get('/admin/onderdelen');
    $response->assertOk();
});

test('bestuur cannot create onderdelen', function () {
    $bestuur = User::factory()->create()->assignRole('bestuur');

    $response = $this->actingAs($bestuur)->post('/admin/onderdelen', [
        'naam' => 'Bestuur Orkest',
        'type' => 'commissie',
    ]);

    $response->assertForbidden();
});

test('ledenadministratie can create onderdelen', function () {
    $ledenadmin = User::factory()->create()->assignRole('ledenadministratie');

    $response = $this->actingAs($ledenadmin)->post('/admin/onderdelen', [
        'naam' => 'Ledenadmin Orkest',
        'type' => 'commissie',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('soli_onderdelen', ['naam' => 'Ledenadmin Orkest']);
});

test('admin can create onderdeel with afkorting', function () {
    $admin = User::factory()->create()->assignRole('admin');

    $response = $this->actingAs($admin)->post('/admin/onderdelen', [
        'naam' => 'Harmonie',
        'afkorting' => 'HA',
        'type' => 'muziekgroep',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('soli_onderdelen', [
        'naam' => 'Harmonie',
        'afkorting' => 'HA',
    ]);
});

test('admin can create onderdeel without afkorting', function () {
    $admin = User::factory()->create()->assignRole('admin');

    $response = $this->actingAs($admin)->post('/admin/onderdelen', [
        'naam' => 'Commissie X',
        'type' => 'commissie',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('soli_onderdelen', [
        'naam' => 'Commissie X',
        'afkorting' => null,
    ]);
});

test('admin can update onderdeel afkorting', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $onderdeel = Onderdeel::factory()->create();

    $response = $this->actingAs($admin)->put("/admin/onderdelen/{$onderdeel->id}", [
        'naam' => $onderdeel->naam,
        'afkorting' => 'KO',
        'type' => $onderdeel->type,
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('soli_onderdelen', [
        'id' => $onderdeel->id,
        'afkorting' => 'KO',
    ]);
});

test('afkorting must be unique on create', function () {
    $admin = User::factory()->create()->assignRole('admin');
    Onderdeel::factory()->create(['afkorting' => 'HA']);

    $response = $this->actingAs($admin)->post('/admin/onderdelen', [
        'naam' => 'Duplicate',
        'afkorting' => 'HA',
        'type' => 'muziekgroep',
    ]);

    $response->assertSessionHasErrors('afkorting');
});

test('updating onderdeel can keep its own afkorting', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $onderdeel = Onderdeel::factory()->create(['afkorting' => 'MO']);

    $response = $this->actingAs($admin)->put("/admin/onderdelen/{$onderdeel->id}", [
        'naam' => 'Updated Name',
        'afkorting' => 'MO',
        'type' => $onderdeel->type,
    ]);

    $response->assertRedirect();
    $response->assertSessionDoesntHaveErrors('afkorting');
    $this->assertDatabaseHas('soli_onderdelen', [
        'id' => $onderdeel->id,
        'naam' => 'Updated Name',
        'afkorting' => 'MO',
    ]);
});

test('afkorting cannot exceed 10 characters', function () {
    $admin = User::factory()->create()->assignRole('admin');

    $response = $this->actingAs($admin)->post('/admin/onderdelen', [
        'naam' => 'Long Afkorting',
        'afkorting' => 'ABCDEFGHIJK',
        'type' => 'muziekgroep',
    ]);

    $response->assertSessionHasErrors('afkorting');
});

test('onderdeel show sends the first email of each relatie', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $onderdeel = Onderdeel::factory()->create();
    $relatie = Relatie::factory()->create();
    $relatie->onderdelen()->attach($onderdeel->id, ['van' => now()->subYear()->toDateString()]);
    $relatie->emails()->create(['email' => 'jan@example.com']);
    $relatie->emails()->create(['email' => 'jan.tweede@example.com']);

    $response = $this->actingAs($admin)->get("/admin/onderdelen/{$onderdeel->id}");

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('admin/onderdelen/show')
        ->has('onderdeel.relaties', 1)
        ->where('onderdeel.relaties.0.emails', [['email' => 'jan@example.com']])
    );
});

test('onderdeel show sends only the fields the page renders', function () {
    $user = User::factory()->create()->givePermissionTo('onderdelen.view');
    $onderdeel = Onderdeel::factory()->create();
    $type = RelatieType::create(['naam' => 'dirigent']);
    $relatie = Relatie::factory()->create([
        'geboortedatum' => '1980-05-17',
        'user_id' => User::factory()->create()->id,
    ]);
    $relatie->onderdelen()->attach($onderdeel->id, [
        'van' => now()->subYear()->toDateString(),
        'functie' => 'Secretaris',
    ]);
    $relatie->types()->attach($type->id, [
        'van' => now()->subYear()->toDateString(),
        'email' => 'dirigent@example.com',
    ]);
    $relatie->emails()->create(['email' => 'jan@example.com']);

    $response = $this->actingAs($user)->get("/admin/onderdelen/{$onderdeel->id}");

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('onderdeel.relaties.0', [
            'id' => $relatie->id,
            'volledige_naam' => $relatie->volledige_naam,
            'pivot' => ['functie' => 'Secretaris'],
            'types' => [['id' => $type->id, 'naam' => 'dirigent']],
            'emails' => [['email' => 'jan@example.com']],
        ])
        ->has('onderdeel', fn ($onderdeel) => $onderdeel
            ->hasAll(['id', 'naam', 'afkorting', 'type', 'beschrijving', 'actief', 'beheerd_in_admin', 'relaties'])
        )
    );

    $body = $response->getContent();
    expect($body)->not->toContain('geboortedatum')
        ->not->toContain('1980-05-17')
        ->not->toContain('user_id')
        ->not->toContain('dirigent@example.com');
});

test('onderdeel show includes emails for relatie with accented name', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $onderdeel = Onderdeel::factory()->create();
    $relatie = Relatie::factory()->create([
        'voornaam' => 'René',
        'tussenvoegsel' => null,
        'achternaam' => 'Müller',
    ]);
    $relatie->onderdelen()->attach($onderdeel->id, ['van' => now()->subYear()->toDateString()]);
    $relatie->emails()->create(['email' => 'rene.muller@example.com']);

    $response = $this->actingAs($admin)->get("/admin/onderdelen/{$onderdeel->id}");

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('admin/onderdelen/show')
        ->has('onderdeel.relaties', 1)
        ->where('onderdeel.relaties.0.emails.0.email', 'rene.muller@example.com')
        ->where('onderdeel.relaties.0.volledige_naam', 'René Müller')
    );
});

test('guest is redirected to login', function () {
    $response = $this->get('/admin/onderdelen');
    $response->assertRedirect('/login');
});

test('onderdelen.view without relaties.view cannot open a relatie', function () {
    $role = Role::create(['name' => 'onderdeelkijker']);
    $role->givePermissionTo('onderdelen.view');

    $user = User::factory()->create()->assignRole($role);
    $onderdeel = Onderdeel::factory()->create();
    $relatie = Relatie::factory()->create();
    $onderdeel->relaties()->attach($relatie->id, ['van' => '2026-01-01']);

    // The onderdeel page lists the member name, so the name must not be a link
    $this->actingAs($user)->get("/admin/onderdelen/{$onderdeel->id}")->assertOk();
    $this->actingAs($user)->get("/admin/relaties/{$relatie->id}")->assertForbidden();
});

test('relaties.view alone does not open someone elses relatie', function () {
    $role = Role::create(['name' => 'eigenkijker']);
    $role->givePermissionTo(['onderdelen.view', 'relaties.view']);

    $user = User::factory()->create()->assignRole($role);
    $own = Relatie::factory()->create(['user_id' => $user->id]);
    $someoneElse = Relatie::factory()->create();

    // Own record is fine, anyone else's is not: this is why RelatieLink
    // checks relaties.view.all rather than relaties.view.
    $this->actingAs($user)->get("/admin/relaties/{$own->id}")->assertOk();
    $this->actingAs($user)->get("/admin/relaties/{$someoneElse->id}")->assertForbidden();
});
