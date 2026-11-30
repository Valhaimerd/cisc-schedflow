# Map-first class scheduler design

> **Deferred production reference.** The [Class Schedule assistant design](2026-11-28-class-scheduler-assistant-design.md) is also deferred. Backend, provider, Supabase, and publication work remain future scope.

Reconcile future planning with the [CISC coverage rule](../../CLASS-SCHEDULE-COVERAGE.md) before implementation, including classes that meet at off-map venues.

Use the [viewing and access design](../../CLASS-SCHEDULE-VIEWING.md) when revising publication and identity rules. Public approved class schedules can be browsed by room or section. Faculty personal schedules use the signed-in instructor's identity.

**Scope record:** The school schedules service subjects such as Mathematics, Philosophy, and History first. CISC schedules its classes after it receives those timetables and sees which rooms, faculty, and sections are occupied. The school currently exchanges timetable grids as Excel workbooks and PDFs. This design covers class scheduling. Reserved Schedule remains future work.

**Delivery status:** Proposed implementation. The current editor is a prototype with fictional meetings and in-memory drafts. The five cross-department examples in the [workspace notes](../../WORKSPACE-UI.md#cross-department-samples) provide starting acceptance cases. The [implementation plan](../plans/2026-11-28-class-scheduler-implementation.md) defines delivery and verification.

## Registrar workflow

1. Open the CISC map, select the academic term and week, and open **Priority schedules**. See which issuing departments have supplied an official timetable, which files are under review, and which rooms or groups are still waiting for coverage.
2. Register a source with its issuing department, term, scope, and effective dates. Attach an Excel or PDF copy. Review staged rows or transcribe from the source, resolve unknown labels to directory records, and check the room, faculty, and section timetables before accepting the release. The accepted meetings become priority occupancy for CISC planning.
3. Open a room or pick an unplaced CISC class card. Keep **Room**, **Faculty**, and **Section** views over the map. The placement check explains a collision with the recorded subject, room, and time when the viewer can see those fields. Searchable rooms in other buildings work with directory records and can acquire a floor-plan link later.
4. Place CISC classes around accepted priority occupancy. A clear slot under verified coverage is eligible. A slot with missing or disputed coverage can be drafted provisionally. A confirmed overlap blocks the placement. Only an authorized publisher can make a CISC draft official after the final coverage and conflict checks.
5. Review a later priority release using an added, moved, and removed comparison. See affected CISC drafts and published classes before activating the revision. The public schedule reads the approved fields of the published timetable. The map remains the primary place to find a room.

```mermaid
flowchart LR
  A["Official Excel or PDF"] --> B["Review rows, mappings, and coverage"]
  B --> C["Activate priority timetable"]
  C --> D["Place CISC classes on the map"]
  D --> E["Check coverage and conflicts again"]
  E --> F["Publish approved class timetable"]
```

## What the map shows

Use the existing map and floating navigation as the foundation. **Priority schedules** belongs in the editor, with an intake view for the source and staged rows, and a return to the selected room, floor, and week. The room picker groups rooms by building. The grid keeps its class cards and its drag-and-drop and keyboard placement paths. Priority blocks use a text label and a distinct treatment. Selecting such a block opens its source and version in Card details for authorized staff. An approved block can occupy a room, instructor, or section even when it is outside the selected floor or filtered out.

Use these availability states consistently on the map and in placement feedback.

| State | Meaning and action |
| --- | --- |
| **Occupied** | An active priority or published class conflicts with the proposed time, or a confirmed source reports room-only occupancy. Explain which resource is occupied. |
| **Waiting for priority timetable** | A required source is missing, incomplete for this interval, under revision for this interval, or depends on a room or group that still needs mapping. Permit a tentative CISC draft when there is no confirmed conflict. Block publication for the affected placement. |
| **Available** | Every applicable priority source covers the interval or the registrar has recorded that no priority source is required for that resource and interval. The slot also clears the placement rules. |

A room grid can be visually empty while coverage is waiting. Choose availability from the recorded coverage and shared meetings. Room access follows the approved directory and sharing windows. Display filters never change which resources or dated occurrences the requested placement checks.

## Shared scheduling model

| Record | Responsibility |
| --- | --- |
| Term and teaching dates | Store the school's local timezone, inclusive start and end dates, and excluded teaching dates. Confirm the calendar before using a weekly source. |
| Departments, buildings, rooms, faculty, sections, course offerings | Give each managed record a stable ID and a display label. Track the offering's managing department, the instructor's department, the section's home department, and the room's controlling department independently. A room has an optional link to existing map geometry. |
| Teaching assignments and class meetings | An offering can have several instructors and participating sections. A teaching assignment carries load once under the school's workload rules. A meeting is a dated occurrence with a start, an end, and a room. A split card represents several meetings of the same assignment. Preserve total assigned minutes when splitting. |
| Priority source stream and revision | An issuing department can submit a sequence of versions of an official schedule for a term and known scope. A stream has one active revision at a time. Record provenance and which scope each version covers. Keep reviewed revisions so staff can explain a later change. |
| Coverage requirements | Specify which source streams must cover a room, faculty member, or section over a date range. A registrar records explicit exemptions such as a CISC-only time window. Absence of a coverage record leaves availability unverified. |
| Committed resource claims | Record the time occupied by each active priority or published CISC occurrence for its room, instructors, and sections. A verified room-only block creates a room claim. Drafts and unaccepted file rows are outside committed occupancy. |

Use the same dated meetings to generate the room, faculty, and section schedules. The pilot uses faculty and section IDs for conflict detection and does not require individual student records. The school can add individual enrollment later for students whose schedules differ from their sections.

## Priority intake and revisions

The [intake contract](../../CLASS-SCHEDULE-INTAKE.md) defines input formats, row evidence, review, coverage, and replacement rules. Manual review is a first-class intake method. Support a fixed tabular CSV and Excel template before automating a painted grid. Support a PDF as a private reference with verified manual entry in the first pilot. Add extraction only for layouts whose output can be verified against representative files.

When a new source revision overlaps a CISC draft, activate the verified priority revision and show the draft conflict. If the revision overlaps an already published class or another active priority source, show the conflicting commitment and keep the previous revision active. Flag the affected coverage while the revision is awaiting resolution. An authorized publisher can withdraw an affected CISC commitment, then the reviewer can activate the priority revision and the scheduler can move and republish the CISC class. History records the withdrawal and replacement. Consult the issuer when two priority releases disagree.

## Publication and access

- Class drafts are editable until publication. Publishing or withdrawing a class changes the committed claims and public read model in the same database transaction. Later changes to an official class go through an explicit replacement or withdrawal with history.
- The registrar can place one dated class or repeat it weekly within a reviewed date range. Show the full set of dates and any excluded days before publishing. An official edit in the pilot replaces a specific occurrence. A new weekly draft publishes every validated occurrence together.
- Evaluate the current coverage rules and overlapping claims during placement and again on publish. Serialize term-scoped commitment writers in PostgreSQL, and enforce non-overlap of committed room, faculty, and section claims using timestamp ranges. Use half-open intervals so a class ending at 11:00 AM can be followed by one starting at 11:00 AM.
- Keep the map and approved published class fields public. Place real drafts, source review, and publishing behind verified staff access and department or registrar permissions. The current demo is isolated from official data. Keep private attachments and source details outside public endpoints and service worker caches. Obtain explicit institutional approval before enabling production writes.
- Keep the existing Laravel 13, Vue 3, Inertia 3, TypeScript, and Supabase/PostgreSQL stack. Store academic time in the configured campus timezone and persist dated intervals as `timestamptz`. Pilot default is the existing `Asia/Manila` configuration. Validate the source timezone explicitly. Display times in 12-hour format and preserve the actual minute through imports and UI placement.

## Scope and decisions to confirm

The first pilot is **one term, CISC, and one priority-schedule issuer**. It handles class planning with room, faculty, and section occupancy. Confirm the official issuing file or contact, calendar and excluded dates, resource mappings and sharing windows, who approves source revisions, who can publish or withdraw CISC classes, what timetable fields are public, and how long to retain raw files. If a coverage decision is unknown, keep the affected interval waiting. The approved sample files determine which painted grids get a parser.

Reserved Schedule, exam workflows, individual student accounts and rosters, automatic schedule optimization, arbitrary PDF extraction, and campus-wide self-service submission are follow-on work. The data model and room directory can expand as departments join. Mixed-department assignments already fit the normal class workflow.

## Pilot acceptance

- A CISC scheduler can leave Excel for room placement, weekly edits, and publication after reviewing a priority release in SchedFlow.
- BSIT 2A's off-site Applied Mathematics class blocks the Tuesday 10:00 AM CISC Data Structures placement. Tuesday 11:00 AM is eligible when its required coverage is verified. The other four cross-department examples appear correctly in their room, faculty, and section views.
- The same week shows a known busy slot, a waiting slot, and a confirmed available slot. A later official source flags overlapping drafts and identifies any official class that needs withdrawal before the new release can activate.
- Retrying a source activation or publication does not duplicate meetings. Simultaneous publishers attempting to use the same resource and time produce a single winning claim.
- Public viewers see the published room timetable without draft, roster, or raw-source fields. Staff can explain every priority block using its reviewed source evidence.

## References

- [Current routes, map, and retained Supabase data](../../ARCHITECTURE.md)
- [Source intake contract and parser references](../../CLASS-SCHEDULE-INTAKE.md)
- [PostgreSQL 17 range constraints](https://www.postgresql.org/docs/17/rangetypes.html#RANGETYPES-CONSTRAINT)
- [Laravel 13 database transactions](https://laravel.com/docs/13.x/database#database-transactions)
