<?php

use App\Models\Relatie;
use App\Models\User;
use Database\Seeders\RelatieTypeRoleMappingSeeder;
use Database\Seeders\RelatieTypeSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(RelatieTypeSeeder::class);
    $this->seed(RelatieTypeRoleMappingSeeder::class);
    $this->withoutVite();
});

function takeoverGuardDeactivation(Relatie $relatie): array
{
    return [
        'voornaam' => $relatie->voornaam,
        'tussenvoegsel' => $relatie->tussenvoegsel,
        'achternaam' => $relatie->achternaam,
        'geboortedatum' => $relatie->geboortedatum?->format('Y-m-d'),
        'actief' => false,
    ];
}

// --- Login email ---

test('ledenadministratie cannot change an administrator login email', function () {
    $staff = User::factory()->create()->assignRole('ledenadministratie');
    $admin = User::factory()->create(['email' => 'admin-login@example.com'])->assignRole('admin');
    $relatie = Relatie::factory()->create(['user_id' => $admin->id]);
    $email = $relatie->emails()->create(['email' => 'admin-login@example.com']);

    $this->actingAs($staff)
        ->put("/admin/relaties/{$relatie->id}/emails/{$email->id}", ['email' => 'attacker@example.com'])
        ->assertForbidden();

    expect($admin->fresh()->email)->toBe('admin-login@example.com');
    expect($email->fresh()->email)->toBe('admin-login@example.com');
});

test('ledenadministratie cannot change a member login email', function () {
    $staff = User::factory()->create()->assignRole('ledenadministratie');
    $member = User::factory()->create(['email' => 'member-login@example.com'])->assignRole('minimal');
    $relatie = Relatie::factory()->create(['user_id' => $member->id]);
    $email = $relatie->emails()->create(['email' => 'member-login@example.com']);

    $this->actingAs($staff)
        ->put("/admin/relaties/{$relatie->id}/emails/{$email->id}", ['email' => 'other@example.com'])
        ->assertForbidden();

    expect($member->fresh()->email)->toBe('member-login@example.com');
});

test('ledenadministratie can still edit, add and delete other emails of a linked relatie', function () {
    $staff = User::factory()->create()->assignRole('ledenadministratie');
    $admin = User::factory()->create(['email' => 'admin-login@example.com'])->assignRole('admin');
    $relatie = Relatie::factory()->create(['user_id' => $admin->id]);
    $relatie->emails()->create(['email' => 'admin-login@example.com']);
    $other = $relatie->emails()->create(['email' => 'second@example.com']);

    $this->actingAs($staff)
        ->put("/admin/relaties/{$relatie->id}/emails/{$other->id}", ['email' => 'changed@example.com'])
        ->assertRedirect();
    expect($other->fresh()->email)->toBe('changed@example.com');

    $this->actingAs($staff)
        ->post("/admin/relaties/{$relatie->id}/emails", ['email' => 'third@example.com'])
        ->assertRedirect();

    $this->actingAs($staff)
        ->delete("/admin/relaties/{$relatie->id}/emails/{$other->id}")
        ->assertRedirect();
    $this->assertDatabaseMissing('soli_emails', ['id' => $other->id]);

    expect($admin->fresh()->email)->toBe('admin-login@example.com');
});

test('ledenadministratie cannot use the account email route', function () {
    $staff = User::factory()->create()->assignRole('ledenadministratie');
    $admin = User::factory()->create(['email' => 'admin-login@example.com'])->assignRole('admin');
    $relatie = Relatie::factory()->create(['user_id' => $admin->id]);
    $relatie->emails()->create(['email' => 'admin-login@example.com']);
    $relatie->emails()->create(['email' => 'attacker@example.com']);

    $this->actingAs($staff)
        ->put("/admin/relaties/{$relatie->id}/account", ['email' => 'attacker@example.com'])
        ->assertForbidden();

    expect($admin->fresh()->email)->toBe('admin-login@example.com');
});

// --- Deactivation ---

test('deactivating the relatie of the last admin keeps the account', function () {
    $staff = User::factory()->create()->assignRole('ledenadministratie');
    $admin = User::factory()->create()->assignRole('admin');
    $relatie = Relatie::factory()->create(['user_id' => $admin->id, 'actief' => true]);

    $this->actingAs($staff)
        ->put("/admin/relaties/{$relatie->id}", takeoverGuardDeactivation($relatie))
        ->assertRedirect();

    expect($relatie->fresh()->actief)->toBeFalse();
    expect($relatie->fresh()->user_id)->toBeNull();
    expect(User::find($admin->id))->not->toBeNull();
    expect(User::role('admin')->count())->toBe(1);
});

test('deactivating a relatie keeps a ledenadministratie account', function () {
    $actor = User::factory()->create()->assignRole('admin');
    $staff = User::factory()->create()->assignRole('ledenadministratie');
    $relatie = Relatie::factory()->create(['user_id' => $staff->id, 'actief' => true]);

    $this->actingAs($actor)
        ->put("/admin/relaties/{$relatie->id}", takeoverGuardDeactivation($relatie))
        ->assertRedirect();

    expect(User::find($staff->id)?->hasRole('ledenadministratie'))->toBeTrue();
});

test('deactivating one relatie keeps an account shared with another relatie', function () {
    $staff = User::factory()->create()->assignRole('ledenadministratie');
    $member = User::factory()->create()->assignRole('minimal');
    $relatie = Relatie::factory()->create(['user_id' => $member->id, 'actief' => true]);
    $sibling = Relatie::factory()->create(['user_id' => $member->id, 'actief' => true]);

    $this->actingAs($staff)
        ->put("/admin/relaties/{$relatie->id}", takeoverGuardDeactivation($relatie))
        ->assertRedirect();

    expect(User::find($member->id))->not->toBeNull();
    expect($sibling->fresh()->user_id)->toBe($member->id);
    expect($relatie->fresh()->user_id)->toBeNull();
});

test('deactivating your own relatie keeps your account', function () {
    $staff = User::factory()->create()->givePermissionTo('relaties.view', 'relaties.view.all', 'relaties.edit');
    $relatie = Relatie::factory()->create(['user_id' => $staff->id, 'actief' => true]);

    $this->actingAs($staff)
        ->put("/admin/relaties/{$relatie->id}", takeoverGuardDeactivation($relatie))
        ->assertRedirect();

    expect(User::find($staff->id))->not->toBeNull();
});

test('deactivating an ordinary member relatie still deletes the account', function () {
    $staff = User::factory()->create()->assignRole('ledenadministratie');
    $member = User::factory()->create()->assignRole('minimal');
    $relatie = Relatie::factory()->create(['user_id' => $member->id, 'actief' => true]);

    $this->actingAs($staff)
        ->put("/admin/relaties/{$relatie->id}", takeoverGuardDeactivation($relatie))
        ->assertRedirect()
        ->assertSessionHas('success', __('Relation updated.'));

    expect(User::find($member->id))->toBeNull();
    expect($relatie->fresh()->user_id)->toBeNull();
});
