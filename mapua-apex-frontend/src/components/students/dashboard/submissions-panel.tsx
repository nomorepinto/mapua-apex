import { Link } from "react-router"

import { useStudentDashboard } from "@/components/students/dashboard/student-dashboard-context"
import { SubmissionsFilterHeader } from "@/components/students/dashboard/submissions-filter-header"
import { SubmissionsSortHeader } from "@/components/students/dashboard/submissions-sort-header"
import { CollabBadge } from "@/components/students/dashboard/collab-badge"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"
import { Input } from "@/components/ui/input"
import { formatDocumentId, type DashboardSubmissionRow } from "@/lib/dynamodb-adapters"
import { layout } from "@/config"
import { cn } from "@/lib/utils"

function statusTextColor(status: string) {
  switch (status.toLowerCase()) {
    case "approved":
    case "completed":
      return "text-[#10B981] bg-emerald-50"
    case "under review":
      return "text-[#3B82F6] bg-blue-50"
    case "submitted":
    case "pending":
      return "text-[#F59E0B] bg-amber-50"
    case "denied":
    case "rejected":
      return "text-[#D9291C] bg-red-50"
    case "returned":
      return "text-[#F59E0B] bg-amber-50"
    case "cancelled":
      return "text-[#64748B] bg-neutral-100"
    default:
      return "text-[#64748B] bg-neutral-100"
  }
}

function natureBadgeClass(nature: string | undefined, status: string) {
  if (nature === "major") {
    return "bg-emerald-100 text-[#065F46] ring-1 ring-emerald-400"
  }
  if (nature === "minor") {
    return "text-[#10B981] bg-emerald-50"
  }
  if (nature === "unclassified") {
    return "text-neutral-700 bg-neutral-100"
  }
  return statusTextColor(status)
}

/** Pill combining the submission status with its major/minor nature. */
function StatusBadge({ sub }: { sub: DashboardSubmissionRow }) {
  return (
    <span
      className={`rounded-md px-2.5 py-1 text-xs font-bold ${natureBadgeClass(sub.nature, sub.status)}`}
    >
      {sub.nature
        ? `${sub.status} (${sub.nature.charAt(0).toUpperCase() + sub.nature.slice(1)})`
        : sub.status}
    </span>
  )
}

export function SubmissionsPanel() {
  const { state, actions } = useStudentDashboard()

  return (
    <div className={cn(layout.section, "overflow-hidden")}>
      <div className="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <h2 className="text-lg font-bold text-[#1E293B] sm:text-xl">
            Project Status & Submissions
          </h2>
          <p className="text-xs text-neutral-600">
            Track current signatory routing and approval statuses
          </p>
        </div>
        <Input
          aria-label="Search submissions"
          className="w-full min-w-0 sm:w-64"
          onChange={(event) => actions.setSearch(event.currentTarget.value)}
          placeholder="Search all columns"
          type="search"
          value={state.search}
        />
      </div>

      <div>
        <Table
          className={cn(layout.table, "min-w-0 sm:min-w-[36rem] text-left")}
          containerClassName="max-h-[36rem] overflow-auto rounded-xl border border-neutral-200/80 shadow-2xs"
        >
          <TableHeader className="sticky top-0 z-10 bg-white shadow-xs [&_th]:bg-white">
            <TableRow className="border-b border-neutral-200 text-xs font-bold tracking-wider text-neutral-600 uppercase">
              <TableHead className="pr-4 pb-3 font-bold">DOCUMENT ID</TableHead>
              <SubmissionsFilterHeader
                label="Event Title"
                column="collab"
                className="pr-6"
                options={state.filterOptions.collab}
                selected={state.columnFilters.collab}
                onToggle={actions.toggleColumnFilter}
                onClear={actions.clearColumnFilter}
              />
              <SubmissionsFilterHeader
                label="Venue"
                column="venue"
                options={state.filterOptions.venue}
                selected={state.columnFilters.venue}
                onToggle={actions.toggleColumnFilter}
                onClear={actions.clearColumnFilter}
                className="hidden pr-4 sm:table-cell"
              />
              <SubmissionsFilterHeader
                label="Classification"
                column="classification"
                options={state.filterOptions.classification}
                selected={state.columnFilters.classification}
                onToggle={actions.toggleColumnFilter}
                onClear={actions.clearColumnFilter}
                capitalize
                className="hidden pr-4 sm:table-cell"
              />
              <SubmissionsSortHeader
                label="Date Applied"
                direction={state.dateSortDirection}
                onSort={actions.toggleDateSort}
                className="hidden pr-4 sm:table-cell"
              />
              <SubmissionsFilterHeader
                label="Current Signatory"
                column="signatory"
                options={state.filterOptions.signatory}
                selected={state.columnFilters.signatory}
                onToggle={actions.toggleColumnFilter}
                onClear={actions.clearColumnFilter}
                className="hidden pr-4 sm:table-cell"
              />
              <SubmissionsFilterHeader
                label="Status"
                column="status"
                options={state.filterOptions.status}
                selected={state.columnFilters.status}
                onToggle={actions.toggleColumnFilter}
                onClear={actions.clearColumnFilter}
                align="right"
                className="hidden pl-2 text-right sm:table-cell"
              />
            </TableRow>
          </TableHeader>
          <TableBody className="divide-y divide-neutral-50">
            {state.submissionsLoading ? (
              <TableRow>
                <TableCell
                  colSpan={7}
                  className="py-12 text-center text-sm font-semibold text-neutral-600"
                >
                  Loading submissions…
                </TableCell>
              </TableRow>
            ) : state.submissionsError ? (
              <TableRow>
                <TableCell
                  colSpan={7}
                  className="py-12 text-center text-sm font-semibold text-rose-600"
                >
                  Could not load submissions.
                </TableCell>
              </TableRow>
            ) : state.submissions.length === 0 ? (
              <TableRow>
                <TableCell colSpan={7} className="py-12 text-center">
                  <div className="flex flex-col items-center justify-center gap-2">
                    <p className="text-sm font-bold text-[#1E293B]">
                      No submissions yet
                    </p>
                    <p className="mb-2 text-xs text-neutral-600">
                      Create your first activity proposal to start tracking
                      approvals.
                    </p>
                    <Link
                      to="/students/submissions"
                      className="inline-flex items-center gap-1.5 rounded-xl bg-[#8B0000] px-4 py-2 text-xs font-bold text-white shadow-xs transition-all hover:bg-[#6B0000]"
                    >
                      <span>+ Create Project / Event</span>
                    </Link>
                  </div>
                </TableCell>
              </TableRow>
            ) : state.filteredSubmissions.length === 0 ? (
              <TableRow>
                <TableCell
                  colSpan={7}
                  className="py-12 text-center text-sm font-semibold text-neutral-600"
                >
                  {state.search.trim()
                    ? `No submissions match “${state.search.trim()}”.`
                    : "No submissions match the selected column filters."}
                </TableCell>
              </TableRow>
            ) : (
              state.filteredSubmissions.map((sub) => (
                <TableRow
                  key={`${sub.event_id}:${sub.submission_id}`}
                  className="group cursor-pointer transition-colors hover:bg-neutral-50/80"
                  role="button"
                  tabIndex={0}
                  onClick={() =>
                    actions.openTracker(sub.event_id, sub.submission_id)
                  }
                  onKeyDown={(event) => {
                    if (event.key === "Enter" || event.key === " ") {
                      event.preventDefault()
                      actions.openTracker(sub.event_id, sub.submission_id)
                    }
                  }}
                >
                  <TableCell
                    className="py-3.5 pr-4 font-mono text-xs font-bold whitespace-nowrap text-[#1E293B] group-hover:text-[#D9291C]"
                    title={sub.submission_id}
                  >
                    {formatDocumentId(sub.submission_id)}
                  </TableCell>
                  <TableCell className="py-3.5 pr-6 text-xs font-semibold break-words text-[#1E293B]">
                    {sub.activity_details.title}
                    {sub.is_collaboration ? (
                      <CollabBadge role={sub.role ?? "proponent"} />
                    ) : null}
                    {sub.is_separate_collab_proposal ? (
                      <span className="ml-2 inline-flex items-center rounded-md border border-blue-200 bg-blue-50 px-1.5 py-0.5 text-[10px] font-bold text-blue-700 align-middle">
                        Linked Collab
                      </span>
                    ) : null}
                    {sub.role === "dependent" && sub.allows_separate_proposal ? (
                      <span className="ml-2 inline-flex items-center rounded-md border border-amber-200 bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-800 align-middle">
                        Proposal required
                      </span>
                    ) : null}
                    {/* Mobile: the STATUS column is hidden, so the badge rides
                        under the title instead of forcing a horizontal scroll. */}
                    <span className="mt-1 block w-fit sm:hidden">
                      <StatusBadge sub={sub} />
                    </span>
                  </TableCell>
                  <TableCell className="hidden py-3.5 pr-4 text-xs text-[#64748B] sm:table-cell">
                    {sub.activity_details.venue || "—"}
                  </TableCell>
                  <TableCell className="hidden py-3.5 pr-4 text-xs text-[#64748B] capitalize sm:table-cell">
                    {sub.activity_classification}
                  </TableCell>
                  <TableCell className="hidden py-3.5 pr-4 text-xs whitespace-nowrap text-[#64748B] sm:table-cell">
                    {sub.submitted_date}
                  </TableCell>
                  <TableCell className="hidden py-3.5 pr-4 text-xs font-medium text-[#475569] sm:table-cell">
                    {sub.current_signatory}
                  </TableCell>
                  <TableCell className="hidden py-3.5 text-right whitespace-nowrap sm:table-cell">
                    <StatusBadge sub={sub} />
                  </TableCell>
                </TableRow>
              ))
            )}
          </TableBody>
        </Table>
      </div>
    </div>
  )
}
