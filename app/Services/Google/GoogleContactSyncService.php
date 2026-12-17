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
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Collection;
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
     * time skips the account; the next nightly run catches up via the hash.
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

        // 1. Ensure contact groups exist
        $groupMap = $this->ensureContactGroups($service, $googleEmail, $dryRun);
        $typeGroupMap = $this->ensureContactTypeGroups($service, $googleEmail, $dryRun);

        // 2. Load all active relaties with their emails, onderdelen and types
        $relaties = Relatie::actief()
            ->with(['emails', 'onderdelen' => fn ($q) => $q->actief(), 'types'])
            ->get();

        $this->log("Processing {$relaties->count()} active relaties for {$googleEmail}");

        // 3. Load existing sync mappings for this user, keyed per contact
        //    (main contact = type key 0, split contacts = relatie_type_id)
        $allSyncs = GoogleContactSync::where('google_user_email', $googleEmail)->get();
        $existingSyncs = $allSyncs->keyBy(fn ($sync) => $sync->relatie_id.':'.($sync->relatie_type_id ?? 0));

        // 4. Pre-fetch all managed contacts from Google (uses read requests, not critical reads)
        //    This replaces individual getContact() calls which cost 1 critical read each.
        //    A dry run reads them too, to report orphans.
        $contactMap = [];
        foreach ($this->apiClient->listManagedContacts($service) as $contact) {
            $contactMap[$contact->getResourceName()] = $contact;
        }
        $this->log('Pre-fetched '.count($contactMap)." managed contacts from Google for {$googleEmail}");

        // 5. Collect operations
        $toCreate = [];  // [{relatie, person, hash}, ...]
        $toUpdate = [];  // [{relatie, person, hash, sync}, ...]
        $toRecreate = []; // [{relatie, person, hash, sync}, ...]

        $desiredKeys = [];

        foreach ($relaties as $relatie) {
            foreach ($this->buildContactSpecs($relatie, $groupMap, $typeGroupMap) as $spec) {
                $key = $relatie->id.':'.($spec['relatie_type_id'] ?? 0);
                $desiredKeys[$key] = true;
                $existing = $existingSyncs->get($key);

                if ($existing && $existing->data_hash === $spec['hash']) {
                    $stats['skipped']++;

                    continue;
                }

                $person = $this->apiClient->buildPerson($relatie, $spec['groups'], $spec['suffix'], $spec['emails']);

                if ($dryRun) {
                    $stats[$existing ? 'updated' : 'created']++;

                    continue;
                }

                if ($existing) {
                    // Check if contact still exists in Google using pre-fetched map
                    $existingPerson = $contactMap[$existing->google_resource_name] ?? null;

                    if (! $existingPerson) {
                        $toRecreate[] = ['relatie' => $relatie, 'person' => $person, 'hash' => $spec['hash'], 'sync' => $existing];
                    } else {
                        $etag = $this->apiClient->getEtag($existingPerson);
                        $person->setEtag($etag);
                        $toUpdate[] = ['relatie' => $relatie, 'person' => $person, 'hash' => $spec['hash'], 'sync' => $existing];
                    }
                } else {
                    $toCreate[] = ['relatie' => $relatie, 'relatie_type_id' => $spec['relatie_type_id'], 'person' => $person, 'hash' => $spec['hash']];
                }
            }
        }

        $this->log('Collected: '.count($toCreate).' create, '.count($toUpdate).' update, '.count($toRecreate)." recreate, {$stats['skipped']} skipped");

        // 6. Execute batch creates (including re-creates)
        $allCreates = array_merge($toCreate, $toRecreate);

        foreach (array_chunk($allCreates, self::BATCH_CREATE_LIMIT) as $chunk) {
            try {
                $persons = array_map(fn ($item) => $item['person'], $chunk);
                $created = $this->apiClient->batchCreateContacts($service, $persons);

                foreach ($created as $index => $createdPerson) {
                    $item = $chunk[$index];
                    $resourceName = $createdPerson->getResourceName();

                    if (isset($item['sync'])) {
                        // Re-create: update existing mapping
                        $item['sync']->update([
                            'google_resource_name' => $resourceName,
                            'data_hash' => $item['hash'],
                        ]);
                    } else {
                        // New create
                        GoogleContactSync::create([
                            'relatie_id' => $item['relatie']->id,
                            'relatie_type_id' => $item['relatie_type_id'],
                            'google_user_email' => $googleEmail,
                            'google_resource_name' => $resourceName,
                            'data_hash' => $item['hash'],
                        ]);
                    }
                    $stats['created']++;
                }
            } catch (\Throwable $e) {
                $stats['failed'] += count($chunk);
                $stats['errors'][] = "Batch create failed ({$googleEmail}, ".count($chunk)." contacts): {$e->getMessage()}";
                $this->log("ERROR batch create ({$googleEmail}, ".count($chunk)." contacts): {$e->getMessage()}");
                Log::warning('Google Contacts batch create failed', [
                    'google_user' => $googleEmail,
                    'count' => count($chunk),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // 7. Execute batch updates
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
                $stats['failed'] += count($chunk);
                $stats['errors'][] = "Batch update failed ({$googleEmail}, ".count($chunk)." contacts): {$e->getMessage()}";
                $this->log("ERROR batch update ({$googleEmail}, ".count($chunk)." contacts): {$e->getMessage()}");
                Log::warning('Google Contacts batch update failed', [
                    'google_user' => $googleEmail,
                    'count' => count($chunk),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // 8. Delete contacts no longer wanted: deactivated relaties and
        //    split contacts whose type assignment or functional email is gone
        $toDelete = $existingSyncs->filter(fn ($sync, $key) => ! isset($desiredKeys[$key]));

        if ($dryRun) {
            $stats['deleted'] += $toDelete->count();
        } else {
            foreach ($toDelete->chunk(self::BATCH_DELETE_LIMIT) as $chunk) {
                $resourceNames = $chunk->pluck('google_resource_name')->all();

                try {
                    $this->apiClient->batchDeleteContacts($service, $resourceNames);

                    foreach ($chunk as $sync) {
                        $sync->delete();
                        $stats['deleted']++;
                    }
                } catch (\Throwable $e) {
                    $stats['failed'] += count($resourceNames);
                    $stats['errors'][] = "Batch delete failed ({$googleEmail}, ".count($resourceNames)." contacts): {$e->getMessage()}";
                    $this->log("ERROR batch delete ({$googleEmail}, ".count($resourceNames)." contacts): {$e->getMessage()}");
                    Log::warning('Google Contacts batch delete failed', [
                        'google_user' => $googleEmail,
                        'count' => count($resourceNames),
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        // 9. Delete orphans: contacts tagged as ours that no sync row points to
        $this->deleteOrphanedContacts($service, $googleEmail, $contactMap, $allSyncs, $stats, $dryRun);

        // 10. Clean up stale groups
        if (! $dryRun) {
            $this->cleanupStaleGroups($service, $googleEmail);
            $this->cleanupStaleTypeGroups($service, $googleEmail);
        }

        return $stats;
    }

    /**
     * A contact can lose its sync row while staying in Google, e.g. when a run
     * dies between the create and saving the row. It then keeps its old labels
     * forever. $contactMap only holds contacts with our managed_by tag, so a
     * user's own contacts are never touched.
     */
    private function deleteOrphanedContacts(mixed $service, string $googleEmail, array $contactMap, Collection $allSyncs, array &$stats, bool $dryRun): void
    {
        $tracked = $allSyncs->pluck('google_resource_name')->flip();
        $orphans = array_values(array_filter(
            array_keys($contactMap),
            fn ($resourceName) => ! $tracked->has($resourceName),
        ));

        if (empty($orphans)) {
            return;
        }

        $this->log(($dryRun ? 'Would delete ' : 'Deleting ').count($orphans)." orphaned contacts for {$googleEmail}");
        foreach ($orphans as $resourceName) {
            $this->log('  orphan: '.$this->describeContact($contactMap[$resourceName]));
        }

        if ($dryRun) {
            $stats['deleted'] += count($orphans);

            return;
        }

        foreach (array_chunk($orphans, self::BATCH_DELETE_LIMIT) as $chunk) {
            try {
                $this->apiClient->batchDeleteContacts($service, $chunk);
                $stats['deleted'] += count($chunk);
            } catch (\Throwable $e) {
                $stats['failed'] += count($chunk);
                $stats['errors'][] = "Orphan delete failed ({$googleEmail}, ".count($chunk)." contacts): {$e->getMessage()}";
                Log::warning('Google Contacts orphan delete failed', [
                    'google_user' => $googleEmail,
                    'count' => count($chunk),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    private function describeContact(mixed $contact): string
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

        // Ensure contact groups exist
        $groupMap = $this->ensureContactGroups($service, $googleEmail, $dryRun);
        $typeGroupMap = $this->ensureContactTypeGroups($service, $googleEmail, $dryRun);

        $existingSyncs = GoogleContactSync::where('relatie_id', $relatie->id)
            ->where('google_user_email', $googleEmail)
            ->get()
            ->keyBy(fn ($sync) => $sync->relatie_type_id ?? 0);

        $specs = $relatie->actief ? $this->buildContactSpecs($relatie, $groupMap, $typeGroupMap) : [];
        $desiredKeys = [];

        foreach ($specs as $spec) {
            $key = $spec['relatie_type_id'] ?? 0;
            $desiredKeys[$key] = true;
            $existing = $existingSyncs->get($key);

            if ($existing && $existing->data_hash === $spec['hash']) {
                $stats['skipped']++;

                continue;
            }

            $person = $this->apiClient->buildPerson($relatie, $spec['groups'], $spec['suffix'], $spec['emails']);

            if ($dryRun) {
                $stats[$existing ? 'updated' : 'created']++;

                continue;
            }

            if ($existing) {
                try {
                    $existingPerson = $this->apiClient->getContact($service, $existing->google_resource_name);

                    if (! $existingPerson) {
                        $created = $this->apiClient->createContact($service, $person);
                        $existing->update([
                            'google_resource_name' => $created->getResourceName(),
                            'data_hash' => $spec['hash'],
                        ]);
                        $stats['created']++;

                        continue;
                    }

                    $etag = $this->apiClient->getEtag($existingPerson);
                    $this->apiClient->updateContact($service, $existing->google_resource_name, $person, $etag);
                    $existing->update(['data_hash' => $spec['hash']]);
                    $stats['updated']++;
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    $stats['errors'][] = "Update failed ({$googleEmail}, relatie {$relatie->id}): {$e->getMessage()}";
                    Log::warning('Google Contacts sync update failed', [
                        'relatie_id' => $relatie->id,
                        'relatie_type_id' => $spec['relatie_type_id'],
                        'google_user' => $googleEmail,
                        'error' => $e->getMessage(),
                    ]);
                }
            } else {
                try {
                    $created = $this->apiClient->createContact($service, $person);
                    GoogleContactSync::create([
                        'relatie_id' => $relatie->id,
                        'relatie_type_id' => $spec['relatie_type_id'],
                        'google_user_email' => $googleEmail,
                        'google_resource_name' => $created->getResourceName(),
                        'data_hash' => $spec['hash'],
                    ]);
                    $stats['created']++;
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    $stats['errors'][] = "Create failed ({$googleEmail}, relatie {$relatie->id}): {$e->getMessage()}";
                    Log::warning('Google Contacts sync create failed', [
                        'relatie_id' => $relatie->id,
                        'relatie_type_id' => $spec['relatie_type_id'],
                        'google_user' => $googleEmail,
                        'error' => $e->getMessage(),
                    ]);
                }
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

    public function computeDataHash(Relatie $relatie): string
    {
        $data = [
            'voornaam' => $relatie->voornaam,
            'tussenvoegsel' => $relatie->tussenvoegsel,
            'achternaam' => $relatie->achternaam,
            'actief' => $relatie->actief,
            'emails' => $relatie->emails->pluck('email')->sort()->values()->all(),
            'onderdeel_ids' => $relatie->onderdelen
                ->filter(fn ($o) => $o->pivot->tot === null || $o->pivot->tot >= now()->toDateString())
                ->pluck('id')
                ->sort()
                ->values()
                ->all(),
            'type_assignments' => $relatie->types
                ->filter(fn ($t) => $t->pivot->tot === null || $t->pivot->tot >= now()->toDateString())
                ->map(fn ($t) => [$t->id, $t->pivot->onderdeel_id, $t->pivot->email])
                ->sortBy(fn ($tuple) => [$tuple[0], $tuple[1]])
                ->values()
                ->all(),
        ];

        return hash('sha256', json_encode($data));
    }

    public function computeSplitDataHash(Relatie $relatie, int $typeId, string $typeNaam, array $emails): string
    {
        $data = [
            'voornaam' => $relatie->voornaam,
            'tussenvoegsel' => $relatie->tussenvoegsel,
            'achternaam' => $relatie->achternaam,
            'actief' => $relatie->actief,
            'type_id' => $typeId,
            'type_naam' => $typeNaam,
            'emails' => $emails,
        ];

        return hash('sha256', json_encode($data));
    }

    /**
     * One spec per Google contact for this relatie: the main contact (personal
     * emails, all groups except types that carry a functional email) plus one
     * split contact per type with a functional email, so that type's group
     * holds the functional address instead of the personal one.
     */
    private function buildContactSpecs(Relatie $relatie, array $groupMap, array $typeGroupMap): array
    {
        // type_id => sorted unique functional emails from active assignments
        $typeEmails = $relatie->types
            ->filter(fn ($t) => ($t->pivot->tot === null || $t->pivot->tot >= now()->toDateString()) && filled($t->pivot->email))
            ->groupBy('id')
            ->map(fn ($group) => $group->pluck('pivot.email')->unique()->sort()->values()->all());

        $specs = [[
            'relatie_type_id' => null,
            'groups' => $this->resolveGroupResourceNames($relatie, $groupMap, $typeGroupMap, $typeEmails->keys()->all()),
            'suffix' => null,
            'emails' => null,
            'hash' => $this->computeDataHash($relatie),
        ]];

        foreach ($typeEmails as $typeId => $emails) {
            $type = $relatie->types->firstWhere('id', $typeId);
            $groupResourceName = $typeGroupMap[$typeId] ?? null;

            $specs[] = [
                'relatie_type_id' => $typeId,
                'groups' => $groupResourceName ? [$groupResourceName] : [],
                'suffix' => ucfirst($type->naam),
                'emails' => $emails,
                'hash' => $this->computeSplitDataHash($relatie, $typeId, $type->naam, $emails),
            ];
        }

        return $specs;
    }

    private function resolveGroupResourceNames(Relatie $relatie, array $groupMap, array $typeGroupMap, array $excludeTypeIds = []): array
    {
        $onderdeelGroups = $relatie->onderdelen
            ->filter(fn ($o) => $o->pivot->tot === null || $o->pivot->tot >= now()->toDateString())
            ->pluck('id')
            ->map(fn ($id) => $groupMap[$id] ?? null)
            ->filter()
            ->values()
            ->all();

        $typeGroups = $relatie->types
            ->filter(fn ($t) => $t->pivot->tot === null || $t->pivot->tot >= now()->toDateString())
            ->pluck('id')
            ->reject(fn ($id) => in_array($id, $excludeTypeIds))
            ->map(fn ($id) => $typeGroupMap[$id] ?? null)
            ->filter()
            ->values()
            ->all();

        return array_merge($onderdeelGroups, $typeGroups);
    }

    private function ensureContactGroups(mixed $service, string $googleEmail, bool $dryRun): array
    {
        $onderdelen = Onderdeel::actief()
            ->whereIn('type', self::CONTACT_GROUP_TYPES)
            ->get();

        $existingGroups = GoogleContactGroup::where('google_user_email', $googleEmail)
            ->get()
            ->keyBy('onderdeel_id');

        $existingApiGroups = null;
        $groupMap = [];

        foreach ($onderdelen as $onderdeel) {
            $existing = $existingGroups->get($onderdeel->id);

            if ($existing) {
                $groupMap[$onderdeel->id] = $existing->google_resource_name;

                continue;
            }

            if ($dryRun) {
                continue;
            }

            // Lazy-load API groups to check if the group already exists
            if ($existingApiGroups === null) {
                $existingApiGroups = collect($this->apiClient->listContactGroups($service))
                    ->keyBy(fn ($g) => $g->getName());
            }

            $groupName = self::GROUP_PREFIX.$onderdeel->naam;
            $apiGroup = $existingApiGroups->get($groupName);

            if ($apiGroup) {
                $resourceName = $apiGroup->getResourceName();
            } else {
                $created = $this->apiClient->createContactGroup($service, $groupName);
                $resourceName = $created->getResourceName();
            }

            GoogleContactGroup::create([
                'onderdeel_id' => $onderdeel->id,
                'google_user_email' => $googleEmail,
                'google_resource_name' => $resourceName,
            ]);

            $groupMap[$onderdeel->id] = $resourceName;
        }

        return $groupMap;
    }

    private function cleanupStaleGroups(mixed $service, string $googleEmail): void
    {
        $activeOnderdeelIds = Onderdeel::actief()
            ->whereIn('type', self::CONTACT_GROUP_TYPES)
            ->pluck('id');

        $staleGroups = GoogleContactGroup::where('google_user_email', $googleEmail)
            ->whereNotIn('onderdeel_id', $activeOnderdeelIds)
            ->get();

        foreach ($staleGroups as $group) {
            try {
                $this->apiClient->deleteContactGroup($service, $group->google_resource_name);
            } catch (Exception $e) {
                if ($e->getCode() !== 404) {
                    Log::warning('Google Contacts group cleanup failed', [
                        'onderdeel_id' => $group->onderdeel_id,
                        'google_user' => $googleEmail,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $group->delete();
        }
    }

    private function ensureContactTypeGroups(mixed $service, string $googleEmail, bool $dryRun): array
    {
        $types = RelatieType::all();

        $existingGroups = GoogleContactTypeGroup::where('google_user_email', $googleEmail)
            ->get()
            ->keyBy('relatie_type_id');

        $existingApiGroups = null;
        $typeGroupMap = [];

        foreach ($types as $type) {
            $existing = $existingGroups->get($type->id);

            if ($existing) {
                $typeGroupMap[$type->id] = $existing->google_resource_name;

                continue;
            }

            if ($dryRun) {
                continue;
            }

            if ($existingApiGroups === null) {
                $existingApiGroups = collect($this->apiClient->listContactGroups($service))
                    ->keyBy(fn ($g) => $g->getName());
            }

            $groupName = self::GROUP_PREFIX.ucfirst($type->naam);
            $apiGroup = $existingApiGroups->get($groupName);

            if ($apiGroup) {
                $resourceName = $apiGroup->getResourceName();
            } else {
                $created = $this->apiClient->createContactGroup($service, $groupName);
                $resourceName = $created->getResourceName();
            }

            GoogleContactTypeGroup::create([
                'relatie_type_id' => $type->id,
                'google_user_email' => $googleEmail,
                'google_resource_name' => $resourceName,
            ]);

            $typeGroupMap[$type->id] = $resourceName;
        }

        return $typeGroupMap;
    }

    private function cleanupStaleTypeGroups(mixed $service, string $googleEmail): void
    {
        $activeTypeIds = RelatieType::pluck('id');

        $staleGroups = GoogleContactTypeGroup::where('google_user_email', $googleEmail)
            ->whereNotIn('relatie_type_id', $activeTypeIds)
            ->get();

        foreach ($staleGroups as $group) {
            try {
                $this->apiClient->deleteContactGroup($service, $group->google_resource_name);
            } catch (Exception $e) {
                if ($e->getCode() !== 404) {
                    Log::warning('Google Contacts type group cleanup failed', [
                        'relatie_type_id' => $group->relatie_type_id,
                        'google_user' => $googleEmail,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $group->delete();
        }
    }
}
