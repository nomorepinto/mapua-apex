<?php

namespace Tests\Feature\Http\Controllers\Api\V1\Admin;

use Tests\Fakes\InMemoryDynamoDb;
use Tests\Support\DynamoFixtures;
use Tests\Support\SaafPayload;
use Tests\TestCase;

class SubmissionControllerTest extends TestCase
{
    public function test_returns_401_when_student_jwt_is_used(): void
    {
        $response = $this->withStudentAuth()->getJson('/api/v1/admins/submissions');

        $response->assertUnauthorized();
    }

    public function test_lists_all_submissions(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::organization($db);
        DynamoFixtures::submission($db, [
            'GSI1PK' => 'ORGANIZATION#a1b2',
            'GSI1SK' => 'SUBMISSION#s001',
        ]);

        $response = $this->withAdminAuth()->getJson('/api/v1/admins/submissions');

        $response->assertOk()
            ->assertJsonPath('data.0.submission_id', 's001')
            ->assertJsonPath('data.0.organization_name', 'Mapua Computing Society');
    }

    public function test_filters_submissions_by_organization(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::submission($db, [
            'GSI1PK' => 'ORGANIZATION#a1b2',
            'GSI1SK' => 'SUBMISSION#s001',
        ]);
        DynamoFixtures::event($db, 'a1b2', 'e001');
        DynamoFixtures::submission($db, [
            'PK' => 'EVENT#e002',
            'SK' => 'SUBMISSION#s002',
            'GSI1PK' => 'ORGANIZATION#other',
            'GSI1SK' => 'SUBMISSION#s002',
        ]);

        $response = $this->withAdminAuth()->getJson('/api/v1/admins/submissions?organization_id=a1b2');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.submission_id', 's001')
            ->assertJsonPath('data.0.GSI1PK', 'ORGANIZATION#a1b2')
            ->assertJsonPath('data.0.organization_id', 'a1b2');
    }

    public function test_gsi1_query_returns_submissions_and_skips_event_rows(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::event($db, 'a1b2', 'e001');
        DynamoFixtures::submission($db, [
            'GSI1PK' => 'ORGANIZATION#a1b2',
            'GSI1SK' => 'SUBMISSION#s001',
        ]);

        $response = $this->withAdminAuth()->getJson('/api/v1/admins/submissions?'.http_build_query([
            'organization_id' => 'ORGANIZATION#a1b2',
        ]));

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.submission_id', 's001')
            ->assertJsonPath('data.0.GSI1PK', 'ORGANIZATION#a1b2');
    }

    public function test_returns_submission_detail_with_notifications(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::event($db);
        DynamoFixtures::submission($db);
        $db->seed([
            'PK' => 'SUBMISSION#s001',
            'SK' => 'NOTIFICATION#2026-09-11T08:30:00Z',
            'signatory' => 'SIGNATORY#adv001',
            'notif_type' => 'denied',
            'comment' => 'Fix the budget.',
        ]);

        $response = $this->withAdminAuth()->getJson('/api/v1/admins/events/e001/submissions/s001');

        $response->assertOk()
            ->assertJsonPath('data.submission_id', 's001')
            ->assertJsonPath('data.notifications.0.notif_type', 'denied');
        $this->assertArrayNotHasKey('appeals', $response->json('data') ?? []);
    }

    public function test_osaar_can_create_submission_bypassing_10_day_rule_with_normal_sequence(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::organization($db);
        DynamoFixtures::signatory($db, 'adv001', 'Prof. Adviser', 'adviser');
        DynamoFixtures::signatory($db, 'osaar001', 'OSAAR', 'osaar');

        $payload = SaafPayload::valid();
        $payload['organization_id'] = 'a1b2';
        $payload['activity_details']['date_of_event'] = now()->addDays(2)->toDateString();
        $payload['activity_details']['end_date_of_event'] = now()->addDays(2)->toDateString();
        $payload['bypass_reason'] = 'Urgent university directive';

        $response = $this->withAdminAuth(['cognito:groups' => ['osaar']])
            ->postJson('/api/v1/admins/submissions', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.organization_id', 'a1b2')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.current_signatory', 'adv001')
            ->assertJsonPath('data.created_by_osaar', true)
            ->assertJsonPath('data.lead_time_bypassed', true)
            ->assertJsonPath('data.bypass_reason', 'Urgent university directive');

        $submissionId = (string) $response->json('data.submission_id');
        $stored = $db->getItem('EVENT#e001', 'SUBMISSION#'.$submissionId);
        $this->assertSame('SIGNATORY#adv001', $stored['GSI2PK'] ?? null);
    }

    public function test_osaar_can_create_submission_with_override_approval(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::organization($db, 'org-no-desks', 'Direct Org', []);

        $payload = SaafPayload::valid();
        $payload['event_id'] = 'e-urgent';
        $payload['organization_id'] = 'org-no-desks';
        $payload['override_approval'] = true;
        $payload['bypass_reason'] = 'Approved directly by director';
        $payload['activity_details']['date_of_event'] = now()->toDateString();
        $payload['activity_details']['end_date_of_event'] = now()->toDateString();

        $response = $this->withAdminAuth([
            'cognito:groups' => ['osaar'],
            'custom:signatory_id' => 'osaar001',
        ])->postJson('/api/v1/admins/submissions', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.current_signatory', 'osaar001')
            ->assertJsonPath('data.created_by_osaar', true)
            ->assertJsonPath('data.lead_time_bypassed', true)
            ->assertJsonPath('data.approval_overridden', true);

        $submissionId = (string) $response->json('data.submission_id');
        $stored = $db->getItem('EVENT#e-urgent', 'SUBMISSION#'.$submissionId);
        $this->assertArrayNotHasKey('GSI2PK', $stored ?? []);
        $this->assertArrayNotHasKey('GSI2SK', $stored ?? []);
    }

    public function test_osaar_submission_rejects_past_event_date(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::organization($db);

        $payload = SaafPayload::valid();
        $payload['organization_id'] = 'a1b2';
        $payload['activity_details']['date_of_event'] = now()->subDay()->toDateString();
        $payload['activity_details']['end_date_of_event'] = now()->subDay()->toDateString();

        $this->withAdminAuth(['cognito:groups' => ['osaar']])
            ->postJson('/api/v1/admins/submissions', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['activity_details.date_of_event']);
    }

    public function test_cdm_group_cannot_create_osaar_bypass_submission(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::organization($db);

        $payload = SaafPayload::valid();
        $payload['organization_id'] = 'a1b2';
        $payload['activity_details']['date_of_event'] = now()->addDays(2)->toDateString();
        $payload['activity_details']['end_date_of_event'] = now()->addDays(2)->toDateString();

        $this->withAdminAuth(['cognito:groups' => ['cdm']])
            ->postJson('/api/v1/admins/submissions', $payload)
            ->assertForbidden();
    }
}
