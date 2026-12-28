<?php

namespace App\Aws\DynamoDb;

use Illuminate\Support\Str;

final class WriteSubmission
{
    public function __construct(
        private DynamoDbItems $items,
        private GetEvent $events,
        private GetSubmission $submissions,
        private SignatorySequenceResolver $sequence,
        private OrganizationRecords $organizations,
        private CollaborationRecords $collaborations,
        private BookingRecords $bookings,
        private NotificationRecords $notifications,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function create(string $organizationId, array $payload): array
    {
        $dependents = $this->resolveDependents($organizationId, $payload);
        $signatoryIds = $this->sequence->signatoryIdsForCollaboration($organizationId, $dependents, $payload);
        $sequence = $this->sequenceKeys($signatoryIds);
        $currentSignatory = $sequence[0];

        $eventId = (string) $payload['event_id'];
        $this->ensureEvent($eventId, $organizationId);

        $sentAt = DynamoKeys::now();
        $submissionId = (string) Str::uuid();

        // Validate + plan bookings BEFORE the submission is written, so a slot
        // conflict aborts 409 with nothing persisted.
        $plan = $this->planBookings($organizationId, $eventId, $submissionId, $payload, []);

        $item = $this->submissionItem($organizationId, $eventId, $submissionId, $payload, $currentSignatory, $sequence, $sentAt, 'pending', $dependents, $plan['refs']);
        $this->items->put($item, 'attribute_not_exists(PK)');

        $this->bookings->commit($plan['items']);

        foreach ($dependents as $dependentId) {
            $this->collaborations->put($dependentId, $eventId, $submissionId, $sentAt);
        }

        return $item;
    }

    /**
     * Create a submission initiated by OSAAR on behalf of an organization.
     * The 10-day lead-time rule is bypassed by the request validator; callers
     * may either route through the normal signatory sequence or immediately
     * approve via `override_approval: true`.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createForOsaar(string $organizationId, array $payload, ?string $actorSignatoryId = null): array
    {
        $organizationId = DynamoKeys::strip($organizationId, 'ORGANIZATION#') ?? '';
        $this->organizations->require($organizationId);

        $dependents = $this->resolveDependents($organizationId, $payload);
        $overrideApproval = (bool) ($payload['override_approval'] ?? false);
        $bypassReason = trim((string) ($payload['bypass_reason'] ?? ''));

        $fallbackActor = DynamoKeys::strip((string) config('services.signatories.osaar_id', ''), 'SIGNATORY#');
        $resolvedActor = $actorSignatoryId !== null && $actorSignatoryId !== ''
            ? DynamoKeys::strip($actorSignatoryId, 'SIGNATORY#')
            : ($fallbackActor !== '' ? $fallbackActor : null);

        if ($overrideApproval) {
            $sequence = $resolvedActor !== null && $resolvedActor !== ''
                ? [DynamoKeys::signatory($resolvedActor)]
                : [];
            $currentSignatory = $sequence[0] ?? null;
            $status = 'approved';
        } else {
            $signatoryIds = $this->sequence->signatoryIdsForCollaboration($organizationId, $dependents, $payload);
            $sequence = $this->sequenceKeys($signatoryIds);
            $currentSignatory = $sequence[0];
            $status = 'pending';
        }

        $eventId = (string) $payload['event_id'];
        $this->ensureEvent($eventId, $organizationId);

        $sentAt = DynamoKeys::now();
        $submissionId = (string) Str::uuid();

        // Validate + plan bookings BEFORE the submission is written, so a slot
        // conflict aborts 409 with nothing persisted.
        $plan = $this->planBookings($organizationId, $eventId, $submissionId, $payload, []);

        $item = $this->submissionItem(
            $organizationId,
            $eventId,
            $submissionId,
            $payload,
            $currentSignatory,
            $sequence,
            $sentAt,
            $status,
            $dependents,
            $plan['refs'],
        );

        $item['created_by_osaar'] = true;
        $item['lead_time_bypassed'] = true;

        if ($overrideApproval) {
            $item['approval_overridden'] = true;
            unset($item['GSI2PK'], $item['GSI2SK']);
        }

        if ($bypassReason !== '') {
            $item['bypass_reason'] = $bypassReason;
        }

        $this->items->put($item, 'attribute_not_exists(PK)');

        $this->bookings->commit($plan['items']);

        foreach ($dependents as $dependentId) {
            $this->collaborations->put($dependentId, $eventId, $submissionId, $sentAt);
        }

        if ($overrideApproval) {
            $notifSignatory = $resolvedActor !== null && $resolvedActor !== '' ? $resolvedActor : 'osaar';
            $comment = $bypassReason !== ''
                ? 'Approval overridden by OSAAR: '.$bypassReason
                : 'Approval overridden by OSAAR.';

            $this->notifications->create(
                $submissionId,
                $notifSignatory,
                'fully approved',
                $comment,
                sentAt: $sentAt,
                submission: $item,
            );

            $windowDays = (int) config('services.arcus.post_evaluation_window_days', 3);
            $date = data_get($item, 'activity_details.date_of_event');
            $when = is_string($date) && $date !== '' ? $date : 'the scheduled date';

            $this->notifications->create(
                $submissionId,
                $notifSignatory,
                'event scheduled',
                'Your event will happen on '.$when.'. You have '.$windowDays.' days to evaluate attendees after that date.',
                sentAt: now()->utc()->addSecond()->format('Y-m-d\TH:i:s\Z'),
                submission: $item,
            );
        }

        return $item;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function update(string $organizationId, string $eventId, string $submissionId, array $payload): array
    {
        $this->events->forOrganization($eventId, $organizationId);
        $existing = $this->submissions->require($eventId, $submissionId);
        $status = $existing['status'] ?? null;

        if ($status === 'approved') {
            abort(422, 'Approved submissions cannot be edited.');
        }

        if ($status === 'denied') {
            abort(422, 'Denied submissions cannot be edited.');
        }

        if ($status === 'finished') {
            abort(422, 'Finished submissions cannot be edited.');
        }

        if (! in_array($status, ['pending', 'returned'], true)) {
            abort(422, 'This submission cannot be edited.');
        }

        $dependents = $this->resolveDependents($organizationId, $payload);
        $signatoryIds = $this->sequence->signatoryIdsForCollaboration($organizationId, $dependents, $payload);
        $sequence = $this->sequenceKeys($signatoryIds);
        $existingDesk = $existing['current_signatory'] ?? null;
        $keepDesk = $status === 'returned'
            && is_string($existingDesk)
            && in_array($existingDesk, $sequence, true);
        $currentSignatory = $keepDesk
            ? (string) $existingDesk
            : $sequence[0];
        $sentAt = DynamoKeys::now();

        // Re-plan bookings against everything except this submission's own holds,
        // validating before any write. On success release the old holds and commit
        // the new ones.
        $oldRefs = $this->existingBookingRefs($existing);
        $plan = $this->planBookings($organizationId, $eventId, $submissionId, $payload, $oldRefs);

        $item = $this->submissionItem($organizationId, $eventId, $submissionId, $payload, $currentSignatory, $sequence, $sentAt, 'pending', $dependents, $plan['refs']);
        $this->items->put($item);

        $this->bookings->releaseRefs($oldRefs);
        $this->bookings->commit($plan['items']);

        $this->reconcileCollaborators($eventId, $submissionId, $sentAt, $this->existingDependents($existing), $dependents);

        return $item;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    private function resolveDependents(string $organizationId, array $payload): array
    {
        $requested = data_get($payload, 'collaboration.dependent_organization_ids', []);

        if (! is_array($requested)) {
            $requested = [];
        }

        $dependents = [];

        foreach ($requested as $dependentId) {
            $dependentId = DynamoKeys::strip(is_string($dependentId) ? $dependentId : '', 'ORGANIZATION#');

            if ($dependentId === null || $dependentId === '' || $dependentId === $organizationId) {
                continue;
            }

            $this->organizations->require($dependentId);
            $dependents[$dependentId] = $dependentId;
        }

        return array_values($dependents);
    }

    /**
     * @param  array<string, mixed>  $existing
     * @return list<string>
     */
    private function existingDependents(array $existing): array
    {
        $stored = data_get($existing, 'collaboration.dependent_organization_ids', []);

        if (! is_array($stored)) {
            return [];
        }

        $dependents = [];

        foreach ($stored as $dependentKey) {
            $dependentId = DynamoKeys::strip(is_string($dependentKey) ? $dependentKey : '', 'ORGANIZATION#');

            if ($dependentId !== null && $dependentId !== '') {
                $dependents[$dependentId] = $dependentId;
            }
        }

        return array_values($dependents);
    }

    /**
     * @param  list<string>  $previous
     * @param  list<string>  $current
     */
    private function reconcileCollaborators(string $eventId, string $submissionId, string $sentAt, array $previous, array $current): void
    {
        foreach ($current as $dependentId) {
            if (! in_array($dependentId, $previous, true)) {
                $this->collaborations->put($dependentId, $eventId, $submissionId, $sentAt);
            }
        }

        foreach ($previous as $dependentId) {
            if (! in_array($dependentId, $current, true)) {
                $this->collaborations->remove($dependentId, $eventId, $submissionId);
            }
        }
    }

    /**
     * @param  list<string>  $signatoryIds
     * @return list<string>
     */
    private function sequenceKeys(array $signatoryIds): array
    {
        return array_map(static fn (string $id): string => DynamoKeys::signatory($id), $signatoryIds);
    }

    private function ensureEvent(string $eventId, string $organizationId): void
    {
        $event = $this->events->handle($eventId);

        if ($event !== null && ($event['GSI1PK'] ?? null) !== DynamoKeys::organization($organizationId)) {
            abort(404);
        }

        if ($event !== null) {
            return;
        }

        $sentAt = DynamoKeys::now();
        $key = DynamoKeys::event($eventId);

        $this->items->put([
            'PK' => $key,
            'SK' => $key,
            'sent_at' => $sentAt,
            'GSI1PK' => DynamoKeys::organization($organizationId),
            'GSI1SK' => $sentAt,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $signatorySequence
     * @param  list<string>  $dependentOrgIds
     * @param  list<array{pk: string, sk: string}>  $bookingRefs
     * @return array<string, mixed>
     */
    private function submissionItem(
        string $organizationId,
        string $eventId,
        string $submissionId,
        array $payload,
        ?string $currentSignatory,
        array $signatorySequence,
        string $sentAt,
        string $status,
        array $dependentOrgIds,
        array $bookingRefs = [],
    ): array {
        $item = [
            'PK' => DynamoKeys::event($eventId),
            'SK' => DynamoKeys::submission($submissionId),
            'submission_type' => $payload['submission_type'],
            'sent_at' => $sentAt,
            'status' => $status,
            'signatory_sequence' => $signatorySequence,
            'collaboration' => [
                'dependent_organization_ids' => array_map(
                    static fn (string $id): string => DynamoKeys::organization($id),
                    $dependentOrgIds,
                ),
            ],
            'GSI1PK' => DynamoKeys::organization($organizationId),
            'GSI1SK' => DynamoKeys::submission($submissionId),
            'activity_classification' => $payload['activity_classification'],
            'proponents' => $payload['proponents'],
            'activity_details' => $payload['activity_details'],
            'institutional_alignment' => $payload['institutional_alignment'],
            'detailed_budget_proposal' => $payload['detailed_budget_proposal'],
            'venue_reservation' => $payload['venue_reservation'],
        ];

        if ($currentSignatory !== null) {
            $item['current_signatory'] = $currentSignatory;
            $item['GSI2PK'] = $currentSignatory;
            $item['GSI2SK'] = $sentAt;
        }

        if ($bookingRefs !== []) {
            $item['booking_refs'] = $bookingRefs;
        }

        return $item;
    }

    /**
     * Validate the payload's reservable selections and build (without writing) the
     * submission-sourced bookings plus their refs. Returns empty when the paper has
     * no reservation.
     *
     * @param  array<string, mixed>  $payload
     * @param  list<array<string, mixed>>  $oldRefs
     * @return array{refs: list<array{pk: string, sk: string}>, items: list<array<string, mixed>>}
     */
    private function planBookings(string $organizationId, string $eventId, string $submissionId, array $payload, array $oldRefs): array
    {
        $venue = $payload['venue_reservation'] ?? [];
        $hasReservation = is_array($venue) && ($venue['has_reservation'] ?? false) === true;
        $reservations = $hasReservation && is_array($venue['reservations'] ?? null) ? $venue['reservations'] : [];

        if ($reservations === []) {
            return ['refs' => [], 'items' => []];
        }

        return $this->bookings->planForSubmission(
            [
                'organization_id' => $organizationId,
                'event_id' => $eventId,
                'submission_id' => $submissionId,
                'expected_participants' => data_get($payload, 'activity_details.expected_participants'),
            ],
            $reservations,
            $oldRefs,
        );
    }

    /**
     * @param  array<string, mixed>  $existing
     * @return list<array<string, mixed>>
     */
    private function existingBookingRefs(array $existing): array
    {
        $refs = $existing['booking_refs'] ?? [];

        return is_array($refs) ? array_values($refs) : [];
    }
}
