<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class SubmissionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $item = is_array($this->resource) ? $this->resource : [];
        $organizationKey = $this->stringAttribute($item['GSI1PK'] ?? null);

        return [
            'event_id' => $this->idAfterPrefix($item['PK'] ?? null, 'EVENT#'),
            'submission_id' => $this->idAfterPrefix($item['SK'] ?? null, 'SUBMISSION#'),
            'GSI1PK' => $organizationKey,
            'organization_id' => $this->idAfterPrefix($organizationKey, 'ORGANIZATION#'),
            'organization_name' => $this->stringAttribute($item['organization_name'] ?? null),
            'submission_type' => $item['submission_type'] ?? null,
            'sent_at' => $item['sent_at'] ?? null,
            'status' => $item['status'] ?? null,
            'current_signatory' => $this->idAfterPrefix($item['current_signatory'] ?? null, 'SIGNATORY#'),
            'signatory_sequence' => array_values(array_filter(array_map(
                fn ($id): ?string => $this->idAfterPrefix($id, 'SIGNATORY#'),
                (array) ($item['signatory_sequence'] ?? []),
            ))),
            // Detail-only: the ordered, display-ready approval chain (each entry
            // carries its role plus the organization that desk belongs to). Only
            // present when a controller resolved it, so index payloads stay lean.
            'signatory_chain' => $this->when(
                array_key_exists('signatory_chain', $item),
                fn () => $item['signatory_chain'] ?? [],
            ),
            'role' => $this->stringAttribute($item['role'] ?? null) ?? 'proponent',
            'collaboration' => [
                'dependent_organization_ids' => array_values(array_filter(array_map(
                    fn ($id): ?string => $this->idAfterPrefix($id, 'ORGANIZATION#'),
                    (array) data_get($item, 'collaboration.dependent_organization_ids', []),
                ))),
                'wait_for_collaborator_signatories' => (bool) data_get($item, 'collaboration.wait_for_collaborator_signatories', true),
                'require_separate_proposal' => (bool) data_get($item, 'collaboration.require_separate_proposal', false),
            ],
            'parent_submission_id' => $this->when(
                array_key_exists('parent_submission_id', $item),
                fn () => $this->idAfterPrefix($item['parent_submission_id'], 'SUBMISSION#'),
            ),
            'is_separate_collab_proposal' => $this->when(
                array_key_exists('is_separate_collab_proposal', $item),
                fn () => (bool) $item['is_separate_collab_proposal'],
            ),
            'collaborator_statuses' => $this->when(
                array_key_exists('collaborator_statuses', $item),
                fn () => $item['collaborator_statuses'] ?? [],
            ),
            'activity_classification' => $item['activity_classification'] ?? null,
            'proponents' => $item['proponents'] ?? [],
            'activity_details' => $item['activity_details'] ?? null,
            'institutional_alignment' => $item['institutional_alignment'] ?? null,
            'detailed_budget_proposal' => $item['detailed_budget_proposal'] ?? null,
            'venue_reservation' => $item['venue_reservation'] ?? null,
            'created_by_osaar' => $this->when(
                array_key_exists('created_by_osaar', $item),
                fn () => (bool) $item['created_by_osaar'],
            ),
            'lead_time_bypassed' => $this->when(
                array_key_exists('lead_time_bypassed', $item),
                fn () => (bool) $item['lead_time_bypassed'],
            ),
            'approval_overridden' => $this->when(
                array_key_exists('approval_overridden', $item),
                fn () => (bool) $item['approval_overridden'],
            ),
            'bypass_reason' => $this->when(
                array_key_exists('bypass_reason', $item),
                fn () => $this->stringAttribute($item['bypass_reason']),
            ),
        ];
    }

    private function stringAttribute(mixed $value): ?string
    {
        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (is_array($value) && is_string($value['S'] ?? null) && $value['S'] !== '') {
            return $value['S'];
        }

        return null;
    }

    private function idAfterPrefix(mixed $value, string $prefix): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return Str::chopStart($value, $prefix);
    }
}
