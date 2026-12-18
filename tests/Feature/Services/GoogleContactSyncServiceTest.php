<?php

use App\Models\GoogleContactGroup;
use App\Models\GoogleContactSync;
use App\Models\GoogleContactSyncLog;
use App\Models\GoogleContactTypeGroup;
use App\Models\JobStatus;
use App\Models\Onderdeel;
use App\Models\Relatie;
use App\Models\RelatieType;
use App\Services\Google\GoogleContactSyncService;
use App\Services\Google\GooglePeopleApiClient;
use Google\Service\PeopleService\EmailAddress;
use Google\Service\PeopleService\Name;
use Google\Service\PeopleService\Person;
use Illuminate\Support\Facades\Cache;
use Tests\Fakes\FakeGooglePeopleApiClient;

beforeEach(function () {
    $this->google = new FakeGooglePeopleApiClient;
    $this->app->instance(GooglePeopleApiClient::class, $this->google);
    $this->account = 'workspace@soli.nl';
    $this->sync = fn () => app(GoogleContactSyncService::class)->syncForUser($this->account);
});

function relatieWithEmail(string $voornaam, string $achternaam, string $email, array $attributes = []): Relatie
{
    $relatie = Relatie::factory()->create($attributes + ['voornaam' => $voornaam, 'tussenvoegsel' => null, 'achternaam' => $achternaam]);
    $relatie->emails()->create(['email' => $email]);

    return $relatie;
}

function ownContact(string $voornaam, string $achternaam, string $email): Person
{
    $name = new Name;
    $name->setGivenName($voornaam);
    $name->setFamilyName($achternaam);
    $address = new EmailAddress;
    $address->setValue($email);

    $person = new Person;
    $person->setNames([$name]);
    $person->setEmailAddresses([$address]);

    return $person;
}

function contactpersoonSetup(): array
{
    $type = RelatieType::factory()->create(['naam' => 'contactpersoon']);
    $jeroen = relatieWithEmail('Jeroen', 'Miessen', 'jeroen@example.com');
    $jeroen->types()->attach($type->id, ['van' => now()->subYear()->toDateString(), 'email' => 'funband@soli.nl']);

    return [$type, $jeroen];
}

// --- idempotency ---

test('a second sync writes nothing to Google', function () {
    $orkest = Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    [, $jeroen] = contactpersoonSetup();
    $jeroen->onderdelen()->attach($orkest->id, ['van' => now()->subYear()->toDateString()]);
    relatieWithEmail('Freek', 'Bot', 'freek@example.com');

    $first = ($this->sync)();
    expect($first['created'])->toBe(3);

    $this->google->writes = [];
    $second = ($this->sync)();

    expect($this->google->writes)->toBeEmpty()
        ->and($second['created'])->toBe(0)
        ->and($second['updated'])->toBe(0)
        ->and($second['deleted'])->toBe(0)
        ->and($second['skipped'])->toBe(3)
        ->and($second['errors'])->toBeEmpty();
});

test('a second single-relatie sync writes nothing to Google', function () {
    [, $jeroen] = contactpersoonSetup();
    $jeroen->load(['emails', 'onderdelen', 'types']);
    $service = app(GoogleContactSyncService::class);

    expect($service->syncRelatieForUser($jeroen, $this->account)['created'])->toBe(2);

    $this->google->writes = [];
    $second = $service->syncRelatieForUser($jeroen, $this->account);

    expect($this->google->writes)->toBeEmpty()
        ->and($second['skipped'])->toBe(2);
});

test('a single-relatie sync of an unchanged relatie does not call Google at all', function (bool $fullSyncFirst) {
    $orkest = Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    [, $jeroen] = contactpersoonSetup();
    $jeroen->onderdelen()->attach($orkest->id, ['van' => now()->subYear()->toDateString()]);
    $jeroen->load(['emails', 'onderdelen', 'types']);
    $service = app(GoogleContactSyncService::class);

    $fullSyncFirst ? ($this->sync)() : $service->syncRelatieForUser($jeroen, $this->account);

    $this->google->writes = [];
    $this->google->reads = [];
    $jeroen->update(['geboortedatum' => '1990-01-01']);
    $stats = $service->syncRelatieForUser($jeroen->fresh(['emails', 'onderdelen', 'types']), $this->account);

    expect($stats['skipped'])->toBe(2)
        ->and($this->google->writes)->toBeEmpty()
        ->and($this->google->reads)->toBeEmpty();
})->with(['after a full sync' => true, 'after a single-relatie sync' => false]);

test('a single-relatie sync writes a change to Google', function () {
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    ($this->sync)();

    $jan->update(['achternaam' => 'Pietersen']);
    $stats = app(GoogleContactSyncService::class)->syncRelatieForUser($jan->fresh(['emails', 'onderdelen', 'types']), $this->account);

    expect($stats['updated'])->toBe(1)
        ->and(array_values($this->google->contacts[$this->account])[0]->getNames()[0]->getFamilyName())->toBe('Pietersen');
});

test('a single-relatie sync creates a label that does not exist yet', function () {
    ($this->sync)();
    $orkest = Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    $jan->onderdelen()->attach($orkest->id, ['van' => now()->subYear()->toDateString()]);

    app(GoogleContactSyncService::class)->syncRelatieForUser($jan->load(['emails', 'onderdelen', 'types']), $this->account);

    expect($this->google->membersOf($this->account, 'Soli - Harmonie'))->toBe(['Jan Jansen']);
});

test('a full sync after a single-relatie sync writes nothing', function () {
    $orkest = Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    [, $jeroen] = contactpersoonSetup();
    $jeroen->onderdelen()->attach($orkest->id, ['van' => now()->subYear()->toDateString()]);
    $jeroen->load(['emails', 'onderdelen', 'types']);

    app(GoogleContactSyncService::class)->syncRelatieForUser($jeroen, $this->account);

    $this->google->writes = [];
    ($this->sync)();

    expect($this->google->writes)->toBeEmpty();
});

// --- contacts follow the administration ---

test('contacts are created with name, emails and labels', function () {
    $orkest = Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com', ['tussenvoegsel' => 'van']);
    $jan->onderdelen()->attach($orkest->id, ['van' => now()->subYear()->toDateString()]);

    ($this->sync)();

    expect($this->google->membersOf($this->account, 'Soli - Harmonie'))->toBe(['Jan van Jansen']);
    $this->assertDatabaseHas('soli_google_contact_syncs', [
        'relatie_id' => $jan->id,
        'relatie_type_id' => null,
        'google_user_email' => $this->account,
    ]);
});

test('a type with a functional email puts only the split contact in that label', function () {
    contactpersoonSetup();

    ($this->sync)();

    expect($this->google->membersOf($this->account, 'Soli - Contactpersoon'))->toBe(['Jeroen Miessen (Contactpersoon)']);
});

test('a type without a functional email labels the main contact', function () {
    $type = RelatieType::factory()->create(['naam' => 'dirigent']);
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    $jan->types()->attach($type->id, ['van' => now()->subYear()->toDateString()]);

    ($this->sync)();

    expect($this->google->membersOf($this->account, 'Soli - Dirigent'))->toBe(['Jan Jansen']);
});

test('an expired type assignment gives no label and no split contact', function () {
    $type = RelatieType::factory()->create(['naam' => 'contactpersoon']);
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    $jan->types()->attach($type->id, [
        'van' => now()->subYears(2)->toDateString(),
        'tot' => now()->subDay()->toDateString(),
        'email' => 'funband@soli.nl',
    ]);

    ($this->sync)();

    expect($this->google->membersOf($this->account, 'Soli - Contactpersoon'))->toBeEmpty()
        ->and($this->google->contacts[$this->account])->toHaveCount(1);
});

test('adding a functional email moves the label from the main to the split contact', function () {
    $type = RelatieType::factory()->create(['naam' => 'contactpersoon']);
    $jeroen = relatieWithEmail('Jeroen', 'Miessen', 'jeroen@example.com');
    $jeroen->types()->attach($type->id, ['van' => now()->subYear()->toDateString()]);
    ($this->sync)();
    expect($this->google->membersOf($this->account, 'Soli - Contactpersoon'))->toBe(['Jeroen Miessen']);

    $jeroen->types()->updateExistingPivot($type->id, ['email' => 'funband@soli.nl']);
    $stats = ($this->sync)();

    expect($this->google->membersOf($this->account, 'Soli - Contactpersoon'))->toBe(['Jeroen Miessen (Contactpersoon)'])
        ->and($stats['updated'])->toBe(1)
        ->and($stats['created'])->toBe(1);
});

test('removing the functional email deletes the split contact', function () {
    [$type, $jeroen] = contactpersoonSetup();
    ($this->sync)();

    $jeroen->types()->updateExistingPivot($type->id, ['email' => null]);
    $stats = ($this->sync)();

    expect($stats['deleted'])->toBe(1)
        ->and($this->google->membersOf($this->account, 'Soli - Contactpersoon'))->toBe(['Jeroen Miessen'])
        ->and(GoogleContactSync::whereNotNull('relatie_type_id')->count())->toBe(0);
});

test('a deactivated relatie loses all its contacts', function () {
    [, $jeroen] = contactpersoonSetup();
    ($this->sync)();

    $jeroen->update(['actief' => false]);
    $stats = ($this->sync)();

    expect($stats['deleted'])->toBe(2)
        ->and($this->google->contacts[$this->account])->toBeEmpty()
        ->and(GoogleContactSync::count())->toBe(0);
});

test('a changed name or email is written to Google', function () {
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    ($this->sync)();

    $jan->update(['achternaam' => 'Pietersen']);
    $jan->emails()->first()->update(['email' => 'jan@soli.nl']);
    $stats = ($this->sync)();

    $contact = array_values($this->google->contacts[$this->account])[0];
    expect($stats['updated'])->toBe(1)
        ->and($contact->getNames()[0]->getFamilyName())->toBe('Pietersen')
        ->and($contact->getEmailAddresses()[0]->getValue())->toBe('jan@soli.nl');
});

// --- drift in Google is repaired ---

test('a contact edited by hand in Google is put back', function () {
    relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    ($this->sync)();

    $contact = array_values($this->google->contacts[$this->account])[0];
    $contact->getNames()[0]->setGivenName('Johannes');

    $stats = ($this->sync)();

    expect($stats['updated'])->toBe(1)
        ->and(array_values($this->google->contacts[$this->account])[0]->getNames()[0]->getGivenName())->toBe('Jan');
});

test('a label removed from a contact by hand is put back', function () {
    $orkest = Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    $jan->onderdelen()->attach($orkest->id, ['van' => now()->subYear()->toDateString()]);
    ($this->sync)();

    $contact = array_values($this->google->contacts[$this->account])[0];
    $contact->setMemberships([]);
    $this->google->addGroupMemberships($contact, [GooglePeopleApiClient::MY_CONTACTS]);

    ($this->sync)();

    expect($this->google->membersOf($this->account, 'Soli - Harmonie'))->toBe(['Jan Jansen']);
});

test('a main contact left in a split label is taken out, as in the reported accounts', function () {
    contactpersoonSetup();
    ($this->sync)();

    $label = $this->google->groupNamed($this->account, 'Soli - Contactpersoon');
    $main = GoogleContactSync::whereNull('relatie_type_id')->first();
    $this->google->addGroupMemberships($this->google->contacts[$this->account][$main->google_resource_name], [$label]);

    ($this->sync)();

    expect($this->google->membersOf($this->account, 'Soli - Contactpersoon'))->toBe(['Jeroen Miessen (Contactpersoon)']);
});

test('a contact deleted in Google is created again', function () {
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    ($this->sync)();
    $this->google->contacts[$this->account] = [];

    $stats = ($this->sync)();

    expect($stats['created'])->toBe(1)
        ->and($this->google->contacts[$this->account])->toHaveCount(1)
        ->and(GoogleContactSync::where('relatie_id', $jan->id)->count())->toBe(1);
});

test('drift is left to the full sync: the single-relatie sync skips on the hash, the full sync repairs', function () {
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    $jan->load(['emails', 'onderdelen', 'types']);
    $service = app(GoogleContactSyncService::class);
    $service->syncRelatieForUser($jan, $this->account);

    array_values($this->google->contacts[$this->account])[0]->getNames()[0]->setGivenName('Johannes');

    expect($service->syncRelatieForUser($jan, $this->account)['skipped'])->toBe(1);
    expect(($this->sync)()['updated'])->toBe(1)
        ->and(array_values($this->google->contacts[$this->account])[0]->getNames()[0]->getGivenName())->toBe('Jan');
});

test('orphaned contacts carrying our tag are deleted', function () {
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    ($this->sync)();

    $orphan = $this->google->seedContact($this->account, $this->google->buildPerson($jan->load('emails')));
    $stats = ($this->sync)();

    expect($stats['deleted'])->toBe(1)
        ->and($this->google->contacts[$this->account])->toHaveCount(1)
        ->and($this->google->contacts[$this->account])->not->toHaveKey($orphan);
});

// --- the user's own data ---

test('a user\'s own contact is never changed or deleted', function () {
    relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    $own = $this->google->seedContact($this->account, ownContact('Tante', 'Truus', 'truus@example.com'));

    ($this->sync)();
    ($this->sync)();

    expect($this->google->contacts[$this->account])->toHaveKey($own)
        ->and($this->google->contacts[$this->account][$own]->getNames()[0]->getGivenName())->toBe('Tante');
});

test('a user\'s own contact is taken out of our labels but kept', function () {
    Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    ($this->sync)();

    $label = $this->google->groupNamed($this->account, 'Soli - Harmonie');
    $ownLabel = $this->google->seedGroup($this->account, 'Familie');
    $person = ownContact('Tante', 'Truus', 'truus@example.com');
    $this->google->addGroupMemberships($person, [$label, $ownLabel]);
    $own = $this->google->seedContact($this->account, $person);

    ($this->sync)();

    expect($this->google->membersOf($this->account, 'Soli - Harmonie'))->toBeEmpty()
        ->and($this->google->membersOf($this->account, 'Familie'))->toBe(['Tante Truus'])
        ->and($this->google->contacts[$this->account])->toHaveKey($own);
});

test('a user\'s own label and star on one of our contacts survive an update', function () {
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    ($this->sync)();

    $ownLabel = $this->google->seedGroup($this->account, 'Familie');
    $contact = array_values($this->google->contacts[$this->account])[0];
    $this->google->addGroupMemberships($contact, [$ownLabel, 'contactGroups/starred']);

    $this->google->writes = [];
    ($this->sync)();
    expect($this->google->writes)->toBeEmpty();

    $jan->update(['achternaam' => 'Pietersen']);
    ($this->sync)();

    $groups = $this->google->groupResourceNames(array_values($this->google->contacts[$this->account])[0]);
    expect($groups)->toContain($ownLabel)->toContain('contactGroups/starred');
});

// --- labels are owned by the administration ---

test('labels exist for active muziekgroepen and all relatie types only', function () {
    Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    Onderdeel::factory()->create(['type' => 'commissie', 'naam' => 'Feestcommissie']);
    RelatieType::factory()->create(['naam' => 'dirigent']);

    ($this->sync)();

    expect($this->google->groupNamed($this->account, 'Soli - Harmonie'))->not->toBeNull()
        ->and($this->google->groupNamed($this->account, 'Soli - Dirigent'))->not->toBeNull()
        ->and($this->google->groupNamed($this->account, 'Soli - Feestcommissie'))->toBeNull()
        ->and(GoogleContactGroup::count())->toBe(1);
});

test('a label deleted in Google is created again and filled', function () {
    $orkest = Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    $jan->onderdelen()->attach($orkest->id, ['van' => now()->subYear()->toDateString()]);
    ($this->sync)();

    $this->google->deleteContactGroup($this->google->forUser($this->account), $this->google->groupNamed($this->account, 'Soli - Harmonie'));
    ($this->sync)();

    expect($this->google->membersOf($this->account, 'Soli - Harmonie'))->toBe(['Jan Jansen'])
        ->and(GoogleContactGroup::first()->google_resource_name)->toBe($this->google->groupNamed($this->account, 'Soli - Harmonie'));
});

test('a renamed onderdeel renames its label and keeps the members', function () {
    $orkest = Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    $jan->onderdelen()->attach($orkest->id, ['van' => now()->subYear()->toDateString()]);
    ($this->sync)();

    $orkest->update(['naam' => 'Harmonieorkest']);
    ($this->sync)();

    expect($this->google->groupNamed($this->account, 'Soli - Harmonie'))->toBeNull()
        ->and($this->google->membersOf($this->account, 'Soli - Harmonieorkest'))->toBe(['Jan Jansen']);
});

test('a label renamed by hand in Google gets its name back', function () {
    Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    ($this->sync)();

    $resourceName = $this->google->groupNamed($this->account, 'Soli - Harmonie');
    $this->google->groups[$this->account][$resourceName]->setName('Mijn orkest');
    ($this->sync)();

    expect($this->google->groups[$this->account][$resourceName]->getName())->toBe('Soli - Harmonie');
});

test('a Soli label the administration does not know is deleted, other labels stay', function () {
    $this->google->seedGroup($this->account, 'Soli - Oud Ensemble');
    $this->google->seedGroup($this->account, 'Familie');

    ($this->sync)();

    expect($this->google->groupNamed($this->account, 'Soli - Oud Ensemble'))->toBeNull()
        ->and($this->google->groupNamed($this->account, 'Familie'))->not->toBeNull();
});

test('the label of a deactivated onderdeel and of a removed type is deleted', function () {
    $orkest = Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    $type = RelatieType::factory()->create(['naam' => 'dirigent']);
    ($this->sync)();

    $orkest->update(['actief' => false]);
    $type->delete();
    ($this->sync)();

    expect($this->google->groupNamed($this->account, 'Soli - Harmonie'))->toBeNull()
        ->and($this->google->groupNamed($this->account, 'Soli - Dirigent'))->toBeNull()
        ->and(GoogleContactGroup::count())->toBe(0)
        ->and(GoogleContactTypeGroup::where('relatie_type_id', $type->id)->count())->toBe(0);
});

test('an existing label with the right name is adopted instead of duplicated', function () {
    Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    $existing = $this->google->seedGroup($this->account, 'Soli - Harmonie');

    ($this->sync)();

    expect(GoogleContactGroup::first()->google_resource_name)->toBe($existing)
        ->and(collect($this->google->groups[$this->account])->filter(fn ($g) => $g->getName() === 'Soli - Harmonie'))->toHaveCount(1);
});

test('a label that cannot be renamed stays in use', function () {
    $orkest = Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    $jan->onderdelen()->attach($orkest->id, ['van' => now()->subYear()->toDateString()]);
    ($this->sync)();

    $orkest->update(['naam' => 'Harmonieorkest']);
    $this->google->failing['renameContactGroup'] = 'quota';
    $stats = ($this->sync)();

    expect($stats['errors'])->toHaveCount(1)
        ->and($this->google->membersOf($this->account, 'Soli - Harmonie'))->toBe(['Jan Jansen']);
});

// --- dry run ---

test('a dry run reports the work and writes nothing', function () {
    Onderdeel::factory()->create(['type' => 'muziekgroep', 'naam' => 'Harmonie']);
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    relatieWithEmail('Piet', 'Pietersen', 'piet@example.com');
    $this->google->seedContact($this->account, $this->google->buildPerson($jan->load('emails')), 'people/orphan');
    $this->google->seedGroup($this->account, 'Soli - Oud Ensemble');

    $lines = [];
    $stats = app(GoogleContactSyncService::class)
        ->withOutput(function (string $line) use (&$lines) {
            $lines[] = $line;
        })
        ->syncForUser($this->account, dryRun: true);
    $output = implode("\n", $lines);

    expect($this->google->writes)->toBeEmpty()
        ->and(GoogleContactSync::count())->toBe(0)
        ->and(GoogleContactGroup::count())->toBe(0)
        ->and($stats['created'])->toBe(2)
        ->and($stats['deleted'])->toBe(1)
        ->and($output)->toContain('Would delete 1 orphaned contacts')
        ->and($output)->toContain('people/orphan')
        ->and($output)->toContain("Creating label 'Soli - Harmonie'")
        ->and($output)->toContain("Would delete label 'Soli - Oud Ensemble'");
});

// --- failures ---

test('a failed batch is counted, reported and retried by the next sync', function (string $method, Closure $change) {
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    if ($method !== 'batchCreateContacts') {
        ($this->sync)();
    }
    $change($jan);

    $this->google->failing[$method] = 'Quota exceeded';
    $failed = ($this->sync)();

    expect($failed['failed'])->toBe(1)
        ->and($failed['errors'][0])->toContain('Quota exceeded');

    $this->google->failing = [];
    $retried = ($this->sync)();

    expect($retried['failed'])->toBe(0)
        ->and($retried['created'] + $retried['updated'] + $retried['deleted'])->toBe(1);
})->with([
    'create' => ['batchCreateContacts', fn ($jan) => null],
    'update' => ['batchUpdateContacts', fn ($jan) => $jan->update(['achternaam' => 'Pietersen'])],
    'delete' => ['batchDeleteContacts', fn ($jan) => $jan->update(['actief' => false])],
]);

// --- syncAll ---

test('syncAll syncs every workspace account and logs a completed run', function () {
    relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    $this->google->users = ['user1@soli.nl', 'user2@soli.nl'];

    $summary = app(GoogleContactSyncService::class)->syncAll();

    expect($summary['users'])->toBe(2)
        ->and($summary['created'])->toBe(1)
        ->and($this->google->contacts['user1@soli.nl'])->toHaveCount(1)
        ->and($this->google->contacts['user2@soli.nl'])->toHaveCount(1);
    $this->assertDatabaseHas('soli_google_contact_sync_logs', ['type' => 'full', 'status' => 'completed', 'contacts_created' => 1]);
    expect(JobStatus::where('name', 'google-contacts-sync')->first()->status)->toBe('completed');
});

test('syncAll reports completed_with_errors when a batch fails', function () {
    relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    $this->google->users = ['user1@soli.nl', 'user2@soli.nl'];
    $this->google->failing['batchCreateContacts'] = 'Quota exceeded';

    $summary = app(GoogleContactSyncService::class)->syncAll();

    expect($summary['failed'])->toBe(1)
        ->and($summary['errors'])->toHaveCount(2);

    $log = GoogleContactSyncLog::latest('id')->first();
    expect($log->status)->toBe('completed_with_errors')
        ->and($log->error_message)->toContain('user1@soli.nl')->toContain('user2@soli.nl');

    $jobStatus = JobStatus::where('name', 'google-contacts-sync')->first();
    expect($jobStatus->status)->toBe('completed_with_errors')
        ->and($jobStatus->last_error)->toContain('Quota exceeded');
});

test('JobStatus markCompletedWithErrors stores error and sets status', function () {
    $job = JobStatus::markRunning('test-job', 'Test Job');

    $job->markCompletedWithErrors('Something went wrong', ['processed' => 10, 'failed' => 2]);

    $job->refresh();
    expect($job->status)->toBe('completed_with_errors')
        ->and($job->last_error)->toBe('Something went wrong')
        ->and($job->last_completed_at)->not->toBeNull()
        ->and($job->metadata)->toEqual(['processed' => 10, 'failed' => 2]);
});

test('JobStatus markCompleted clears previous errors', function () {
    JobStatus::markRunning('test-job', 'Test Job')->markCompletedWithErrors('Previous error');

    $job = JobStatus::markRunning('test-job', 'Test Job');
    $job->markCompleted(['processed' => 10]);

    $job->refresh();
    expect($job->status)->toBe('completed')
        ->and($job->last_error)->toBeNull();
});

// --- per-account lock ---

test('a sync skips an account another sync holds the lock for', function () {
    config(['services.google.contacts_sync_lock_wait' => 0]);
    $jan = relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    Cache::lock('google-contacts-sync:'.$this->account, 60)->get();
    $service = app(GoogleContactSyncService::class);

    $full = $service->syncForUser($this->account);
    $single = $service->syncRelatieForUser($jan, $this->account);

    expect($full['errors'][0])->toContain('another sync is still running')
        ->and($single['errors'])->toHaveCount(1)
        ->and($this->google->writes)->toBeEmpty();
});

test('a dry run ignores the account lock', function () {
    config(['services.google.contacts_sync_lock_wait' => 0]);
    relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    Cache::lock('google-contacts-sync:'.$this->account, 60)->get();

    $stats = app(GoogleContactSyncService::class)->syncForUser($this->account, dryRun: true);

    expect($stats['created'])->toBe(1)
        ->and($stats['errors'])->toBeEmpty();
});

test('the account lock is released after a sync, also when it throws', function () {
    ($this->sync)();
    expect(Cache::lock('google-contacts-sync:'.$this->account, 60)->get())->toBeTrue();
    Cache::lock('google-contacts-sync:'.$this->account)->forceRelease();

    $broken = Mockery::mock(GooglePeopleApiClient::class);
    $broken->shouldReceive('forUser')->andThrow(new RuntimeException('API down'));
    $this->app->instance(GooglePeopleApiClient::class, $broken);

    expect(fn () => app(GoogleContactSyncService::class)->syncForUser($this->account))->toThrow(RuntimeException::class);
    expect(Cache::lock('google-contacts-sync:'.$this->account, 60)->get())->toBeTrue();
});

test('syncAll still syncs the other accounts when one is locked', function () {
    config(['services.google.contacts_sync_lock_wait' => 0]);
    relatieWithEmail('Jan', 'Jansen', 'jan@example.com');
    $this->google->users = ['locked@soli.nl', $this->account];
    Cache::lock('google-contacts-sync:locked@soli.nl', 60)->get();

    app(GoogleContactSyncService::class)->syncAll();

    $this->assertDatabaseHas('soli_google_contact_syncs', ['google_user_email' => $this->account]);
    $this->assertDatabaseMissing('soli_google_contact_syncs', ['google_user_email' => 'locked@soli.nl']);
    expect(GoogleContactSyncLog::latest('id')->first()->status)->toBe('completed_with_errors');
});
