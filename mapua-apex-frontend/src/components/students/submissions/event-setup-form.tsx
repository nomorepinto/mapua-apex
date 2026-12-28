import { FormPageHeader } from "@/components/forms/form-page-header"
import {
  useSubmissionsStart,
  type SubmissionStartMode,
} from "@/components/students/submissions/submissions-start-context"
import { Button } from "@/components/ui/button"
import { Field, FieldLabel } from "@/components/ui/field"
import { Input } from "@/components/ui/input"
import {
  Select,
  SelectItem,
  SelectPopup,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import { layout } from "@/config"
import { useOrganizationsQuery } from "@/hooks/use-admin"
import { cn } from "@/lib/utils"

const FACILITY_ITEMS: { label: string; value: "yes" | "no" }[] = [
  { label: "Yes, reserve school facilities", value: "yes" },
  { label: "No, do not reserve facilities", value: "no" },
]

const APPROVAL_MODE_ITEMS: { label: string; value: "normal" | "override" }[] = [
  { label: "Normal signatory review sequence", value: "normal" },
  { label: "Override approval (auto-approve immediately)", value: "override" },
]

function OsaarOrganizationField() {
  const { state, actions } = useSubmissionsStart()
  const orgsQuery = useOrganizationsQuery()
  const orgItems = (orgsQuery.data ?? [])
    .slice()
    .sort((a, b) => (a.name || a.organization_id).localeCompare(b.name || b.organization_id))
    .map((org) => ({
      value: org.organization_id,
      label: org.name || org.organization_id,
    }))

  return (
    <Field className="w-full">
      <FieldLabel htmlFor="organizationId">
        Organization <span className="text-red-500">*</span>
      </FieldLabel>
      <Select
        items={orgItems}
        itemToStringValue={(item) => item.value}
        name="organizationId"
        value={orgItems.find((item) => item.value === state.organizationId) ?? null}
        onValueChange={(item) =>
          actions.changeOrganization(item?.value ?? "", item?.label ?? "")
        }
      >
        <SelectTrigger
          id="organizationId"
          className="w-full border-neutral-200 bg-white text-neutral-900"
        >
          <SelectValue
            placeholder={
              orgsQuery.isLoading
                ? "Loading organizations…"
                : "Select an organization"
            }
          />
        </SelectTrigger>
        <SelectPopup className="bg-white text-neutral-900">
          {orgItems.map((item) => (
            <SelectItem
              key={item.value}
              value={item}
              className="text-neutral-900 data-highlighted:bg-neutral-100 data-highlighted:text-neutral-900"
            >
              {item.label}
            </SelectItem>
          ))}
        </SelectPopup>
      </Select>
    </Field>
  )
}

export function EventSetupForm({
  mode = "student",
}: {
  mode?: SubmissionStartMode
}) {
  const { state, actions } = useSubmissionsStart()
  const isOsaar = mode === "osaar"
  const approvalValue = state.overrideApproval ? "override" : "normal"

  return (
    <div id="submission-start-form" className={cn(layout.stack, "w-full")}>
      <FormPageHeader
        title={
          isOsaar
            ? "Create Activity Proposal (OSAAR)"
            : "Create your Activity Proposal"
        }
        subtitle={
          isOsaar
            ? "Academic Term: 2026 - 2027 • 10-day lead-time requirement is bypassed for OSAAR submissions"
            : "Academic Term: 2026 - 2027 • Enter your event title and facility reservation preference"
        }
      />

      <form
        noValidate
        onSubmit={actions.submit}
        className={cn(layout.section, "space-y-6")}
      >
        {isOsaar ? <OsaarOrganizationField /> : null}

        <Field className="w-full">
          <FieldLabel htmlFor="eventName">
            Event name <span className="text-red-500">*</span>
          </FieldLabel>
          <Input
            id="eventName"
            name="eventName"
            nativeInput
            autoComplete="off"
            placeholder="e.g. Tech Week 2026"
            maxLength={60}
            type="text"
            value={state.eventName}
            onChange={(event) => actions.changeEventName(event.target.value)}
            className={cn(
              Boolean(state.error) && "!border-red-500 focus-visible:!ring-red-500"
            )}
          />
          {state.error ? (
            <p className="mt-1.5 text-sm font-normal text-red-600">
              {state.error}
            </p>
          ) : null}
        </Field>

        <Field className="w-full">
          <FieldLabel htmlFor="reserveFacilities">
            Are you going to reserve school facilities? <span className="text-red-500">*</span>
          </FieldLabel>
          <Select
            items={FACILITY_ITEMS}
            itemToStringValue={(item) => item.value}
            name="reserveFacilities"
            value={
              FACILITY_ITEMS.find(
                (item) => item.value === state.reserveFacilities
              ) ?? null
            }
            onValueChange={(item) =>
              actions.changeReserveFacilities(item?.value ?? "")
            }
          >
            <SelectTrigger
              id="reserveFacilities"
              className="w-full border-neutral-200 bg-white text-neutral-900"
            >
              <SelectValue placeholder="Select an option" />
            </SelectTrigger>
            <SelectPopup className="bg-white text-neutral-900">
              {FACILITY_ITEMS.map((item) => (
                <SelectItem
                  key={item.value}
                  value={item}
                  className="text-neutral-900 data-highlighted:bg-neutral-100 data-highlighted:text-neutral-900"
                >
                  {item.label}
                </SelectItem>
              ))}
            </SelectPopup>
          </Select>
        </Field>

        {isOsaar ? (
          <>
            <Field className="w-full">
              <FieldLabel htmlFor="approvalMode">
                Approval routing <span className="text-red-500">*</span>
              </FieldLabel>
              <Select
                items={APPROVAL_MODE_ITEMS}
                itemToStringValue={(item) => item.value}
                name="approvalMode"
                value={
                  APPROVAL_MODE_ITEMS.find(
                    (item) => item.value === approvalValue
                  ) ?? APPROVAL_MODE_ITEMS[0]
                }
                onValueChange={(item) =>
                  actions.changeOverrideApproval(item?.value === "override")
                }
              >
                <SelectTrigger
                  id="approvalMode"
                  className="w-full border-neutral-200 bg-white text-neutral-900"
                >
                  <SelectValue placeholder="Select approval routing" />
                </SelectTrigger>
                <SelectPopup className="bg-white text-neutral-900">
                  {APPROVAL_MODE_ITEMS.map((item) => (
                    <SelectItem
                      key={item.value}
                      value={item}
                      className="text-neutral-900 data-highlighted:bg-neutral-100 data-highlighted:text-neutral-900"
                    >
                      {item.label}
                    </SelectItem>
                  ))}
                </SelectPopup>
              </Select>
              <p className="mt-1 text-xs text-neutral-500">
                {state.overrideApproval
                  ? "Skips the signatory review queue and marks this event as approved immediately."
                  : "Routes through the organization's normal signatory approval sequence (Adviser, Dean if co-curricular, OSAAR, CDM if reserving facilities)."}
              </p>
            </Field>

            <Field className="w-full">
              <FieldLabel htmlFor="bypassReason">
                Reason for bypass / override (optional)
              </FieldLabel>
              <Input
                id="bypassReason"
                name="bypassReason"
                nativeInput
                autoComplete="off"
                placeholder="e.g. Urgent university-wide directive"
                maxLength={500}
                type="text"
                value={state.bypassReason}
                onChange={(event) => actions.changeBypassReason(event.target.value)}
              />
            </Field>
          </>
        ) : null}

        <div className="flex justify-center pt-2">
          <Button type="submit" className="min-w-40 sm:min-w-48">
            Continue
          </Button>
        </div>
      </form>
    </div>
  )
}