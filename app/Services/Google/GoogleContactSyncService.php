<?php

namespace App\Services\Google;

use App\Models\GoogleContactGroup;
use App\Models\GoogleContactSync;
use App\Models\GoogleContactSyncLog;
use App\Models\GoogleContactTypeGroup;
use App\Models\JobStatus;
use App\Models\Onderdeel;
use App\Models\Relatie;
use App\Models\RelatieType;
use Google\Service\Exception;
use Google\Service\PeopleService\Person;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class GoogleContactSyncService
{
    private const CONTACT_GROUP_TYPES = ['muziekgroep'];

    private const GROUP_PREFIX = 'Soli - ';

    public function __construct(
        private GooglePeopleApiClient $apiClient,
    ) {}

    private ?\Closure $output = null;

    public function withOutput(\Closure $output): self
    {
        $this->output = $output;

        return $this;
    }

    private function log(string $message): void
    {
        if ($this->output) {
            ($this->output)($message);
        }
    }

    public function syncAll(?bool $dryRun = false): array
    {
        $log = $dryRun ? null : GoogleContactSyncLog::create([
            'type' => 'full',
            'status' => 'running',
            'started_at' => now(),
        ]);

        $jobStatus = $dryRun ? null : JobStatus::markRunning('google-contacts-sync', 'Google Contacts Sync');

        try {
            $users = $this->apiClient->getWorkspaceUsers();
            $summary = ['users' => count($users), 'created' => 0, 'updated' => 0, 'deleted' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => []];

            $isFirst = true;
            foreach ($users as $email) {
                $result = $this->syncForUser($email, $dryRun);
                // Count unique relaties (each user processes the same set),
                // so only use the first user's stats as representative.
                if ($isFirst) {
                    $summary['created'] = $result['created'];
                    $summary['updated'] = $result['updated'];
                    $summary['deleted'] = $result['deleted'];
                    $summary['skipped'] = $result['skipped'];
                    $summary['failed'] = $result['failed'];
                    $isFirst = false;
                }
                // Aggregate errors across all users
                if (! empty($result['errors'])) {
                    $summary['errors'] = array_merge($summary['errors'], $result['errors']);
                }
            }

            $hasErrors = ! empty($summary['errors']);
            $logSummary = array_diff_key($summary, ['errors' => true]);

            $log?->update([
                'status' => $hasErrors ? 'completed_with_errors' : 'completed',
                'workspace_users' => $summary['users'],
                'contacts_created' => $summary['created'],
                'contacts_updated' => $summary['updated'],
                'contacts_deleted' => $summary['deleted'],
                'contacts_skipped' => $summary['skipped'],
                'contacts_failed' => $summary['failed'],
                'error_message' => $hasErrors ? implode("\n", $summary['errors']) : null,
                'completed_at' => now(),
            ]);

            if ($hasErrors) {
                $jobStatus?->markCompletedWithErrors(implode("\n", $summary['errors']), $logSummary);
            } else {
                $jobStatus?->markCompleted($logSummary);
            }

            return $summary;
        } catch (\Throwable $e) {
            $log?->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'completed_at' => now(),
            ]);

            $jobStatus?->markFailed($e->getMessage());

            throw $e;
        }
    }

    public function syncRelatie(Relatie $relatie, ?bool $dryRun = false): array
    {
        $log = $dryRun ? null : GoogleContactSyncLog::create([
            'type' => 'relatie',
            'relatie_id' => $relatie->id,
            'status' => 'running',
            'started_at' => now(),
        ]);

        $jobStatus = $dryRun ? null : JobStatus::markRunning('google-contacts-sync', 'Google Contacts Sync');

        try {
            $users = $this->apiClient->getWorkspaceUsers();
            $summary = ['users' => count($users), 'created' => 0, 'updated' => 0, 'deleted' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => []];

            $relatie->load(['emails', 'onderdelen', 'types']);

            foreach ($users as $email) {
                $result = $this->syncRelatieForUser($relatie, $email, $dryRun);
                // Use max so stats reflect the single relatie (0 or 1),
                // not multiplied by the number of workspace users.
                $summary['created'] = max($summary['created'], $result['created']);
                $summary['updated'] = max($summary['updated'], $result['updated']);
                $summary['deleted'] = max($summary['deleted'], $result['deleted']);
                $summary['skipped'] = max($summary['skipped'], $result['skipped']);
                $summary['failed'] = max($summary['failed'], $result['failed']);
                // Aggregate errors across all users
                if (! empty($result['errors'])) {
                    $summary['errors'] = array_merge($summary['errors'], $result['errors']);
                }
            }

            $hasErrors = ! empty($summary['errors']);
            $logSummary = array_diff_key($summary, ['errors' => true]);

            $log?->update([
                'status' => $hasErrors ? 'completed_with_errors' : 'completed',
                'workspace_users' => $summary['users'],
                'contacts_created' => $summary['created'],
                'contacts_updated' => $summary['updated'],
                'contacts_deleted' => $summary['deleted'],
                'contacts_skipped' => $summary['skipped'],
                'contacts_failed' => $summary['failed'],
                'error_message' => $hasErrors ? implode("\n", $summary['errors']) : null,
                'completed_at' => now(),
            ]);

            if ($hasErrors) {
                $jobStatus?->markCompletedWithErrors(implode("\n", $summary['errors']), $logSummary);
            } else {
                $jobStatus?->markCompleted($logSummary);
            }

            return $summary;
        } catch (\Throwable $e) {
            $log?->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'completed_at' => now(),
            ]);

            $jobStatus?->markFailed($e->getMessage());

            throw $e;
        }
    }

    private const BATCH_CREATE_LIMIT = 200;

    private const BATCH_UPDATE_LIMIT = 200;

    private const BATCH_DELETE_LIMIT = 500;

    // Matches the job timeout, so a lock held by a killed worker expires.
    private const USER_LOCK_TTL = 1800;

    public function syncForUser(string $googleEmail, ?bool $dryRun = false): array
    {
        return $this->withUserLock($googleEmail, $dryRun, fn () => $this->runSyncForUser($googleEmail, (bool) $dryRun));
    }

    public function syncRelatieForUser(Relatie $relatie, string $googleEmail, ?bool $dryRun = false): array
    {
        return $this->withUserLock($googleEmail, $dryRun, fn () => $this->runSyncRelatieForUser($relatie, $googleEmail, (bool) $dryRun));
    }

    /**
     * Two syncs writing to the same account at once can both create a contact
     * for one relatie, leaving a duplicate. A sync that cannot get the lock in
     * time skips the account; the next nightly run catches up.
     */
    private function withUserLock(string $googleEmail, ?bool $dryRun, \Closure $sync): array
    {
        if ($dryRun) {
            return $sync();
        }

        try {
            return Cache::lock('google-contacts-sync:'.$googleEmail, self::USER_LOCK_TTL)
                ->block(config('services.google.contacts_sync_lock_wait'), $sync);
        } catch (LockTimeoutException) {
            $message = "Skipped {$googleEmail}: another sync is still running for this account";
            $this->log($message);
            Log::warning('Google Contacts sync skipped, account locked', ['google_user' => $googleEmail]);

            return ['created' => 0, 'updated' => 0, 'deleted' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => [$message]];
        }
    }

    private function runSyncForUser(string $googleEmail, bool $dryRun): array
    {
        $stats = ['created' => 0, 'updated' => 0, 'deleted' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => []];

        $service = $this->apiClient->forUser($googleEmail);

        // 1. Make the "Soli - " labels match the active onderdelen and types
        $groups = $this->reconcileGroups($service, $googleEmail, $dryRun, $stats);

        // 2. Load all active relaties with their emails, onderdelen and types
        $relaties = Relatie::actief()
            ->with(['emails', 'onderdelen' => fn ($q) => $q->actief(), 'types'])
            ->get();

        $this->log("Processing {$relaties->count()} active relaties for {$googleEmail}");

        // 3. Load existing sync mappings for this user, keyed per contact
        //    (main contact = type key 0, split contacts = relatie_type_id)
        $allSyncs = GoogleContactSync::where('google_user_email', $googleEmail)->get();
        $existingSyncs = $allSyncs->keyBy(fn ($sync) => $sync->relatie_id.':'.($sync->relatie_type_id ?? 0));

        // 4. Fetch every contact of the account in one listing. What Google
        //    holds decides what gets written, not what an earlier run stored.
        $contactMap = [];
        foreach ($this->apiClient->listContacts($service) as $contact) {
            $contactMap[$contact->getResourceName()] = $contact;
        }
        $this->log('Fetched '.count($contactMap)." contacts from Google for {$googleEmail}");

        // 5. Compare each wanted contact with the one in Google
        $toCreate = [];
        $toUpdate = [];
        $desiredKeys = [];

        foreach ($relaties as $relatie) {
            foreach ($this->buildContactSpecs($relatie, $groups) as $spec) {
                $key = $relatie->id.':'.($spec['relatie_type_id'] ?? 0);
                $desiredKeys[$key] = true;
                $existing = $existingSyncs->get($key);
                $actual = $existing ? ($contactMap[$existing->google_resource_name] ?? null) : null;
                $person = $this->apiClient->buildPerson($relatie, $spec['groups'], $spec['suffix'], $spec['emails']);

                $hash = $this->hashContact($person, $groups['owned']);

                if ($actual && $this->isInSync($person, $actual, $groups['owned'])) {
                    if (! $dryRun && $existing->data_hash !== $hash) {
                        $existing->update(['data_hash' => $hash]);
                    }
                    $stats['skipped']++;

                    continue;
                }

                if ($actual) {
                    $this->prepareUpdate($person, $actual, $groups['owned']);
                    $toUpdate[] = ['person' => $person, 'sync' => $existing, 'hash' => $hash];
                } else {
                    $toCreate[] = ['relatie' => $relatie, 'relatie_type_id' => $spec['relatie_type_id'], 'person' => $person, 'sync' => $existing, 'hash' => $hash];
                }
            }
        }

        $this->log('Collected: '.count($toCreate).' create, '.count($toUpdate)." update, {$stats['skipped']} in sync");

        // 6. Contacts no longer wanted: deactivated relaties and split contacts
        //    whose type assignment or functional email is gone
        $toDelete = $existingSyncs->filter(fn ($sync, $key) => ! isset($desiredKeys[$key]));

        if ($dryRun) {
            $stats['created'] += count($toCreate);
            $stats['updated'] += count($toUpdate);
            $stats['deleted'] += $toDelete->count();
        } else {
            $this->executeCreates($service, $googleEmail, $toCreate, $stats);
            $this->executeUpdates($service, $googleEmail, $toUpdate, $stats);
            $this->executeDeletes($service, $googleEmail, $toDelete, $stats);
        }

        // 7. Contacts tagged as ours that no sync row points to
        $tracked = $allSyncs->pluck('google_resource_name')->flip();
        $untracked = array_filter($contactMap, fn ($contact) => ! $tracked->has($contact->getResourceName()));

        $this->deleteOrphanedContacts($service, $googleEmail, $untracked, $stats, $dryRun);

        // 8. The user's own contacts do not belong in our labels
        $this->removeForeignLabelMembers($service, $googleEmail, $untracked, $groups['owned'], $stats, $dryRun);

        return $stats;
    }

    private function executeCreates(mixed $service, string $googleEmail, array $toCreate, array &$stats): void
    {
        foreach (array_chunk($toCreate, self::BATCH_CREATE_LIMIT) as $chunk) {
            try {
                $created = $this->apiClient->batchCreateContacts($service, array_column($chunk, 'person'));

                foreach ($created as $index => $createdPerson) {
                    $this->storeMapping($chunk[$index], $googleEmail, $createdPerson->getResourceName());
                    $stats['created']++;
                }
            } catch (\Throwable $e) {
                $this->recordBatchFailure('create', $googleEmail, count($chunk), $e, $stats);
            }
        }
    }

    private function executeUpdates(mixed $service, string $googleEmail, array $toUpdate, array &$stats): void
    {
        foreach (array_chunk($toUpdate, self::BATCH_UPDATE_LIMIT) as $chunk) {
            try {
                $persons = [];
                foreach ($chunk as $item) {
                    $persons[$item['sync']->google_resource_name] = $item['person'];
                }
                $this->apiClient->batchUpdateContacts($service, $persons);

                foreach ($chunk as $item) {
                    $item['sync']->update(['data_hash' => $item['hash']]);
                    $stats['updated']++;
                }
            } catch (\Throwable $e) {
                $this->recordBatchFailure('update', $googleEmail, count($chunk), $e, $stats);
            }
        }
    }

    private function executeDeletes(mixed $service, string $googleEmail, mixed $toDelete, array &$stats): void
    {
        foreach ($toDelete->chunk(self::BATCH_DELETE_LIMIT) as $chunk) {
            try {
                $this->apiClient->batchDeleteContacts($service, $chunk->pluck('google_resource_name')->values()->all());

                foreach ($chunk as $sync) {
                    $sync->delete();
                    $stats['deleted']++;
                }
            } catch (\Throwable $e) {
                $this->recordBatchFailure('delete', $googleEmail, $chunk->count(), $e, $stats);
            }
        }
    }

    private function recordBatchFailure(string $action, string $googleEmail, int $count, \Throwable $e, array &$stats): void
    {
        $stats['failed'] += $count;
        $stats['errors'][] = "Batch {$action} failed ({$googleEmail}, {$count} contacts): {$e->getMessage()}";
        $this->log("ERROR batch {$action} ({$googleEmail}, {$count} contacts): {$e->getMessage()}");
        Log::warning("Google Contacts batch {$action} failed", [
            'google_user' => $googleEmail,
            'count' => $count,
            'error' => $e->getMessage(),
        ]);
    }

    private function storeMapping(array $item, string $googleEmail, string $resourceName): void
    {
        if ($item['sync']) {
            $item['sync']->update(['google_resource_name' => $resourceName, 'data_hash' => $item['hash']]);

            return;
        }

        GoogleContactSync::create([
            'relatie_id' => $item['relatie']->id,
            'relatie_type_id' => $item['relatie_type_id'],
            'google_user_email' => $googleEmail,
            'google_resource_name' => $resourceName,
            'data_hash' => $item['hash'],
        ]);
    }

    /**
     * Hash of what was last written for a contact. Only the single-relatie
     * sync trusts it, to skip Google when an edit changed nothing we sync.
     * The full sync always compares with Google and refreshes the hash.
     */
    private function hashContact(Person $desired, array $ownedGroups): string
    {
        return hash('sha256', json_encode($this->contactState($desired, $ownedGroups)));
    }

    private function isInSync(Person $desired, Person $actual, array $ownedGroups): bool
    {
        return $this->contactState($desired, $ownedGroups) === $this->contactState($actual, $ownedGroups);
    }

    /**
     * The part of a contact this app decides on. Labels outside ours (the
     * user's own, the star) are left out, so a user may add those freely.
     */
    private function contactState(Person $person, array $ownedGroups): array
    {
        $name = $person->getNames()[0] ?? null;

        $emails = array_unique(array_map(fn ($email) => trim((string) $email->getValue()), $person->getEmailAddresses() ?? []));
        sort($emails);

        $clientData = [];
        foreach ($person->getClientData() ?? [] as $data) {
            $clientData[$data->getKey()] = $data->getValue();
        }
        ksort($clientData);

        $groups = array_unique(array_intersect(
            $this->apiClient->groupResourceNames($person),
            [...$ownedGroups, GooglePeopleApiClient::MY_CONTACTS],
        ));
        sort($groups);

        return [
            trim((string) $name?->getGivenName()),
            trim((string) $name?->getFamilyName()),
            $emails,
            $clientData,
            $groups,
        ];
    }

    private function prepareUpdate(Person $person, Person $actual, array $ownedGroups): void
    {
        $foreign = array_diff(
            $this->apiClient->groupResourceNames($actual),
            $ownedGroups,
            [GooglePeopleApiClient::MY_CONTACTS],
        );

        $this->apiClient->addGroupMemberships($person, array_values($foreign));
        $person->setEtag($actual->getEtag());
    }

    /**
     * A contact can lose its sync row while staying in Google, e.g. when a run
     * dies between the create and saving the row. Nothing updates it after
     * that, so it is removed; the tracked contact for the relatie stays.
     */
    private function deleteOrphanedContacts(mixed $service, string $googleEmail, array $untracked, array &$stats, bool $dryRun): void
    {
        $orphans = array_filter($untracked, fn ($contact) => $this->apiClient->isManagedBySoli($contact));

        if (empty($orphans)) {
            return;
        }

        $this->log(($dryRun ? 'Would delete ' : 'Deleting ').count($orphans)." orphaned contacts for {$googleEmail}");
        foreach ($orphans as $contact) {
            $this->log('  orphan: '.$this->describeContact($contact));
        }

        if ($dryRun) {
            $stats['deleted'] += count($orphans);

            return;
        }

        foreach (array_chunk(array_keys($orphans), self::BATCH_DELETE_LIMIT) as $chunk) {
            try {
                $this->apiClient->batchDeleteContacts($service, $chunk);
                $stats['deleted'] += count($chunk);
            } catch (\Throwable $e) {
                $this->recordBatchFailure('orphan delete', $googleEmail, count($chunk), $e, $stats);
            }
        }
    }

    private function removeForeignLabelMembers(mixed $service, string $googleEmail, array $untracked, array $ownedGroups, array &$stats, bool $dryRun): void
    {
        $perGroup = [];
        foreach ($untracked as $contact) {
            if ($this->apiClient->isManagedBySoli($contact)) {
                continue;
            }

            foreach (array_intersect($this->apiClient->groupResourceNames($contact), $ownedGroups) as $group) {
                $perGroup[$group][] = $contact->getResourceName();
                $this->log(($dryRun ? 'Would remove ' : 'Removing ').$this->describeContact($contact)." from {$group} for {$googleEmail}");
            }
        }

        if ($dryRun) {
            return;
        }

        foreach ($perGroup as $group => $resourceNames) {
            try {
                $this->apiClient->modifyContactGroupMembers($service, $group, [], $resourceNames);
            } catch (\Throwable $e) {
                $stats['errors'][] = "Label cleanup failed ({$googleEmail}, {$group}): {$e->getMessage()}";
                Log::warning('Google Contacts label cleanup failed', [
                    'google_user' => $googleEmail,
                    'group' => $group,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    private function describeContact(Person $contact): string
    {
        $name = $contact->getNames()[0] ?? null;
        $label = trim(($name?->getGivenName() ?? '').' '.($name?->getFamilyName() ?? ''));
        $emails = implode(', ', array_map(fn ($e) => $e->getValue(), $contact->getEmailAddresses() ?? []));

        return trim("{$label} <{$emails}>").' ('.$contact->getResourceName().')';
    }

    private function runSyncRelatieForUser(Relatie $relatie, string $googleEmail, bool $dryRun): array
    {
        $stats = ['created' => 0, 'updated' => 0, 'deleted' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => []];

        $service = $this->apiClient->forUser($googleEmail);

        $groups = $this->storedGroups($googleEmail) ?? $this->reconcileGroups($service, $googleEmail, $dryRun, $stats);

        $existingSyncs = GoogleContactSync::where('relatie_id', $relatie->id)
            ->where('google_user_email', $googleEmail)
            ->get()
            ->keyBy(fn ($sync) => $sync->relatie_type_id ?? 0);

        $specs = $relatie->actief ? $this->buildContactSpecs($relatie, $groups) : [];
        $desiredKeys = [];

        foreach ($specs as $spec) {
            $key = $spec['relatie_type_id'] ?? 0;
            $desiredKeys[$key] = true;
            $existing = $existingSyncs->get($key);
            $person = $this->apiClient->buildPerson($relatie, $spec['groups'], $spec['suffix'], $spec['emails']);

            $hash = $this->hashContact($person, $groups['owned']);

            if ($existing && $existing->data_hash === $hash) {
                $stats['skipped']++;

                continue;
            }

            try {
                $actual = $existing ? $this->apiClient->getContact($service, $existing->google_resource_name) : null;

                if ($dryRun) {
                    $stats[$actual ? 'updated' : 'created']++;
                } elseif ($actual) {
                    if (! $this->isInSync($person, $actual, $groups['owned'])) {
                        $this->prepareUpdate($person, $actual, $groups['owned']);
                        $this->apiClient->updateContact($service, $existing->google_resource_name, $person, $actual->getEtag());
                    }
                    $existing->update(['data_hash' => $hash]);
                    $stats['updated']++;
                } else {
                    $created = $this->apiClient->createContact($service, $person);
                    $this->storeMapping(
                        ['relatie' => $relatie, 'relatie_type_id' => $spec['relatie_type_id'], 'sync' => $existing, 'hash' => $hash],
                        $googleEmail,
                        $created->getResourceName(),
                    );
                    $stats['created']++;
                }
            } catch (\Throwable $e) {
                $stats['failed']++;
                $stats['errors'][] = "Sync failed ({$googleEmail}, relatie {$relatie->id}): {$e->getMessage()}";
                Log::warning('Google Contacts sync failed for relatie', [
                    'relatie_id' => $relatie->id,
                    'relatie_type_id' => $spec['relatie_type_id'],
                    'google_user' => $googleEmail,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Delete contacts no longer wanted: deactivated relatie or removed split
        foreach ($existingSyncs as $key => $sync) {
            if (isset($desiredKeys[$key])) {
                continue;
            }

            if ($dryRun) {
                $stats['deleted']++;

                continue;
            }

            try {
                $this->apiClient->deleteContact($service, $sync->google_resource_name);
            } catch (Exception $e) {
                if ($e->getCode() !== 404) {
                    throw $e;
                }
            }

            $sync->delete();
            $stats['deleted']++;
        }

        return $stats;
    }

    /**
     * One spec per Google contact for this relatie: the main contact (personal
     * emails, all groups except types that carry a functional email) plus one
     * split contact per type with a functional email, so that type's group
     * holds the functional address instead of the personal one.
     */
    private function buildContactSpecs(Relatie $relatie, array $groups): array
    {
        // type_id => sorted unique functional emails from active assignments
        $typeEmails = $relatie->types
            ->filter(fn ($t) => ($t->pivot->tot === null || $t->pivot->tot >= now()->toDateString()) && filled($t->pivot->email))
            ->groupBy('id')
            ->map(fn ($group) => $group->pluck('pivot.email')->unique()->sort()->values()->all());

        $specs = [[
            'relatie_type_id' => null,
            'groups' => $this->resolveGroupResourceNames($relatie, $groups, $typeEmails->keys()->all()),
            'suffix' => null,
            'emails' => null,
        ]];

        foreach ($typeEmails as $typeId => $emails) {
            $type = $relatie->types->firstWhere('id', $typeId);
            $groupResourceName = $groups['type'][$typeId] ?? null;

            $specs[] = [
                'relatie_type_id' => $typeId,
                'groups' => $groupResourceName ? [$groupResourceName] : [],
                'suffix' => ucfirst($type->naam),
                'emails' => $emails,
            ];
        }

        return $specs;
    }

    private function resolveGroupResourceNames(Relatie $relatie, array $groups, array $excludeTypeIds = []): array
    {
        $onderdeelGroups = $relatie->onderdelen
            ->filter(fn ($o) => $o->pivot->tot === null || $o->pivot->tot >= now()->toDateString())
            ->pluck('id')
            ->map(fn ($id) => $groups['onderdeel'][$id] ?? null)
            ->filter()
            ->values()
            ->all();

        $typeGroups = $relatie->types
            ->filter(fn ($t) => $t->pivot->tot === null || $t->pivot->tot >= now()->toDateString())
            ->pluck('id')
            ->reject(fn ($id) => in_array($id, $excludeTypeIds))
            ->map(fn ($id) => $groups['type'][$id] ?? null)
            ->filter()
            ->values()
            ->all();

        return array_values(array_unique(array_merge($onderdeelGroups, $typeGroups)));
    }

    /**
     * The labels as the last sync left them, without asking Google. Null when
     * a wanted label has no row yet, so the caller creates it first.
     */
    private function storedGroups(string $googleEmail): ?array
    {
        $onderdeelIds = Onderdeel::actief()->whereIn('type', self::CONTACT_GROUP_TYPES)->pluck('id');
        $typeIds = RelatieType::pluck('id');

        $result = [
            'onderdeel' => GoogleContactGroup::where('google_user_email', $googleEmail)
                ->whereIn('onderdeel_id', $onderdeelIds)
                ->pluck('google_resource_name', 'onderdeel_id')
                ->all(),
            'type' => GoogleContactTypeGroup::where('google_user_email', $googleEmail)
                ->whereIn('relatie_type_id', $typeIds)
                ->pluck('google_resource_name', 'relatie_type_id')
                ->all(),
        ];

        if (count($result['onderdeel']) < $onderdeelIds->count() || count($result['type']) < $typeIds->count()) {
            return null;
        }

        $result['owned'] = array_values(array_unique([...$result['onderdeel'], ...$result['type']]));

        return $result;
    }

    // A label that cannot be renamed stays in use under its old name.
    private function renameGroup(mixed $service, string $googleEmail, mixed $group, string $name, bool $dryRun, array &$stats): void
    {
        $this->log("Renaming label '{$group->getName()}' to '{$name}' for {$googleEmail}");

        if ($dryRun) {
            return;
        }

        try {
            $this->apiClient->renameContactGroup($service, $group, $name);
        } catch (\Throwable $e) {
            $stats['errors'][] = "Label '{$group->getName()}' could not be renamed ({$googleEmail}): {$e->getMessage()}";
            Log::warning('Google Contacts label rename failed', [
                'google_user' => $googleEmail,
                'group' => $group->getResourceName(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Every label named "Soli - ..." in the account is ours: it is created,
     * renamed and deleted to follow the active onderdelen and relatie types,
     * also when a user changed or removed it by hand.
     *
     * @return array{onderdeel: array<int, string>, type: array<int, string>, owned: string[]}
     */
    private function reconcileGroups(mixed $service, string $googleEmail, bool $dryRun, array &$stats): array
    {
        $apiGroups = collect($this->apiClient->listContactGroups($service));
        $byResource = $apiGroups->keyBy(fn ($g) => $g->getResourceName());
        $byName = $apiGroups->keyBy(fn ($g) => $g->getName());

        $kinds = [
            'onderdeel' => [
                'model' => GoogleContactGroup::class,
                'key' => 'onderdeel_id',
                'wanted' => Onderdeel::actief()->whereIn('type', self::CONTACT_GROUP_TYPES)->get()
                    ->mapWithKeys(fn ($o) => [$o->id => self::GROUP_PREFIX.$o->naam]),
            ],
            'type' => [
                'model' => GoogleContactTypeGroup::class,
                'key' => 'relatie_type_id',
                'wanted' => RelatieType::all()
                    ->mapWithKeys(fn ($t) => [$t->id => self::GROUP_PREFIX.ucfirst($t->naam)]),
            ],
        ];

        $result = ['onderdeel' => [], 'type' => []];
        $inUse = [];

        foreach ($kinds as $kind => $config) {
            $rows = $config['model']::where('google_user_email', $googleEmail)->get()->keyBy($config['key']);

            foreach ($config['wanted'] as $id => $name) {
                $row = $rows->get($id);

                try {
                    $group = $row ? $byResource->get($row->google_resource_name) : null;

                    $group ??= $byName->get($name);

                    if ($group && $group->getName() !== $name) {
                        $this->renameGroup($service, $googleEmail, $group, $name, $dryRun, $stats);
                    }

                    if (! $group) {
                        $this->log("Creating label '{$name}' for {$googleEmail}");
                        if ($dryRun) {
                            continue;
                        }
                        $group = $this->apiClient->createContactGroup($service, $name);
                        $byName->put($name, $group);
                    }
                } catch (\Throwable $e) {
                    $stats['errors'][] = "Label '{$name}' failed ({$googleEmail}): {$e->getMessage()}";
                    Log::warning('Google Contacts label sync failed', [
                        'google_user' => $googleEmail,
                        'label' => $name,
                        'error' => $e->getMessage(),
                    ]);

                    continue;
                }

                $resourceName = $group->getResourceName();

                if (! $dryRun && $row?->google_resource_name !== $resourceName) {
                    $config['model']::updateOrCreate(
                        [$config['key'] => $id, 'google_user_email' => $googleEmail],
                        ['google_resource_name' => $resourceName],
                    );
                }

                $result[$kind][$id] = $resourceName;
                $inUse[$resourceName] = true;
            }

            if (! $dryRun) {
                $config['model']::where('google_user_email', $googleEmail)
                    ->whereNotIn($config['key'], $config['wanted']->keys())
                    ->delete();
            }
        }

        $result['owned'] = array_keys($inUse);

        foreach ($apiGroups as $group) {
            $resourceName = $group->getResourceName();

            if (isset($inUse[$resourceName]) || ! str_starts_with((string) $group->getName(), self::GROUP_PREFIX)) {
                continue;
            }

            $this->log(($dryRun ? 'Would delete' : 'Deleting')." label '{$group->getName()}' for {$googleEmail}");

            if ($dryRun) {
                continue;
            }

            try {
                $this->apiClient->deleteContactGroup($service, $resourceName);
            } catch (\Throwable $e) {
                $stats['errors'][] = "Label '{$group->getName()}' could not be deleted ({$googleEmail}): {$e->getMessage()}";
                Log::warning('Google Contacts label cleanup failed', [
                    'google_user' => $googleEmail,
                    'group' => $resourceName,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $result;
    }
}
