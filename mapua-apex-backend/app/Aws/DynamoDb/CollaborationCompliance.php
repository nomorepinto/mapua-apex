<?php

namespace App\Aws\DynamoDb;

/**
 * Derives live per-collaborator compliance and credit status directly from the
 * base EVENT#<id> partition (sibling SUBMISSION# and POSTEVAL# rows).
 *
 * Rules:
 * - Only runs when a submission has dependent_organization_ids AND either
 *   `wait_for_collaborator_signatories === false` or `require_separate_proposal === true`.
 * - A collaborating org is credited for the proposal once it has an approved or
 *   finished separate submission under the same EVENT#.
 * - When `require_separate_proposal === true`, the collaborating org must also
 *   have an approved post-evaluation under the same EVENT# to be fully credited.
 */
final class CollaborationCompliance
{
    public function __construct(
        private DynamoDbItems $items,
        private OrganizationRecords $organizations,
    ) {}

    /**
     * Attach `collaborator_statuses` when the submission is a collaboration
     * with independent signatory / separate-proposal rules enabled.
     *
     * @param  array<string, mixed>  $submission
     * @return array<string, mixed>
     */
    public function attach(array $submission): array
    {
        $collaboration = is_array($submission['collaboration'] ?? null)
            ? $submission['collaboration']
            : [];

        $dependents = $this->dependentOrgIds($collaboration);

        if ($dependents === []) {
            return $submission;
        }

        $waitForSignatories = (bool) ($collaboration['wait_for_collaborator_signatories'] ?? true);
        $requireSeparate = (bool) ($collaboration['require_separate_proposal'] ?? false);

        if ($waitForSignatories && ! $requireSeparate) {
            return $submission;
        }

        $eventId = DynamoKeys::strip($submission['PK'] ?? null, 'EVENT#');

        if (! is_string($eventId) || $eventId === '') {
            return $submission;
        }

        $masterSubId = DynamoKeys::strip($submission['SK'] ?? null, 'SUBMISSION#');
        $eventItems = $this->items->query([
            'KeyConditionExpression' => 'PK = :pk',
            'ExpressionAttributeValues' => [
                ':pk' => ['S' => DynamoKeys::event($eventId)],
            ],
        ]);

        $childSubsByOrg = [];
        $postEvalsByOrg = [];

        foreach ($eventItems as $row) {
            $sk = (string) ($row['SK'] ?? '');
            $orgId = DynamoKeys::strip($row['GSI1PK'] ?? null, 'ORGANIZATION#')
                ?? (is_string($row['organization_id'] ?? null) ? $row['organization_id'] : null);

            if (! is_string($orgId) || $orgId === '') {
                continue;
            }

            if (str_starts_with($sk, 'SUBMISSION#')) {
                $rowSubId = DynamoKeys::strip($sk, 'SUBMISSION#');

                if ($rowSubId === $masterSubId) {
                    continue;
                }

                // Prefer the latest submission if an org filed more than once.
                $existing = $childSubsByOrg[$orgId] ?? null;

                if ($existing === null || strcmp((string) ($row['sent_at'] ?? ''), (string) ($existing['sent_at'] ?? '')) >= 0) {
                    $childSubsByOrg[$orgId] = $row;
                }
            } elseif (str_starts_with($sk, 'POSTEVAL#')) {
                $existing = $postEvalsByOrg[$orgId] ?? null;
                $status = (string) ($row['status'] ?? '');

                if (
                    $existing === null
                    || $status === 'approved'
                    || ($existing['status'] ?? null) !== 'approved'
                        && strcmp((string) ($row['submitted_at'] ?? ''), (string) ($existing['submitted_at'] ?? '')) >= 0
                ) {
                    $postEvalsByOrg[$orgId] = $row;
                }
            }
        }

        $statuses = [];

        foreach ($dependents as $depOrgId) {
            $org = $this->organizations->get($depOrgId);
            $childSub = $childSubsByOrg[$depOrgId] ?? null;
            $postEval = $postEvalsByOrg[$depOrgId] ?? null;

            $proposalStatus = is_array($childSub)
                ? (string) ($childSub['status'] ?? 'pending')
                : 'not_submitted';
            $proposalCompleted = in_array($proposalStatus, ['approved', 'finished'], true);

            $postEvalStatus = $requireSeparate
                ? (is_array($postEval) ? (string) ($postEval['status'] ?? 'submitted') : 'not_submitted')
                : 'not_required';
            $postEvalCompleted = ! $requireSeparate || $postEvalStatus === 'approved';

            $statuses[] = [
                'organization_id' => $depOrgId,
                'organization_name' => is_string($org['name'] ?? null) && $org['name'] !== ''
                    ? $org['name']
                    : $depOrgId,
                'submission_id' => is_array($childSub)
                    ? DynamoKeys::strip($childSub['SK'] ?? null, 'SUBMISSION#')
                    : null,
                'proposal_status' => $proposalStatus,
                'posteval_status' => $postEvalStatus,
                'proposal_completed' => $proposalCompleted,
                'posteval_completed' => $postEvalCompleted,
                'credited' => $proposalCompleted && $postEvalCompleted,
            ];
        }

        $submission['collaborator_statuses'] = $statuses;

        return $submission;
    }

    /**
     * @param  array<string, mixed>  $collaboration
     * @return list<string>
     */
    private function dependentOrgIds(array $collaboration): array
    {
        $raw = $collaboration['dependent_organization_ids'] ?? [];

        if (! is_array($raw)) {
            return [];
        }

        $ids = [];

        foreach ($raw as $entry) {
            $id = DynamoKeys::strip(is_string($entry) ? $entry : null, 'ORGANIZATION#');

            if (is_string($id) && $id !== '') {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }
}

