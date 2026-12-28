/* eslint-disable react-refresh/only-export-components */
import {
  createContext,
  useState,
  type FormEvent,
  type ReactNode,
} from "react"
import { use } from "react"
import { useNavigate, useSearchParams } from "react-router"

import { DEFAULT_SAAF_DRAFT } from "@/components/submission/constants"
import { useOrgStore } from "@/stores/org-store"

export type SubmissionStartMode = "student" | "osaar"

interface SubmissionsStartState {
  mode: SubmissionStartMode
  eventName: string
  reserveFacilities: "yes" | "no" | ""
  organizationId: string
  organizationName: string
  overrideApproval: boolean
  bypassReason: string
  error: string | null
  guideOpen: boolean
}

interface SubmissionsStartActions {
  changeEventName: (value: string) => void
  changeReserveFacilities: (value: "yes" | "no" | "") => void
  changeOrganization: (id: string, name: string) => void
  changeOverrideApproval: (override: boolean) => void
  changeBypassReason: (reason: string) => void
  submit: (event: FormEvent) => void
  setGuideOpen: (open: boolean) => void
}

interface SubmissionsStartContextValue {
  state: SubmissionsStartState
  actions: SubmissionsStartActions
}

const SubmissionsStartContext =
  createContext<SubmissionsStartContextValue | null>(null)

export function useSubmissionsStart() {
  const value = use(SubmissionsStartContext)
  if (!value) {
    throw new Error(
      "useSubmissionsStart must be used within SubmissionsStartProvider"
    )
  }
  return value
}

export function SubmissionsStartProvider({
  children,
  mode = "student",
}: {
  children: ReactNode
  mode?: SubmissionStartMode
}) {
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const parentEventId = searchParams.get("parentEvent") || ""
  const parentSubmissionId = searchParams.get("parentSubmission") || ""
  const parentTitle = searchParams.get("title") || ""
  const savedName = useOrgStore((state) => state.eventName)
  const savedChoice = useOrgStore((state) => state.reserveFacilities)
  const savedOsaar = useOrgStore((state) => state.osaarSubmission)

  const [eventName, setEventName] = useState(parentTitle || savedName)
  const [reserveFacilities, setReserveFacilities] = useState<"yes" | "no" | "">(
    savedChoice ?? ""
  )
  const [organizationId, setOrganizationId] = useState(
    savedOsaar?.organizationId ?? ""
  )
  const [organizationName, setOrganizationName] = useState(
    savedOsaar?.organizationName ?? ""
  )
  const [overrideApproval, setOverrideApproval] = useState(
    savedOsaar?.overrideApproval ?? false
  )
  const [bypassReason, setBypassReason] = useState(
    savedOsaar?.bypassReason ?? ""
  )
  const [error, setError] = useState<string | null>(null)
  const [guideOpen, setGuideOpen] = useState(false)

  const value: SubmissionsStartContextValue = {
    state: {
      mode,
      eventName,
      reserveFacilities,
      organizationId,
      organizationName,
      overrideApproval,
      bypassReason,
      error,
      guideOpen,
    },
    actions: {
      changeEventName: (next) => {
        setEventName(next)
        setError(null)
      },
      changeReserveFacilities: (next) => {
        setReserveFacilities(next)
        setError(null)
      },
      changeOrganization: (id, name) => {
        setOrganizationId(id)
        setOrganizationName(name)
        setError(null)
      },
      changeOverrideApproval: (next) => {
        setOverrideApproval(next)
        setError(null)
      },
      changeBypassReason: (next) => {
        setBypassReason(next)
      },
      setGuideOpen,
      submit: (event) => {
        event.preventDefault()
        const name = eventName.trim()

        if (mode === "osaar" && !organizationId) {
          setError("Please select the organization for this activity.")
          return
        }
        if (name.length === 0) {
          setError("This field is required.")
          return
        }
        if (name.length < 8) {
          setError("Event name must be at least 8 characters.")
          return
        }
        if (name.length > 60) {
          setError("Event name cannot exceed 60 characters.")
          return
        }
        if (reserveFacilities !== "yes" && reserveFacilities !== "no") {
          setError("Choose whether you will reserve school facilities.")
          return
        }

        const existingDraft = useOrgStore.getState().saafDraft
        const wasEditing = Boolean(useOrgStore.getState().editingEventId)
        useOrgStore.getState().clearEditingSubmission()
        if (wasEditing || mode === "osaar") {
          if (wasEditing) {
            useOrgStore.getState().clearSaafDraft()
            useOrgStore.getState().clearReservationDraft()
          }
        }
        useOrgStore.getState().setSubmissionStart(name, reserveFacilities)

        if (mode === "osaar") {
          useOrgStore.getState().setOsaarSubmission({
            organizationId,
            organizationName,
            overrideApproval,
            bypassReason: bypassReason.trim(),
          })
        } else {
          useOrgStore.getState().clearOsaarSubmission()
        }

        const baseDraft = {
          ...DEFAULT_SAAF_DRAFT,
          ...(wasEditing ? {} : (existingDraft ?? {})),
          activityTitle: name,
          ...(parentEventId && parentSubmissionId
            ? {
                parentEventId,
                parentSubmissionId,
                dependentOrgs: [],
                waitForCollaboratorSignatories: true,
                requireSeparateProposal: false,
              }
            : {}),
        }

        useOrgStore.getState().setSaafDraft(
          mode === "osaar" && organizationName
            ? {
                ...baseDraft,
                proponents: baseDraft.proponents.map((proponent) => ({
                  ...proponent,
                  orgOrCourseSection: organizationName,
                })),
              }
            : baseDraft
        )

        navigate(
          mode === "osaar"
            ? "/osaar/submissions/saaf"
            : "/students/submissions/saaf"
        )
      },
    },
  }

  return (
    <SubmissionsStartContext value={value}>{children}</SubmissionsStartContext>
  )
}