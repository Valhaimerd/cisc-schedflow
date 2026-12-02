# Faculty workspace functional specification

**Status** Approved Stage 2 behavior. Development setup and rollout defaults are documented separately. [Local workspace](LOCAL-WORKSPACE.md)

## Workspace and schedule access

- Start from the guest map and its **Class Schedule**, **Reserved Schedule**, and **Weekly schedule** controls. Add **Faculty** beside **Section** for signed-in faculty. Default to **My schedule** when they first open the Faculty view for the session. Let them choose another faculty member with published entries in the selected term. Show the selected name and distinguish an empty assessment week from an unavailable term. Preserve the selection across schedule modes when it is still valid.
- Class Schedule shows the published recurring meetings taught by the selected person, including applicable labs and off-site venues. Reserved Schedule shows the published dated assessments in the chosen week where the selected person is the source instructor or assigned proctor. Label their role and show the meeting once when they serve in both roles. An assessment without an assigned proctor still appears for its instructor. Reuse the week arrows, date picker, and room and section views.
- Keep the timetable read-only in both modes. Faculty can select and inspect entries and use the map. Editor Mode, Schedule Builder, card editing, placement, schedule locks, Finalize, and Publish remain registrar actions. Faculty can use the read-only timetable on phones in both orientations. The submission panel should fit smaller screens and support keyboard and touch use. [Current viewer rules](../CLASS-SCHEDULE-VIEWING.md)

### Academic terms and publication

| Term | Guest | Signed-in faculty | Registrar |
| --- | --- | --- | --- |
| Current or retained past term | Published room and section schedules. Existing empty state if unreleased. | Same published views plus Faculty. Existing empty state if unreleased. | Working and published schedules within the existing horizon |
| Future term with an approved release | Hidden | Published room, section, and faculty schedules | Working and published schedules |
| Future term awaiting its first release | Hidden | Hidden from the timetable picker | Working schedule and publication status |

Future includes a later semester of the current academic year. Use the existing campus term calculation and two-step academic year and semester picker. List a future academic year for faculty only when at least one of its semesters is viewable. List only released semesters for that year. If a selected term becomes inaccessible after logout, expiry, or a role change, clear the faculty selection and fall back to a guest-visible term. The same policy applies to direct requests for terms, versions, weekly entries, and faculty options. [Term horizon](../../app/Scheduling/AcademicHorizon.php) · [Schedule reads](../../app/Http/Controllers/Scheduling/PublicScheduleController.php)

An approved release supplies the published rows in both modes. A draft correction becomes visible to faculty after the registrar publishes it. The current public snapshot omits instructor and proctor identities. Add a faculty-only projection tied to the approved release so the server can filter by a stable identity without exposing the editor draft or adding names to guest responses. For older releases, use verified release-time assignments where available. Keep the existing room and section views usable when those identities cannot be established. [Publication projection](../../app/Scheduling/PublishTerm.php)

## Faculty preferences and assessment requests

Place **Faculty Preferences** and **Assessment Request** next to each other in the top-right navigation. Both are available while viewing either timetable. Open one faculty panel at a time and return focus to its control when it closes. The footer term picker identifies the current timetable term, and Faculty Preferences shows a separate term selector when advance planning is available. Match the builder panels’ dimensions, surfaces, controls, and footer. Use the builder’s card and status styling for submitted requests. Keep actions reachable on narrow screens. The registrar closes **Faculty Requirements** with its navigation toggle or Escape. [Class builder panels](../../resources/js/explore/CardBuilderPanels.vue) · [Assessment builder panels](../../resources/js/explore/ExamPlannerPanels.vue) · [Shared builder styles](../../resources/css/card-builder.css)

Load the selected term’s faculty data before either panel opens. Blur and disable both navigation buttons during this first read. Both panels reuse the response per term within the signed-in session, including when returning from an advance-planning term. Refresh after a successful save, a detected new release, or a change to the term’s closed status. A failed read lets faculty open either panel and choose **Retry**. If a panel is already open when an uncached term loads, show its centered loading indicator. While saving preferences, blur the panel and show a spinner in its center and beside **Save preferences**. Assessment requests use the same card sweeps and action-button spinners as the registrar builders. Disable repeat actions during a save and preserve inputs on validation or network failure. Let faculty edit only their own submissions. The registrar reviews teaching preferences in **Faculty requirements** under Class Schedule and assessment requests in **Faculty requirements** under Reserved Schedule.

The registrar can highlight one requirements card per schedule while working in the builder. The highlight stays with that card through searches, filters, and load updates. Selecting another card moves the highlight. Changing terms clears the selection.

### Class Schedule — teaching preferences

| Control | Options and validation |
| --- | --- |
| Minimum and maximum subjects | Type whole numbers from **3 through 12** into the two fields under **Min-Max Subjects**. Start a new submission at **3–12**. |
| Minimum and maximum teaching units | Type whole numbers from **6 through 24** into the two fields under **Min-Max Teaching Units**. Start a new submission at **6–24**. |
| Preferred year levels | Optional multi-select of year levels available for the term’s eligible programs. |
| Preferred sections | Search and add up to **eight** active sections from the selected term. Show selected sections as removable chips. Checked years filter the picker. Unchecking a year removes its selected sections. With no checked years, the picker offers all eligible sections. |
| Preferred subjects | Search the term catalog by code or name and add removable chips. Include CISC-owned BSIT and service subjects by default where the term’s offering rules permit them. |

The section and subject menus float over the form. They open above the field when space below is limited, and opening them preserves the panel layout and scroll position.

Align the four numeric fields on one row when the panel has room and separate the two ranges with a divider. On blur or Enter, clamp typed values to the bounds and restore the previous value if the field is empty. If an edit crosses the other endpoint, bring the other endpoint to the edited value. Validate both ranges and the eight-section cap again on save. An assigned load outside the chosen range remains visible to the registrar as below or above target.

Use catalog IDs for the preference options. CISC ownership includes service subjects for other programs. Use the catalog’s ownership and eligibility rules independently of the program or venue. Offer a custom or external subject only when it is active in the selected term under Class Builder and the faculty member may teach it under the existing assignment rules. General-education catalog membership alone gives no eligibility. Revalidate selections on save. If a subject or section has been retired while the form was open, identify which saved preference needs updating and preserve the rest of the draft. [Term catalog](../../app/Scheduling/ClassCatalog.php) · [Assignment rules](../../app/Scheduling/DraftRules.php)

Save one preference submission per faculty member and term. The registrar sees preferred years as numbers, with the selected sections and subjects in the wider column. The narrower column shows current and target values for subjects and units with separate indicators for below, within, and above target. Show **No requirements submitted** for an eligible faculty member who has yet to save. The search can be combined with **Underloaded**, **Overloaded**, or **Loaded**. Overloaded takes precedence when one metric is above target and another is below. Loaded requires both metrics to be in range. After the initial load, refresh the calculated loads in place when the saved draft revision changes. Preferences guide assignment and placement, while the existing placement and release checks govern schedule validity. [Requirements panel](../../resources/js/explore/FacultyWorkspacePanel.vue)

### How lecture and lab assignments count

- Credit each lecture and each distinct lab group to the faculty member assigned to teach it. A faculty member who teaches a lab for another instructor’s lecture earns the lab load. The lecture instructor earns their own lecture load and any lab groups they teach.
- Calculate weekly teaching units from assigned duration at **1 unit per lecture hour** and **1 unit per 3 lab hours**. Sum distinct lab groups separately even when they share a subject and section. Splitting one assignment into several timetable blocks preserves its total units. Keep fractional teaching load in the comparison even though the target selectors use whole numbers.
- Count each distinct parent subject once per instructor for the subject target. A lab-only assignment counts toward that instructor’s subject total. Multiple groups, sections, or timetable blocks of the same subject still count as one subject for that instructor.

| Weekly assignment | Faculty teaching load |
| --- | --- |
| One 3-hour lecture | 3 units for its instructor |
| One 2-hour lecture and one 3-hour lab group with the same instructor | 3 units for that instructor |
| One 2-hour lecture and two separate 3-hour lab groups with the same instructor | 4 units for that instructor across one subject |
| One 2-hour lecture and one 3-hour lab with one instructor, second 3-hour lab with another | 3 units for the first instructor and 1 unit for the second |

A student in the 2-hour lecture and one 3-hour lab receives the course’s 3 credits in this example, including 1 lab credit. Teaching a second group adds 1 teaching unit for its instructor. Student credits stay tied to the curriculum. Use the existing load helper as the starting point. Its current comparison uses built class assignments, including unplaced cards. [Load calculation](../../resources/js/explore/faculty-load.ts)

### Reserved Schedule — assessment requests

1. Search class assignments in the selected term by subject name, code, or section. The source must have every part placed, an active instructor record, and an instructor identity linked to the signed-in faculty account. A section taught by another faculty member, an unplaced part, or a subject title match alone gives no eligibility. Use the faculty member’s published assignments and recheck their current eligibility on save.
2. Show the chosen section and subject or lab component. Use the base section for lab groups and retain the component’s identity. Offer **Exam**, **Practical**, **Quiz**, and **Removal exam** where eligible. A lab source qualifies for **Practical** under the current Reserved Schedule rule.
3. Choose **Laboratory room** or **Lecture room** and optionally select a **Specific day** or an inclusive **Date range** within the selected term. **Any date** leaves the date open. Both faculty and the registrar see the requested dates on the card. The registrar still chooses the specific venue, date, time, duration, and proctor when building and placing the assessment. A laboratory room choice alone gives no lab-source eligibility.
4. Submit and see **Requested**. In Reserved Schedule, the registrar can select **Build** to create and link an eligible assessment card in one save. The card starts unplaced with a one-hour duration and no proctor. Room type and date preferences remain visible on the request. **Built** is disabled when an assessment already exists for that section, subject or lab component, and type. An eligible existing card can still be linked. The registrar’s read-only checkbox checks once every part of the linked card is placed in the working schedule. The **Checked** and **Missing** filters can be combined with search. Faculty see **Requested** until the linked assessment appears in the approved release for the term, then see **Published**. Active requests appear only to their requester and authorized registrars. Withdrawing an unlinked request removes it from both lists and allows a replacement request.

Use the existing assessment eligibility checks for request submission, card linking, and placement. Recheck the source and linked assessment when the assignment is unplaced, reassigned, or its instructor leaves the roster. Flag requests that need review and retain their history. If an existing assessment loses its source, preserve its card and placement under the existing repair and release rules. Keep the last approved timetable readable until a new release succeeds. Use the existing uniqueness rule for an active assessment per term, section, subject or component, and type. A repeated submission or concurrent conversion must produce at most one request for the same requester and one active assessment for the same assessment key. Keep requests distinct from bookings so that a submission alone occupies no timetable slot. [Stage 1 assessment rules](../stage1/FUNCTIONAL-SPEC.md#reserved-schedule) · [Source validation](../../app/Scheduling/AssessmentCatalog.php) · [Existing request display](../../resources/js/explore/FacultyAssessmentRequests.vue)

## Data and authorization boundaries

- Link the verified sign-in account to an approved scheduler person and that person’s active term-roster entry for submissions. Use stable IDs to establish ownership and matching. Resolve ambiguous or unmapped names during roster provisioning. Keep registrar privileges separately verified. [Session controller](../../app/Http/Controllers/Scheduling/RegistrarSessionController.php) · [Faculty workspace migration](../../supabase/migrations/20261201100000_stage2_faculty_workspace.sql)
- Apply term visibility, submission windows, and ownership on the server. Keep preference records and requests private and separate from the published timetable. Invalidate role-specific term, option, and timetable data when the session changes. Key in-memory schedule snapshots by authorized audience, term, and release. Preserve private, no-store handling and keep faculty responses out of the service worker cache. [Existing version and cache behavior](../stage1/LOCAL-WORKSPACE.md)
- Track submitted and updated times, the actor, and request-to-card links. Detect stale writes and retain the draft so faculty can refresh and resolve a conflict. A term becoming finalized or closing should block new submissions under the proposed default. Existing submissions remain available to their owner and authorized registrars.

## Operating defaults

| Area | Development behavior |
| --- | --- |
| Account provisioning and eligible faculty | Provision verified accounts and link them to CISC roster identities. An active term membership authorizes submissions. |
| Preference window before publication | Current open terms accept teaching preferences. When advance planning is enabled for a future term, faculty with an active membership can select it in the panel and see eligible catalog choices. The registrar workspace has no advance-planning control. The timetable picker still requires publication. |
| Assessment request window | Require an open term and a published, fully placed teaching assignment. |
| Which loads to display | Compare targets with built assignments, including unplaced cards. |
| Room type and request review | Treat room type as a preference. The registrar chooses the room and duration. Faculty can edit or withdraw a pending, unlinked request. The registrar can link a matching saved assessment through the Reserved Schedule requirements panel. |

## Implementation sequence and acceptance scenarios

1. **Identity and release access.** Establish faculty sessions and roster binding before adding faculty timetable reads. Verify guests cannot discover or fetch a released future semester, even in the current academic year. Faculty can open that release and are denied an unreleased future term. Registrar access retains the draft and published versions. Verify scope again after logout, expiry, and campus term rollover.
2. **Weekly schedule.** Verify My schedule and another faculty member in both modes, including an off-site class, lab, dated assessment, and a week with no bookings. Verify a published assessment appears for its instructor and proctor and appears once when one person serves in both roles. A newer draft must never appear before publication. Verify keyboard, phone layouts, and unchanged guest room and section access.
3. **Teaching preferences and load.** Verify the inclusive **3–12 subject** and **6–24 unit** bounds, equal endpoints, and rejection of out-of-range, fractional target, and inverted values. Verify term catalog options, including a CISC service subject and an authorized external offering. Reject an inactive option and a write to another person’s record. Confirm the registrar sees the saved values. Verify the lecture and both labs total **4 units and one subject** for one instructor. Reassign one lab and verify the resulting **3-unit and 1-unit** loads. Verify a split timetable block preserves load and that fractional actual loads compare against the saved range without rounding.
4. **Assessment requests.** Verify a faculty member can submit from their own fully placed section and choose either allowed room type. Reject a partly placed class, another instructor’s class, an inactive roster record, a cross-term source, and an invalid lab assessment type. Verify stale and duplicate submissions, the registrar’s linked card and placement flow, and the published timetable update after approval.
5. **Panel layout and preferences.** Check the inline ranges, digit limits and clamping, searchable pickers, removable chips, and year-based section removal. Verify keyboard access, reachable actions, and loading, empty, and save-error states. Check panel, menu, and chip transitions with and without reduced motion.
