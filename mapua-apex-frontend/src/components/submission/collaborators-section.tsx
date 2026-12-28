import { useMemo } from "react"

import { Checkbox } from "@/components/ui/checkbox"
import {
  Select,
  SelectItem,
  SelectPopup,
  SelectSeparator,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import { layout } from "@/config"
import { useOrganizationsQuery } from "@/hooks/use-admin"
import {
  useAvailableOrganizationsQuery,
  useCurrentOrganizationQuery,
} from "@/hooks/use-submissions"
import { useOrgStore } from "@/stores/org-store"
import { cn } from "@/lib/utils"

/**
 * Sentinel row standing for "no collaborating organizations". It is never part
 * of the draft: choosing it clears `dependentOrgs`, and an empty selection is
 * rendered back as this row so the default is explicit instead of looking like
 * an unanswered question.
 */
const NO_COLLABORATION = "__no_collaboration__"

/**
 * Multi-select dropdown of dependent organizations for a collaborative
 * submission. The proponent (current) organization is excluded; the default is
 * no collaboration. Higher-council proponents with selected collaborators also
 * see controls for waiting on collaborator signatories and requiring separate
 * proposals (plus post-eval) under the same event.
 */
export function CollaboratorsSection({
  value,
  onChange,
  useAdminCatalog = false,
  waitForCollaboratorSignatories = true,
  requireSeparateProposal = false,
  onWaitForSignatoriesChange,
  onRequireSeparateProposalChange,
  isSeparateChild = false,
}: {
  value: string[]
  onChange: (ids: string[]) => void
  useAdminCatalog?: boolean
  waitForCollaboratorSignatories?: boolean
  requireSeparateProposal?: boolean
  onWaitForSignatoriesChange?: (wait: boolean) => void
  onRequireSeparateProposalChange?: (required: boolean) => void
  isSeparateChild?: boolean
}) {
  const adminOrgsQuery = useOrganizationsQuery({ enabled: useAdminCatalog })
  const studentOrgsQuery = useAvailableOrganizationsQuery({ enabled: !useAdminCatalog })
  const currentOrgQuery = useCurrentOrganizationQuery({ enabled: !useAdminCatalog })
  const osaarOrgId = useOrgStore((state) => state.osaarSubmission?.organizationId)

  const organizationsQuery = useAdminCatalog ? adminOrgsQuery : studentOrgsQuery
  const currentOrgId = useAdminCatalog
    ? osaarOrgId
    : currentOrgQuery.data?.organization_id

  const isHigherCouncil = useMemo(() => {
    if (useAdminCatalog) {
      const target = (adminOrgsQuery.data ?? []).find(
        (org) => org.organization_id === osaarOrgId
      )
      return Boolean(target?.is_higher_council)
    }
    return Boolean(currentOrgQuery.data?.is_higher_council)
  }, [useAdminCatalog, adminOrgsQuery.data, osaarOrgId, currentOrgQuery.data?.is_higher_council])

  const options = useMemo(() => {
    const organizations = organizationsQuery.data || []
    return organizations
      .filter((org) => org.organization_id && org.organization_id !== currentOrgId)
      .sort((left, right) =>
        (left.name || left.organization_id).localeCompare(
          right.name || right.organization_id
        )
      )
  }, [organizationsQuery.data, currentOrgId])

  const nameById = useMemo(() => {
    const names = new Map<string, string>()
    options.forEach((org) =>
      names.set(org.organization_id, org.name || org.organization_id)
    )
    return names
  }, [options])

  // An empty selection is shown as the explicit "No collaboration" row.
  const selected = value.length === 0 ? [NO_COLLABORATION] : value

  // Compact trigger summary for the coss multi-select render function.
  const renderValue = (items: string[]) => {
    const first = items[0] ?? ""
    if (items.length === 0 || first === NO_COLLABORATION) {
      return "No collaboration"
    }
    const label = nameById.get(first) ?? first
    return items.length > 1 ? `${label} (+${items.length - 1} more)` : label
  }

  const handleValueChange = (next: string[]) => {
    // Picking "No collaboration" drops every dependent organization; picking an
    // organization drops the sentinel.
    if (next.includes(NO_COLLABORATION) && value.length > 0) {
      onChange([])
      return
    }
    onChange(next.filter((id) => id !== NO_COLLABORATION))
  }

  if (isSeparateChild) {
    return (
      <section className={cn(layout.section, "mt-4")}>
        <div className="space-y-1">
          <h3 className="text-base font-bold text-neutral-900">
            Linked Collaboration Proposal
          </h3>
          <p className="text-sm text-neutral-600">
            This proposal is linked to a higher council collaboration event. It
            will be routed through your organization&apos;s own signatories under
            the same event record so your organization can be credited.
          </p>
        </div>
      </section>
    )
  }

  return (
    <section className={cn(layout.section, "mt-4")}>
      <div className="mb-3 space-y-1">
        <h3 className="text-base font-bold text-neutral-900">
          Collaborating Organizations
        </h3>
        <p className="text-sm text-neutral-500">
          Optional — the default is no collaboration. Dependent organizations
          receive a read-only copy of this application and its notifications.
          Only your organization can edit or resubmit.
        </p>
      </div>

      {organizationsQuery.isLoading ? (
        <p className="text-sm text-neutral-500">Loading organizations…</p>
      ) : organizationsQuery.isError ? (
        <p className="text-sm text-red-600">
          Could not load the organization list.
        </p>
      ) : options.length === 0 ? (
        <p className="text-sm text-neutral-500">
          No other organizations are available to collaborate with.
        </p>
      ) : (
        <div className="space-y-4">
          <Select
            multiple
            aria-label="Collaborating organizations"
            value={selected}
            onValueChange={(next) => handleValueChange(next as string[])}
          >
            <SelectTrigger>
              <SelectValue>{renderValue}</SelectValue>
            </SelectTrigger>
            <SelectPopup alignItemWithTrigger={false}>
              <SelectItem value={NO_COLLABORATION}>No collaboration</SelectItem>
              <SelectSeparator />
              {options.map((org) => (
                <SelectItem key={org.organization_id} value={org.organization_id}>
                  {org.name || org.organization_id}
                </SelectItem>
              ))}
            </SelectPopup>
          </Select>

          {isHigherCouncil && value.length > 0 ? (
            <div className="space-y-3 rounded-xl border border-neutral-200 bg-neutral-50/80 p-4">
              <p className="text-xs font-bold tracking-wide text-neutral-700 uppercase">
                Higher Council Collaboration Options
              </p>

              <label className="flex items-start gap-3 cursor-pointer">
                <Checkbox
                  checked={waitForCollaboratorSignatories}
                  onCheckedChange={(checked) =>
                    onWaitForSignatoriesChange?.(Boolean(checked))
                  }
                  className="mt-0.5"
                />
                <span className="space-y-0.5">
                  <span className="block text-sm font-semibold text-neutral-900">
                    Wait for collaborating organizations&apos; signatories before pushing through
                  </span>
                  <span className="block text-xs text-neutral-600">
                    When unchecked, your council still completes its own signatory
                    chain without waiting. Collaborating organizations that do not
                    finish their proposal will not be credited for the event.
                  </span>
                </span>
              </label>

              <label className="flex items-start gap-3 cursor-pointer">
                <Checkbox
                  checked={requireSeparateProposal}
                  onCheckedChange={(checked) =>
                    onRequireSeparateProposalChange?.(Boolean(checked))
                  }
                  className="mt-0.5"
                />
                <span className="space-y-0.5">
                  <span className="block text-sm font-semibold text-neutral-900">
                    Require separate proposal from collaborating organizations (same event)
                  </span>
                  <span className="block text-xs text-neutral-600">
                    When checked, each collaborating organization must submit its own
                    event proposal and post-evaluation under this same event to
                    comply and be credited.
                  </span>
                </span>
              </label>
            </div>
          ) : null}
        </div>
      )}
    </section>
  )
}
