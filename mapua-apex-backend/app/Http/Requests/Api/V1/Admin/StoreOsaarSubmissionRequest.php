<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Http\Requests\Api\V1\SaafSubmissionRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreOsaarSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(
            SaafSubmissionRules::fields(requireEventId: true, bypassLeadTime: true),
            [
                'organization_id' => ['required', 'string', 'max:64'],
                'override_approval' => ['sometimes', 'boolean'],
                'bypass_reason' => ['nullable', 'string', 'max:500'],
            ],
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(
            SaafSubmissionRules::messages(bypassLeadTime: true),
            [
                'organization_id.required' => 'Please select the organization for this activity.',
            ],
        );
    }
}

