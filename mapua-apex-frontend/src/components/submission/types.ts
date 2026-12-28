export interface Proponent {
  id: string
  position: string
  firstName: string
  middleName: string
  lastName: string
  suffix: string
  studentNumber: string
  programAndYear: string
  dateOfSubmission: string
  department: string
  positionOfApplicant: string
  orgOrCourseSection: string
  contactNumber: string
  emailAddress: string
  facebookLink: string
}

export interface BudgetItem {
  id: string
  item: string
  unit: string
  quantity: string
  pricePerUnit: string
}

export interface SaafDraft {
  activityType: string
  totalOrgMembers: string
  expectedParticipants: string
  individualContribution: string
  proposedBudget: string
  dayOfEvent: string
  departmentValues: Record<string, string>
  activityTitle: string
  activityDescription: string
  activityObjectives: string
  activityVenue: string
  dateOfEvent: string
  endDateOfEvent?: string
  timeOfEvent: string
  timeOfEventStart?: string
  timeOfEventEnd?: string
  timeOfEventStartHour?: string
  timeOfEventStartMinute?: string
  timeOfEventStartPeriod?: string
  timeOfEventEndHour?: string
  timeOfEventEndMinute?: string
  timeOfEventEndPeriod?: string
  mission1: boolean
  mission2: boolean
  mission3: boolean
  coreValuesExplanation: string
  peoExplanation: string
  sdgExplanation: string
  proponents: Proponent[]
  budgetItems: BudgetItem[]
  /** Dependent organization ids chosen for collaboration (empty = none). */
  dependentOrgs: string[]
  /** Higher council option: wait for collaborating org signatories before advancing. */
  waitForCollaboratorSignatories?: boolean
  /** Higher council option: require each collaborating org to file a separate proposal and post-eval under the same event. */
  requireSeparateProposal?: boolean
  /** Set when submitting a collaborating org's linked proposal under a higher council event. */
  parentEventId?: string
  parentSubmissionId?: string
}

export type SubmissionActionData = {
  success?: boolean
  message?: string
  errors?: Record<string, string>
}
