<?php

namespace Tests\Feature\Http\Controllers\Api\V1\Student;

use Tests\Fakes\InMemoryDynamoDb;
use Tests\Support\DynamoFixtures;
use Tests\Support\SaafPayload;
use Tests\TestCase;

class CollaborationSubmissionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        InMemoryDynamoDb::bind($this);
    }

    public function test_create_stores_the_collaboration_and_a_dependent_pointer(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::organization($db, 'a1b2', 'Proponent', [
            ['role' => 'adviser', 'signatory_id' => 'adv001'],
        ]);
        DynamoFixtures::organization($db, 'dep1', 'Dependent One', [
            ['role' => 'adviser', 'signatory_id' => 'adv002'],
        ]);

        $response = $this->withStudentAuth()->postJson(
            '/api/v1/students/submissions',
            SaafPayload::valid([
                'collaboration' => ['dependent_organization_ids' => ['dep1']],
            ]),
        );

        $response->assertCreated()
            ->assertJsonPath('data.role', 'proponent')
            ->assertJsonPath('data.collaboration.dependent_organization_ids', ['dep1']);

        $submissionId = $response->json('data.submission_id');
        $this->assertIsString($submissionId);

        $stored = $db->find('EVENT#e001', 'SUBMISSION#'.$submissionId);
        $this->assertSame(['ORGANIZATION#dep1'], $stored['collaboration']['dependent_organization_ids'] ?? null);

        $pointer = $db->find('ORGANIZATION#dep1', 'COLLAB#e001#'.$submissionId);
        $this->assertNotNull($pointer);
        $this->assertSame('e001', $pointer['event_id'] ?? null);
        $this->assertSame($submissionId, $pointer['submission_id'] ?? null);
    }

    public function test_create_rejects_an_unknown_dependent_organization(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::organization($db, 'a1b2', 'Proponent', [
            ['role' => 'adviser', 'signatory_id' => 'adv001'],
        ]);

        $this->withStudentAuth()
            ->postJson('/api/v1/students/submissions', SaafPayload::valid([
                'collaboration' => ['dependent_organization_ids' => ['ghost']],
            ]))
            ->assertUnprocessable();
    }

    public function test_a_dependent_can_read_the_shared_submission(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::event($db, org: 'a1b2');
        DynamoFixtures::submission($db, [
            'collaboration' => ['dependent_organization_ids' => ['ORGANIZATION#dep1']],
        ]);

        $this->withStudentAuth(['custom:organization_id' => 'dep1'])
            ->getJson('/api/v1/students/events/e001/submissions/s001')
            ->assertOk()
            ->assertJsonPath('data.submission_id', 's001')
            ->assertJsonPath('data.role', 'dependent');
    }

    public function test_an_unrelated_organization_gets_404(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::event($db, org: 'a1b2');
        DynamoFixtures::submission($db, [
            'collaboration' => ['dependent_organization_ids' => ['ORGANIZATION#dep1']],
        ]);

        $this->withStudentAuth(['custom:organization_id' => 'stranger'])
            ->getJson('/api/v1/students/events/e001/submissions/s001')
            ->assertNotFound();
    }

    public function test_a_dependent_can_read_the_shared_notifications(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::event($db, org: 'a1b2');
        DynamoFixtures::submission($db, [
            'collaboration' => ['dependent_organization_ids' => ['ORGANIZATION#dep1']],
        ]);

        $this->withStudentAuth(['custom:organization_id' => 'dep1'])
            ->getJson('/api/v1/students/events/e001/submissions/s001/notifications')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public function test_a_dependent_cannot_edit_but_the_proponent_can(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::organization($db, 'a1b2', 'Proponent', [
            ['role' => 'adviser', 'signatory_id' => 'adv001'],
        ]);
        DynamoFixtures::organization($db, 'dep1', 'Dependent One', [
            ['role' => 'adviser', 'signatory_id' => 'adv002'],
        ]);
        DynamoFixtures::event($db, org: 'a1b2');
        DynamoFixtures::submission($db, [
            'status' => 'returned',
            'collaboration' => ['dependent_organization_ids' => ['ORGANIZATION#dep1']],
        ]);

        $payload = SaafPayload::valid();
        unset($payload['event_id']);

        $this->withStudentAuth(['custom:organization_id' => 'dep1'])
            ->putJson('/api/v1/students/events/e001/submissions/s001', $payload)
            ->assertNotFound();

        $this->withStudentAuth()
            ->putJson('/api/v1/students/events/e001/submissions/s001', $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_the_index_tags_proponent_and_dependent_rows(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::event($db, org: 'a1b2');
        DynamoFixtures::submission($db, [
            'collaboration' => ['dependent_organization_ids' => ['ORGANIZATION#dep1']],
        ]);
        $db->seed([
            'PK' => 'ORGANIZATION#dep1',
            'SK' => 'COLLAB#e001#s001',
            'event_id' => 'e001',
            'submission_id' => 's001',
            'sent_at' => '2026-09-10T14:00:00Z',
        ]);

        // Proponent sees its own paper tagged as proponent.
        $this->withStudentAuth()
            ->getJson('/api/v1/students/submissions')
            ->assertOk()
            ->assertJsonPath('data.0.submission_id', 's001')
            ->assertJsonPath('data.0.role', 'proponent');

        // Dependent sees the shared paper tagged as dependent.
        $this->withStudentAuth(['custom:organization_id' => 'dep1'])
            ->getJson('/api/v1/students/submissions')
            ->assertOk()
            ->assertJsonPath('data.0.submission_id', 's001')
            ->assertJsonPath('data.0.role', 'dependent');
    }

    public function test_the_detail_exposes_an_org_qualified_signatory_chain(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::organization($db, 'a1b2', 'Proponent', [
            ['role' => 'adviser', 'signatory_id' => 'adv001'],
            ['role' => 'dean', 'signatory_id' => 'dean001'],
        ]);
        DynamoFixtures::organization($db, 'dep1', 'Dependent One', [
            ['role' => 'adviser', 'signatory_id' => 'adv002'],
        ]);
        DynamoFixtures::event($db, org: 'a1b2');
        DynamoFixtures::submission($db, [
            'GSI1PK' => 'ORGANIZATION#a1b2',
            'signatory_sequence' => ['SIGNATORY#adv001', 'SIGNATORY#adv002', 'SIGNATORY#dean001', 'SIGNATORY#osaar001'],
            'collaboration' => ['dependent_organization_ids' => ['ORGANIZATION#dep1']],
        ]);

        $this->withStudentAuth()
            ->getJson('/api/v1/students/events/e001/submissions/s001')
            ->assertOk()
            ->assertJsonPath('data.signatory_chain', [
                ['signatory_id' => 'adv001', 'role' => 'adviser', 'organization_id' => 'a1b2', 'organization_name' => 'Proponent'],
                ['signatory_id' => 'adv002', 'role' => 'adviser', 'organization_id' => 'dep1', 'organization_name' => 'Dependent One'],
                ['signatory_id' => 'dean001', 'role' => 'dean', 'organization_id' => 'a1b2', 'organization_name' => 'Proponent'],
                ['signatory_id' => 'osaar001', 'role' => 'osaar', 'organization_id' => null, 'organization_name' => null],
            ]);
    }

    public function test_the_index_omits_the_signatory_chain(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::event($db, org: 'a1b2');
        DynamoFixtures::submission($db, [
            'GSI1PK' => 'ORGANIZATION#a1b2',
            'signatory_sequence' => ['SIGNATORY#adv001'],
        ]);

        $this->withStudentAuth()
            ->getJson('/api/v1/students/submissions')
            ->assertOk()
            ->assertJsonMissingPath('data.0.signatory_chain');
    }

    public function test_the_organization_directory_lists_id_and_name(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::organization($db, 'a1b2', 'Proponent');
        DynamoFixtures::organization($db, 'dep1', 'Dependent One');

        $this->withStudentAuth()
            ->getJson('/api/v1/students/organizations')
            ->assertOk()
            ->assertJsonPath('data.0.organization_id', 'a1b2')
            ->assertJsonPath('data.0.name', 'Proponent');
    }

    public function test_higher_council_can_skip_waiting_for_collaborator_signatories(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::organization($db, 'hc1', 'Higher Council', [
            ['role' => 'adviser', 'signatory_id' => 'adv-hc'],
        ], ['is_higher_council' => true]);
        DynamoFixtures::organization($db, 'dep1', 'Dependent One', [
            ['role' => 'adviser', 'signatory_id' => 'adv-dep'],
        ]);

        $payload = SaafPayload::valid();
        $payload['event_id'] = 'e-hc';
        $payload['collaboration'] = [
            'dependent_organization_ids' => ['dep1'],
            'wait_for_collaborator_signatories' => false,
            'require_separate_proposal' => false,
        ];

        $response = $this->withStudentAuth(['custom:organization_id' => 'hc1'])
            ->postJson('/api/v1/students/submissions', $payload)
            ->assertCreated()
            ->assertJsonPath('data.collaboration.wait_for_collaborator_signatories', false)
            ->assertJsonPath('data.collaboration.require_separate_proposal', false)
            ->assertJsonPath('data.signatory_sequence', ['adv-hc', 'osaar001']);

        $masterSubId = (string) $response->json('data.submission_id');

        // Dependent is not credited until it completes its own proposal.
        $this->withStudentAuth(['custom:organization_id' => 'hc1'])
            ->getJson('/api/v1/students/events/e-hc/submissions/'.$masterSubId)
            ->assertOk()
            ->assertJsonPath('data.collaborator_statuses.0.organization_id', 'dep1')
            ->assertJsonPath('data.collaborator_statuses.0.proposal_status', 'not_submitted')
            ->assertJsonPath('data.collaborator_statuses.0.credited', false);
    }

    public function test_separate_proposal_under_same_event_tracks_proposal_and_posteval_credit(): void
    {
        $db = InMemoryDynamoDb::bind($this);
        DynamoFixtures::organization($db, 'hc1', 'Higher Council', [
            ['role' => 'adviser', 'signatory_id' => 'adv-hc'],
        ], ['is_higher_council' => true]);
        DynamoFixtures::organization($db, 'dep1', 'Dependent One', [
            ['role' => 'adviser', 'signatory_id' => 'adv-dep'],
        ]);
        DynamoFixtures::event($db, org: 'hc1', eventId: 'e-shared');
        DynamoFixtures::submission($db, [
            'PK' => 'EVENT#e-shared',
            'SK' => 'SUBMISSION#s-master',
            'GSI1PK' => 'ORGANIZATION#hc1',
            'GSI1SK' => 'SUBMISSION#s-master',
            'status' => 'approved',
            'collaboration' => [
                'dependent_organization_ids' => ['ORGANIZATION#dep1'],
                'wait_for_collaborator_signatories' => false,
                'require_separate_proposal' => true,
            ],
        ]);

        // Dependent files its own proposal under the same event_id.
        $childPayload = SaafPayload::valid();
        $childPayload['event_id'] = 'e-shared';
        $childPayload['parent_submission_id'] = 's-master';

        $childResponse = $this->withStudentAuth(['custom:organization_id' => 'dep1'])
            ->postJson('/api/v1/students/submissions', $childPayload)
            ->assertCreated()
            ->assertJsonPath('data.event_id', 'e-shared')
            ->assertJsonPath('data.parent_submission_id', 's-master')
            ->assertJsonPath('data.is_separate_collab_proposal', true)
            ->assertJsonPath('data.signatory_sequence', ['adv-dep', 'osaar001']);

        $childSubId = (string) $childResponse->json('data.submission_id');

        // Proposal is still pending -> not credited yet.
        $this->withStudentAuth(['custom:organization_id' => 'hc1'])
            ->getJson('/api/v1/students/events/e-shared/submissions/s-master')
            ->assertOk()
            ->assertJsonPath('data.collaborator_statuses.0.proposal_status', 'pending')
            ->assertJsonPath('data.collaborator_statuses.0.posteval_status', 'not_submitted')
            ->assertJsonPath('data.collaborator_statuses.0.credited', false);

        // Once child proposal is approved AND its post-eval is approved -> credited.
        $child = $db->find('EVENT#e-shared', 'SUBMISSION#'.$childSubId);
        $child['status'] = 'approved';
        $db->seed($child);
        $db->seed([
            'PK' => 'EVENT#e-shared',
            'SK' => 'POSTEVAL#pe-dep',
            'entity_type' => 'posteval',
            'GSI1PK' => 'ORGANIZATION#dep1',
            'GSI1SK' => 'POSTEVAL#pe-dep',
            'organization_id' => 'dep1',
            'event_id' => 'e-shared',
            'submission_id' => $childSubId,
            'status' => 'approved',
            'submitted_at' => '2026-10-06T09:00:00Z',
        ]);

        $this->withStudentAuth(['custom:organization_id' => 'hc1'])
            ->getJson('/api/v1/students/events/e-shared/submissions/s-master')
            ->assertOk()
            ->assertJsonPath('data.collaborator_statuses.0.proposal_completed', true)
            ->assertJsonPath('data.collaborator_statuses.0.posteval_completed', true)
            ->assertJsonPath('data.collaborator_statuses.0.credited', true);
    }
}
