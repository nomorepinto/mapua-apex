import type { ApiCollaboratorStatus } from "@/lib/dynamodb-adapters"
import { cn } from "@/lib/utils"

function formatComplianceStatus(status: string): string {
  switch (status) {
    case "not_submitted":
      return "Not submitted"
    case "not_required":
      return "Not required"
    case "pending":
      return "Under review"
    case "approved":
      return "Approved"
    case "finished":
      return "Finished"
    case "returned":
      return "Returned"
    case "denied":
      return "Denied"
    case "submitted":
      return "Submitted"
    case "cancelled":
      return "Cancelled"
    default:
      return status
  }
}

function statusPillClass(completed: boolean, status: string): string {
  if (completed) {
    return "bg-emerald-50 text-emerald-700 border-emerald-200"
  }
  if (status === "denied" || status === "not_submitted" || status === "cancelled") {
    return "bg-rose-50 text-rose-700 border-rose-200"
  }
  return "bg-amber-50 text-amber-700 border-amber-200"
}

export function CollaboratorComplianceCard({
  statuses,
  requireSeparateProposal,
  waitForCollaboratorSignatories,
}: {
  statuses: ApiCollaboratorStatus[]
  requireSeparateProposal?: boolean
  waitForCollaboratorSignatories?: boolean
}) {
  if (!statuses || statuses.length === 0) return null

  return (
    <div className="rounded-2xl border border-neutral-200 bg-neutral-50/70 p-4 sm:p-5 space-y-3">
      <div className="space-y-0.5">
        <h4 className="text-sm font-bold text-neutral-900">
          Collaborating Organizations Compliance
        </h4>
        <p className="text-xs text-neutral-600">
          {requireSeparateProposal
            ? "Each collaborating organization must complete its own event proposal and post-evaluation under this event to be credited."
            : waitForCollaboratorSignatories === false
              ? "The higher council proceeded without waiting for collaborator signatories. Organizations that do not finish their proposal will not be credited for the event."
              : "Compliance status for collaborating organizations under this event."}
        </p>
      </div>

      <div className="divide-y divide-neutral-200 rounded-xl border border-neutral-200 bg-white">
        {statuses.map((entry) => (
          <div
            key={entry.organization_id}
            className="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:justify-between"
          >
            <div className="min-w-0">
              <p className="truncate text-sm font-semibold text-neutral-900">
                {entry.organization_name}
              </p>
              <div className="mt-1 flex flex-wrap gap-1.5 text-[11px] font-medium">
                <span
                  className={cn(
                    "inline-flex items-center rounded-md border px-2 py-0.5",
                    statusPillClass(entry.proposal_completed, entry.proposal_status)
                  )}
                >
                  Proposal: {formatComplianceStatus(entry.proposal_status)}
                </span>
                {entry.posteval_status !== "not_required" ? (
                  <span
                    className={cn(
                      "inline-flex items-center rounded-md border px-2 py-0.5",
                      statusPillClass(entry.posteval_completed, entry.posteval_status)
                    )}
                  >
                    Post-event: {formatComplianceStatus(entry.posteval_status)}
                  </span>
                ) : null}
              </div>
            </div>

            <span
              className={cn(
                "inline-flex w-fit shrink-0 items-center rounded-full border px-2.5 py-1 text-xs font-bold",
                entry.credited
                  ? "border-emerald-200 bg-emerald-50 text-emerald-700"
                  : "border-rose-200 bg-rose-50 text-rose-700"
              )}
            >
              {entry.credited ? "Credited" : "Not credited"}
            </span>
          </div>
        ))}
      </div>
    </div>
  )
}

