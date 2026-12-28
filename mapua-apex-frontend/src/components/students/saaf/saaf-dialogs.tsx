import { ConfirmClearModal } from "@/components/forms/confirm-clear-modal"
import { ConfirmSubmitModal } from "@/components/forms/confirm-submit-modal"
import { SuccessModal } from "@/components/forms/success-modal"
import { useSaafFormContext } from "@/components/students/saaf/saaf-context"
import { useOrgStore } from "@/stores/org-store"

export function SaafDialogs() {
  const { state, actions } = useSaafFormContext()
  const overrideApproval = useOrgStore(
    (s) => s.osaarSubmission?.overrideApproval ?? false
  )
  const isOsaarOverride = state.mode === "osaar" && overrideApproval

  return (
    <>
      <ConfirmClearModal
        open={state.showConfirmClearModal}
        title="Are you sure you want to clear?"
        description="This action will clear the data you have inputted in this section."
        onClose={actions.closeClear}
        onConfirm={actions.confirmClear}
      />

      <ConfirmSubmitModal
        open={state.showConfirmModal}
        description={
          isOsaarOverride
            ? "This action will create and immediately approve this activity (overriding the signatory review sequence)."
            : "This action will submit your student activity form with the data you have inputted."
        }
        isSubmitting={state.isSubmitting}
        onClose={actions.closeConfirm}
        onConfirm={actions.confirmProceed}
      />

      <SuccessModal
        open={state.showSuccessModal}
        title={
          isOsaarOverride
            ? "Activity Created & Approved!"
            : "Activity Application Submitted!"
        }
        actionLabel="Back to Dashboard"
        onAction={actions.dismissSuccess}
      />
    </>
  )
}
