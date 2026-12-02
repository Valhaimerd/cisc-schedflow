# Stage 3 file and scheduling contracts

## Choosing a file

| Job | Choose | What survives a round trip |
| --- | --- | --- |
| Update several related datasets | Editable Excel workbook | Named sheets, stable keys, term and template metadata, typed values, and sheet/row locations |
| Correct one dataset in a departmental handoff | UTF-8 CSV | One header row and one record per row. Select the dataset in the panel. Preserve IDs as text when opening the file in a spreadsheet editor. |
| Share a timetable for viewing or printing | Timetable Excel/CSV or print/PDF, subject to role | Human-readable schedule and version labels. Choose editable data for subsequent changes in SchedFlow. |
| Transfer calendar events | ICS | Times, event identity, location, class recurrence or assessment date. Assignments and academic catalog membership require a match in SchedFlow. |

An external subject can occupy an internal venue. For example, a BSIT section's GEC class can take place in CISC Room 1. A CISC service subject can take place off site. Keep subject ownership, program, faculty and room in separate fields throughout mapping.

## Editable schema v1

Treat the downloadable template as the authority for exact header spelling. The review summary identifies the target semester. Version and term metadata on a SchedFlow export allow the reader to catch a wrong-term file before a proposed edit reaches a card. For a third-party file without a term identifier, present the selected term in the review and validate every resolved reference in that term.

| Sheet | Row identity and useful columns | Dependency and validation |
| --- | --- | --- |
| `programs` | `code`, `name` | One partner program per code. Keep BSIT as the built-in program. A repeated code with different names needs resolution. |
| `sections` | `id`, `program_code`, `year`, `letter`, `students` | Program must exist in the reviewed state. Years 1–4, letter within the builder's supported range. A new partner year starts with A. Unknown headcount and zero are distinct. |
| `subjects` | `id`, `code`, `name`, `units`, `has_lab` | Resolve an existing stable definition before changing its code. New custom subjects are external. The optional custom laboratory requires exactly three units. An effective subject change can reach later terms. |
| `class_cards` | `id`, `subject_code`, `section`, `instructor`, `part_minutes`, `venue`, `lecture_id`, `group` | Resolve the offering in the section's program and year. Match seeded drafts before creating cards. Validate the entire lecture/lab package, including required parts and any attached assessments. |
| `class_placements` | `id`, `card_id`, `part`, `room_id`, `weekday`, `start_time` | References a saved or selected class card. Weekly recurring time. Blank card venue defaults to internal, while a placement requires an actual permitted room or venue. |
| `assessment_cards` | `id`, `source_card_id`, `subject_code`, `section`, `instructor`, `assessment_type`, `title`, `part_minutes`, `proctor`, `venue` | Source must supply this pairing with active faculty and all required source parts placed. Preserve the editor's uniqueness rule for the same type, section and subject/component. |
| `assessment_placements` | Placement columns plus `date` | Actual date in a confirmed semester, day matching the date, eligible source, valid resource and complete conflict checks. |

Use ISO weekdays 1 (Monday) through 7 (Sunday), local 24-hour `HH:mm`, and dates as `YYYY-MM-DD`. Parts are zero-based. Split-card minutes are pipe separated. On update a blank optional cell keeps the saved value. Use the supported explicit clear marker `[clear]` only on nullable fields. On creation use the builder's defaults for optional data. A row containing a formula in a scheduling field requires a plain value.

### Worked example

The registrar exports BSIT 3C class placements and changes the room on one row. The placement ID, card ID and part stay in the file. Review should show the previous and new room, original row number, and the affected day/time. A missing row for BSIT 3A has no effect. A room conflict blocks that move and identifies the conflicting resource. If both rows can be applied independently, the registrar may exclude the blocked row. Reimporting the successful change should produce an unchanged match. Excel row order and display names are unsuitable as identity.

## Review, replacement and retries

1. **Stage.** Bind the review to the authenticated registrar, session, file fingerprint, term and working revision. Store only what the server needs for the review. A staged workbook cannot grant its own authorizations or schedule locks.
2. **Match.** Match stable keys first. Resolve identifiers and aliases in the owning term. A unique subject title alone does not establish a section, a class placement or an assessment type. Surface conflicting rows sharing a key and annotate the affected source coordinates.
3. **Select.** Show add, unchanged, differing match and blocked outcomes. Begin with existing records preserved. Select specific updates and show their old/new values. When a parent is excluded, reassess its children against the remaining saved and selected records.
4. **Revalidate.** Recheck identity, term, revision, selection and lock state on the server. Run the same program, subject, lab, eligibility and placement checks as the interactive editor. Generated spreadsheet reports, blank painted cells and omitted rows cannot authorize a deletion.
5. **Apply and acknowledge.** Save the selected changes and the receipt in one database transaction. An identical retry of a committed selection returns its saved outcome. A different selection using the same committed review is a conflict. A failed write leaves the private draft and published release as they were.

Departmental replacement has a stronger prerequisite than an ordinary update. Establish a stable issuer, source stream, covered resources, previous revision and stable source-row IDs. Compare the two revisions and show each proposed withdrawal, including impact on linked assessments. If ownership or coverage is unknown, offer additive review and retain prior occupancy. The [priority intake contract](../CLASS-SCHEDULE-INTAKE.md) governs the evidence required to implement a named handoff.

## Calendar and printed boundaries

Use Asia/Manila when interpreting campus times. The term bounds apply to each meeting, including a week straddling two months. A weekly class has a bounded recurrence. A reserved assessment has a date. A calendar event's UID stays stable when its time changes. Grouping by faculty, room or section is a view of that one placement. Include the event once when multiple selected groups contain it. Unplaced cards have no calendar event.

The interactive grid remains the registrar's authority on expressible schedules. An importer must surface an unsupported recurrence, a missing venue, or an unmapped event rather than guessing a meeting. A third-party cancellation requires the same review and dependency checks as a removal. [iCalendar](https://www.rfc-editor.org/rfc/rfc5545.html) · [Scheduling rules](../stage1/FUNCTIONAL-SPEC.md#conflict-and-publication-rules)

New publications freeze semester boundaries and recorded non-teaching dates with the release. Historical releases created before Stage 3 have no calendar snapshot. For those releases, a calendar export uses the stored meetings and the term calendar currently available in SchedFlow. The export cannot reconstruct a holiday list that was never recorded.

## HTTP contract

Each route is under `/schedules/terms/{term}/transfer`. The term is its database UUID. Session cookies identify the actor. Mutations use Laravel's normal CSRF protection. Data-bearing responses use private, no-store caching. [Routes](../../routes/web.php) · [Timetable controller](../../app/Http/Controllers/Scheduling/TransferTimetableController.php) · [Editable data controller](../../app/Http/Controllers/Scheduling/TransferDataController.php)

| Request | Parameters and behavior |
| --- | --- |
| `GET timetable` | Select `source=published\|draft`, `mode=schedule\|exam\|all`, `scope=venue\|section\|faculty\|all` and resource IDs in `keys[]`. Optional `week` is the Monday of an assessment week intersecting the semester. Use `format=options` for the directory and `preview` for the printable groups. A registrar can request `xlsx`, `csv` or `ics` with the preview's `version`. For a release this is a release ID. For a draft it is the term revision. |
| `GET data` | Registrar selects `datasets[]`. Request `format=summary` for counts and the revision, then use that revision in `version` for a download. `format=xlsx` supports one or more datasets. `format=csv` takes one dataset. Add `template=1` for headers and, in Excel, a separate instructions sheet. |
| `POST review` | Multipart field `file` is required. Specify `dataset` for CSV. Excel sheet names identify datasets. Optional `datasets[]` narrows the sheets. `mapping` maps original headers to fields per dataset. `edits` contains corrections keyed by review row. `selected` re-evaluates an ordinary subset. Each structured option can be supplied as JSON in the multipart form. The response includes `reviewId`, `expiresAt`, `expectedRevision`, sheet counts, row decisions, warnings and available columns. |
| `POST apply` | JSON body contains `reviewId`, `selected` (review row keys) and `updates` (explicitly approved differing matches or withdrawals). Success returns `applied`, `unchanged`, `skipped` and the resulting `revision`. Retain this exact selection when retrying after a lost response. |

For a complete departmental placement file, send the optional `source` object with `issuer`, exact `venue` ID, placement `dataset`, new `version`, `previousVersion` and `complete=true`. The first release has an empty previous version. Subsequent releases must match the last accepted version for that scope. The review includes missing previously owned placements as explicit withdrawals. An existing assessment dependency can block a withdrawal. A scope change requires a separate review. [Scope comparison and receipts](../../app/Scheduling/TransferDataSource.php)

Within an owned pending Tuki proposal, send `proposal` as `{ id, version }` in manual review and apply requests. Apply uses the version the registrar actually reviewed. The response returns the new proposal version. Source ownership and receipts become canonical with proposal approval. For a chat file, send `intake` as `{ chatId, jobId, attachmentId }` in place of `file`. The job must be owned, ready and current. The desk can correct and select partial rows using the same fields and update consent. Applying changed rows stages a new Tuki proposal and returns `staged: true` and its `proposal` token. Rows that already match return `staged: false`. An existing proposal must be decided before staging new chat findings. [Stage 4 intake](../stage4/AI-AND-EVIDENCE.md#from-pdf-or-incomplete-csv-to-actual-cards)

### Recovery at the panel

| Response | What the registrar does |
| --- | --- |
| 403 | Return to a permitted role, schedule version or output format. |
| 404 | Reopen a visible term. A review also belongs to the login session that staged it. |
| 409 | Refresh the selection or review against the new draft or departmental version. For a committed review, repeat only its original selection. |
| 410 | Stage the file again. Pending reviews expire after 30 minutes. A later review also removes expired pending receipts, so an already-pruned review can return 404. |
| 422 | Read the specific issue, correct a field or select an independent subset and request a fresh review. A closed term requires another editable target. |

The raw upload is temporary. On successful Apply the database discards the staged input and retains the acknowledged outcome and change record. Expired pending content is pruned when the next review runs. A private working draft and its accepted release can have different schedules for the same section. Only the existing Publish operation creates a new guest or faculty release. [Receipt schema](../../supabase/migrations/20261201140049_stage3_transfer_batches.sql) · [Publication](../../app/Scheduling/PublishTerm.php)
