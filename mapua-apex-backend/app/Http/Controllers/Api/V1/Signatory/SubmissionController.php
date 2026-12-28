<?php

namespace App\Http\Controllers\Api\V1\Signatory;

use App\Aws\DynamoDb\ApproveSubmission;
use App\Aws\DynamoDb\DenySubmission;
use App\Aws\DynamoDb\DynamoDbItems;
use App\Aws\DynamoDb\DynamoKeys;
use App\Aws\DynamoDb\GetSubmission;
use App\Aws\DynamoDb\ListSignatoryHistory;
use App\Aws\DynamoDb\ListSignatoryQueue;
use App\Aws\DynamoDb\ReturnSubmission;
use App\Aws\DynamoDb\SignatoryChainResolver;
use App\Http\CognitoIdentity;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Signatory\DenySubmissionRequest;
use App\Http\Resources\Api\V1\SubmissionResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SubmissionController extends Controller
{
    public function index(Request $request, ListSignatoryQueue $queue): AnonymousResourceCollection
    {
        return SubmissionResource::collection($queue->handle(CognitoIdentity::signatoryId($request)));
    }

    public function history(Request $request, ListSignatoryHistory $history): AnonymousResourceCollection
    {
        return SubmissionResource::collection($history->handle(CognitoIdentity::signatoryId($request)));
    }

    public function show(
        Request $request,
        string $event,
        string $submission,
        GetSubmission $submissions,
        SignatoryChainResolver $chain,
        ListSignatoryHistory $historyService,
    ): SubmissionResource {
        $item = $submissions->require($event, $submission);
        $signatoryId = CognitoIdentity::signatoryId($request);
        $signatoryKey = DynamoKeys::signatory($signatoryId);

        $isOnDesk = ($item['current_signatory'] ?? null) === $signatoryKey;
        $inSequence = in_array($signatoryKey, (array) ($item['signatory_sequence'] ?? []), true);

        if (! $isOnDesk && ! $inSequence) {
            $hist = $historyService->handle($signatoryId);
            $eventKey = DynamoKeys::event($event);
            $subKey = DynamoKeys::submission($submission);
            $foundInHistory = false;
            foreach ($hist as $h) {
                if (($h['PK'] ?? null) === $eventKey && ($h['SK'] ?? null) === $subKey) {
                    $foundInHistory = true;
                    break;
                }
            }

            if (! $foundInHistory) {
                abort(404);
            }
        }

        $item['signatory_chain'] = $chain->handle($item);

        return new SubmissionResource($item);
    }

    public function approve(
        Request $request,
        string $event,
        string $submission,
        ApproveSubmission $approve,
    ): SubmissionResource {
        return new SubmissionResource($approve->handle(CognitoIdentity::signatoryId($request), $event, $submission));
    }

    public function deny(
        DenySubmissionRequest $request,
        string $event,
        string $submission,
        DenySubmission $deny,
    ): SubmissionResource {
        return new SubmissionResource($deny->handle(
            CognitoIdentity::signatoryId($request),
            $event,
            $submission,
            $request->validated('comment'),
        ));
    }

    public function returnForRevision(
        DenySubmissionRequest $request,
        string $event,
        string $submission,
        ReturnSubmission $return,
    ): SubmissionResource {
        return new SubmissionResource($return->handle(
            CognitoIdentity::signatoryId($request),
            $event,
            $submission,
            $request->validated('comment'),
        ));
    }

    public function updateClassification(
        Request $request,
        string $event,
        string $submission,
        GetSubmission $submissions,
        DynamoDbItems $items,
    ): SubmissionResource {
        $validated = $request->validate([
            'nature' => ['required', 'string', 'in:major,minor,unclassified,Major,Minor,Unclassified'],
        ]);

        $item = $submissions->require($event, $submission);
        $signatory = CognitoIdentity::signatoryId($request);

        if (($item['current_signatory'] ?? null) !== 'SIGNATORY#'.$signatory) {
            abort(404);
        }

        $classification = is_array($item['activity_classification'] ?? null)
            ? $item['activity_classification']
            : [];
        $classification['nature'] = strtolower($validated['nature']);

        $items->patch(
            DynamoKeys::event($event),
            DynamoKeys::submission($submission),
            ['activity_classification' => $classification]
        );

        $item['activity_classification'] = $classification;

        return new SubmissionResource($item);
    }
}
