import type { ActionFunctionArgs } from "react-router"

import type { SubmissionActionData } from "@/components/submission/types"
import { invalidateAvailabilityAndBookings } from "@/hooks/reservation-keys"
import { ADMIN_KEYS } from "@/hooks/use-admin"
import { SUBMISSION_KEYS } from "@/hooks/use-submissions"
import { apiClient, ApiError } from "@/lib/api-client"
import { buildSaafApiPayload } from "@/lib/dynamodb-adapters"
import { queryClient } from "@/lib/query-client"
import { useOrgStore } from "@/stores/org-store"

export async function action({
  request,
}: ActionFunctionArgs): Promise<SubmissionActionData> {
  const formData = await request.formData()
  const data = Object.fromEntries(formData.entries())

  if (!data.activityType) {
    return {
      success: false,
      message: "Please select an activity classification",
      errors: { activityType: "Please select an activity classification" },
    }
  }

  const state = useOrgStore.getState()
  const { saafDraft, reservationDraft, osaarSubmission } = state

  if (!saafDraft) {
    return {
      success: false,
      message:
        "Form draft is missing. Please complete the activity application before submitting.",
      errors: { activityType: "Form draft is missing" },
    }
  }

  if (!osaarSubmission?.organizationId) {
    return {
      success: false,
      message:
        "Target organization is missing. Please start the proposal from the OSAAR Create Proposal page.",
      errors: { organization_id: "Target organization is missing" },
    }
  }

  try {
    const basePayload = buildSaafApiPayload(saafDraft, reservationDraft)
    const payload = {
      ...basePayload,
      organization_id: osaarSubmission.organizationId,
      override_approval: osaarSubmission.overrideApproval,
      ...(osaarSubmission.bypassReason.trim()
        ? { bypass_reason: osaarSubmission.bypassReason.trim() }
        : {}),
    }

    await apiClient.post("/admins/submissions", payload)

    state.clearSaafDraft()
    state.clearReservationDraft()
    state.clearSubmissionStart()
    state.clearEditingSubmission()
    state.clearOsaarSubmission()

    queryClient.invalidateQueries({ queryKey: ["admin-submissions"] })
    queryClient.invalidateQueries({ queryKey: ADMIN_KEYS.submissions() })
    queryClient.invalidateQueries({ queryKey: SUBMISSION_KEYS.all })
    invalidateAvailabilityAndBookings(queryClient)

    return {
      success: true,
      message: osaarSubmission.overrideApproval
        ? "Activity created and approved (override)."
        : "Activity proposal submitted to the signatory review queue!",
    }
  } catch (error) {
    console.error("OSAAR submission failed:", error)
    if (error instanceof ApiError && error.status === 409) {
      return {
        success: false,
        message:
          error.message ||
          "A selected slot was just booked by someone else. The submission was not created — pick another time and try again.",
      }
    }
    return {
      success: false,
      message:
        error instanceof Error
          ? error.message
          : "Failed to submit application. Please try again.",
    }
  }
}

