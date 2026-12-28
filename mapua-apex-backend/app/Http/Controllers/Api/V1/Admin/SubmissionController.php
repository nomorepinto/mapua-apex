<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Aws\DynamoDb\GetSubmissionAudit;
use App\Aws\DynamoDb\ScanSubmissions;
use App\Aws\DynamoDb\WriteSubmission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreOsaarSubmissionRequest;
use App\Http\Resources\Api\V1\SubmissionAuditResource;
use App\Http\Resources\Api\V1\SubmissionResource;
use App\Support\Email\SubmissionEmailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SubmissionController extends Controller
{
    public function index(Request $request, ScanSubmissions $scan): AnonymousResourceCollection
    {
        return SubmissionResource::collection($scan->handle([
            'status' => is_string($request->query('status')) ? $request->query('status') : null,
            'activity_type' => is_string($request->query('activity_type')) ? $request->query('activity_type') : null,
            'organization_id' => is_string($request->query('organization_id')) ? $request->query('organization_id') : null,
        ]));
    }

    public function store(
        StoreOsaarSubmissionRequest $request,
        WriteSubmission $write,
        SubmissionEmailer $emailer,
    ): JsonResponse {
        $claims = $request->attributes->get('cognito_user')['claims'] ?? [];
        $rawGroups = $claims['cognito:groups'] ?? [];
        $groups = is_array($rawGroups) ? $rawGroups : (is_string($rawGroups) && $rawGroups !== '' ? [$rawGroups] : []);
        $normalized = array_map(strtolower(...), array_filter($groups, 'is_string'));

        if (! array_intersect($normalized, ['osaar', 'admin', 'super_admin'])) {
            abort(403, 'Only OSAAR or admin users may create submissions bypassing the 10-day requirement.');
        }

        $validated = $request->validated();
        $actorSignatoryId = $request->attributes->get('cognito.signatory_id');
        $actorSignatoryId = is_string($actorSignatoryId) && $actorSignatoryId !== '' ? $actorSignatoryId : null;

        $item = $write->createForOsaar((string) $validated['organization_id'], $validated, $actorSignatoryId);

        if (($item['status'] ?? null) === 'pending') {
            $emailer->submitted($item);
        }

        return (new SubmissionResource($item))->response()->setStatusCode(201);
    }

    public function show(string $event, string $submission, GetSubmissionAudit $audit): SubmissionAuditResource
    {
        return new SubmissionAuditResource($audit->handle($event, $submission));
    }
}
