<?php

namespace Tests\Fakes;

use App\Services\Google\GooglePeopleApiClient;
use Google\Service\PeopleService;
use Google\Service\PeopleService\ContactGroup;
use Google\Service\PeopleService\Person;
use Mockery;
use RuntimeException;

/**
 * In-memory Google account per workspace user. Records every write, so a
 * test can assert that a second sync changes nothing.
 */
class FakeGooglePeopleApiClient extends GooglePeopleApiClient
{
    /** @var string[] */
    public array $users = ['workspace@soli.nl'];

    /** @var array<string, array<string, Person>> */
    public array $contacts = [];

    /** @var array<string, array<string, ContactGroup>> */
    public array $groups = [];

    /** @var string[] */
    public array $writes = [];

    /** @var string[] */
    public array $reads = [];

    /** @var array<string, string> method => message */
    public array $failing = [];

    private array $services = [];

    private array $emailByService = [];

    private int $sequence = 0;

    public function __construct() {}

    public function forUser(string $email): PeopleService
    {
        if (! isset($this->services[$email])) {
            $this->services[$email] = Mockery::mock(PeopleService::class);
            $this->emailByService[spl_object_id($this->services[$email])] = $email;
            $this->contacts[$email] ??= [];
            $this->groups[$email] ??= [];
        }

        return $this->services[$email];
    }

    public function getWorkspaceUsers(): array
    {
        return $this->users;
    }

    public function seedContact(string $email, Person $person, ?string $resourceName = null): string
    {
        $this->forUser($email);
        $resourceName ??= 'people/c'.(++$this->sequence);
        $person->setResourceName($resourceName);
        $person->setEtag('etag-'.(++$this->sequence));
        $this->contacts[$email][$resourceName] = $person;

        return $resourceName;
    }

    public function seedGroup(string $email, string $name): string
    {
        $this->forUser($email);
        $group = new ContactGroup;
        $group->setResourceName('contactGroups/g'.(++$this->sequence));
        $group->setName($name);
        $group->setEtag('etag-'.(++$this->sequence));
        $this->groups[$email][$group->getResourceName()] = $group;

        return $group->getResourceName();
    }

    public function groupNamed(string $email, string $name): ?string
    {
        foreach ($this->groups[$email] ?? [] as $resourceName => $group) {
            if ($group->getName() === $name) {
                return $resourceName;
            }
        }

        return null;
    }

    /**
     * @return string[] display names of the contacts carrying the label, sorted
     */
    public function membersOf(string $email, string $groupName): array
    {
        $group = $this->groupNamed($email, $groupName);
        $members = [];

        foreach ($this->contacts[$email] ?? [] as $person) {
            if (in_array($group, $this->groupResourceNames($person), true)) {
                $name = $person->getNames()[0] ?? null;
                $members[] = trim($name?->getGivenName().' '.$name?->getFamilyName());
            }
        }

        sort($members);

        return $members;
    }

    public function createContact(PeopleService $service, Person $person): Person
    {
        $this->write('createContact');

        $this->seedContact($this->email($service), $person);

        return $person;
    }

    public function updateContact(PeopleService $service, string $resourceName, Person $person, string $etag): Person
    {
        $this->write('updateContact');
        $this->replace($this->email($service), $resourceName, $person, $etag);

        return $person;
    }

    public function deleteContact(PeopleService $service, string $resourceName): void
    {
        $this->write('deleteContact');
        unset($this->contacts[$this->email($service)][$resourceName]);
    }

    public function batchCreateContacts(PeopleService $service, array $persons): array
    {
        $this->write('batchCreateContacts');

        foreach ($persons as $person) {
            $this->seedContact($this->email($service), $person);
        }

        return array_values($persons);
    }

    public function batchUpdateContacts(PeopleService $service, array $persons): array
    {
        $this->write('batchUpdateContacts');

        foreach ($persons as $resourceName => $person) {
            $this->replace($this->email($service), $resourceName, $person, (string) $person->getEtag());
        }

        return $persons;
    }

    public function batchDeleteContacts(PeopleService $service, array $resourceNames): void
    {
        $this->write('batchDeleteContacts');

        foreach ($resourceNames as $resourceName) {
            unset($this->contacts[$this->email($service)][$resourceName]);
        }
    }

    public function getContact(PeopleService $service, string $resourceName): ?Person
    {
        $this->reads[] = 'getContact';

        return $this->contacts[$this->email($service)][$resourceName] ?? null;
    }

    public function listContacts(PeopleService $service): array
    {
        $this->reads[] = 'listContacts';

        return array_values($this->contacts[$this->email($service)]);
    }

    public function createContactGroup(PeopleService $service, string $name): ContactGroup
    {
        $this->write('createContactGroup');
        $email = $this->email($service);

        return $this->groups[$email][$this->seedGroup($email, $name)];
    }

    public function renameContactGroup(PeopleService $service, ContactGroup $group, string $name): void
    {
        $this->write('renameContactGroup');
        $this->groups[$this->email($service)][$group->getResourceName()]->setName($name);
    }

    public function listContactGroups(PeopleService $service): array
    {
        $this->reads[] = 'listContactGroups';

        return array_values($this->groups[$this->email($service)]);
    }

    public function deleteContactGroup(PeopleService $service, string $resourceName): void
    {
        $this->write('deleteContactGroup');
        $email = $this->email($service);
        unset($this->groups[$email][$resourceName]);

        foreach ($this->contacts[$email] as $person) {
            $this->dropMembership($person, $resourceName);
        }
    }

    public function modifyContactGroupMembers(PeopleService $service, string $groupResourceName, array $addResourceNames = [], array $removeResourceNames = []): void
    {
        $this->write('modifyContactGroupMembers');

        foreach ($removeResourceNames as $resourceName) {
            $this->dropMembership($this->contacts[$this->email($service)][$resourceName], $groupResourceName);
        }
    }

    private function replace(string $email, string $resourceName, Person $person, string $etag): void
    {
        $current = $this->contacts[$email][$resourceName] ?? null;

        if (! $current || $current->getEtag() !== $etag) {
            throw new RuntimeException("etag mismatch for {$resourceName}");
        }

        $this->seedContact($email, $person, $resourceName);
    }

    private function dropMembership(Person $person, string $groupResourceName): void
    {
        $person->setMemberships(array_values(array_filter(
            $person->getMemberships() ?? [],
            fn ($m) => $m->getContactGroupMembership()?->getContactGroupResourceName() !== $groupResourceName,
        )));
    }

    private function write(string $method): void
    {
        if (isset($this->failing[$method])) {
            throw new RuntimeException($this->failing[$method]);
        }

        $this->writes[] = $method;
    }

    private function email(PeopleService $service): string
    {
        return $this->emailByService[spl_object_id($service)];
    }
}
