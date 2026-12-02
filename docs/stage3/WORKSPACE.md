# Import / Export in the map workspace

This document records the approved workflows for Class Schedule and Reserved Schedule. The [verification record](VERIFICATION.md) identifies the shipped behavior, the real database rehearsal and the items that still need a departmental example.

## The center panel

Open **Import / Export** with the square up-and-down arrows button in the bottom navigation, beside **Class Builder** when that control is present. Its panel shares the center slot, width (about one third of a desktop workspace), and height of **Faculty requirements**. Opening either uses that slot and preserves the side panels and map selection. On phones, the viewing panel uses the available width. Registrar imports use the existing supported editing viewports. [Workspace layout](../WORKSPACE-UI.md)

Pin **Import | Export** at the top for registrars on editing viewports. Open **Export** on first use so the visible timetable is one action away from print. Guests and faculty open directly to Export with only their printing controls. Keep the navigation entry available in both schedule modes. Show academic year, semester, and schedule mode once beneath the header.

The panel rises from the footer on open and returns toward it on close. Import slides in from the left and Export from the right. File review, applying, and export downloads show progress beside the active action. With reduced motion enabled, the panel and tabs switch immediately and progress indicators stay still.

| Part of panel | Import | Export |
| --- | --- | --- |
| First row | Drop a file or **Choose file**. Place **Download template** alongside the picker. | Start with the open timetable, e.g. **Section · BSIT 3C**. Offer a searchable picker to change it. |
| Scrollable body | Select sheets or datasets. After reading the file, collapse the picker to its filename and show changes with issues first. Expand a row for source, proposed change, and resolution. | Show scope and format together, followed by a timetable or data preview. Show week, version, and layout options only when they affect the output. |
| Pinned footer | Show the selected change count and one action, **Review changes** then **Apply to draft**. | Show the scope and one action labeled for the result, such as **Print timetable** or **Download Excel**. |

For example, a registrar reviewing a workbook could see this in the center column. The counts, room change, and row number are illustrative.

```text
[ Import ]     Export
2026–2027 · First semester · Class Schedule

class-updates.xlsx                         Change file
Class placements                            12 rows ▾

7 ready · 4 unchanged · 1 blocked
[ Issues only ]                              All rows

Row 8 · BSIT 3C · Room conflict
CISC Room 1 already has a Monday class at 10 AM.
[ Choose another room ]                     [ Skip row ]

8 selected · 1 blocked                 [ Apply to draft ]
```

In this example **Apply to draft** is disabled until the registrar fixes or skips row 8. Skipping it enables the seven independent changes. Expand the selected row inline to compare existing and proposed values. Let the registrar download a list of issues with the original row numbers when several corrections belong in the source spreadsheet.

Use the existing pickers, focus styling, and panel loading state. Every drag action has a click, touch, and keyboard equivalent. Keep the selected file and resolved rows while switching tabs within the same term. Bind each review to its term and private session. If the term changes, identify the original term and require a fresh review before applying elsewhere. Return focus to the footer toggle on close. [W3C guidance on dragging](https://www.w3.org/WAI/WCAG22/Understanding/dragging-movements.html)

## Who can produce which output

| Role | Export scope | Source and formats | Import |
| --- | --- | --- | --- |
| Guest | One room or off-site venue, or one specific section | Published timetable for a guest-visible term. Print, including the browser’s Save as PDF option. | Unavailable |
| Signed-in faculty | Guest scopes plus their own or another faculty member’s timetable. Default the faculty picker to **My schedule**. | Published timetable for a faculty-visible term. Same print options. | Unavailable |
| Registrar | Individual room, venue, section, faculty member, selected set, or full term. Can also choose programs, sections, subjects, cards, and placements as datasets. | **Published** or **Current edits** for timetables. Print/PDF, Excel, CSV, and ICS where applicable. Editable catalogs, unplaced cards, and templates come from the working data. | Preview and apply permitted changes to an editable term |

Enforce role, term visibility, dataset, scope, version, and format on the server for previews and downloads as well as for writes. Use the guest release fields for guest printouts. Faculty exports use the released instructor/proctor identities. A person who both teaches and proctors an assessment sees one entry. A release awaiting approval stays private. If a term has no release, say **No published timetable yet**. A released but empty selection can print a labeled empty grid. [Schedule reads](../../app/Http/Controllers/Scheduling/PublicScheduleController.php) · [Faculty access and term visibility](../stage2/FUNCTIONAL-SPEC.md#academic-terms-and-publication)

## Export and print

- **Timetable.** Inherit Class or Reserved Schedule, the selected resource, and the displayed assessment week. With no selected resource, prompt guests and faculty to choose one. Registrar can also choose the complete schedule. Offer **Class and Reserved** to the registrar for a term report. Keep recurring classes and dated assessments in distinct printable sections or workbook sheets.
- **Print/PDF.** Default to a landscape weekly grid. Show the term, resource name, week or recurrence, and publication date or working revision on the preview and output. Mark **Current edits** visibly as **Draft** on every page. Keep long subjects and multi-hour blocks legible, repeat headings across pages, and give each selected resource its own labeled page where possible. Exclude map controls. A guest viewing BSIT 3C should reach print by opening the panel and choosing **Print timetable**.
- **Excel and CSV.** A registrar can export a readable timetable for the same scope, or choose **Editable data** to select datasets. Excel can carry multiple sheets, while CSV carries one selected table. Include stable record and relationship keys in editable exports so a corrected row can match its original. In timetable output include placements only. In editable exports make unplaced cards available and identify their status. Show how many records will be included.
- **Templates.** Make **Blank template** an export choice and reuse it from the Import tab. Offer selected sheets in one workbook or a single CSV. Include required columns, examples clearly isolated from importable rows, a template version, and the expected term/date conventions. Published reports and print layouts serve a different purpose from editable round-trip files. If a published release lacks historical catalog fields, offer the timetable formats that release can actually supply.
- **Calendar.** ICS carries scheduled events. For recurring classes bound the events to the semester and respect recorded non-teaching dates. For assessments use actual dates. Preserve stable event UIDs across time or room corrections and interpret times in the campus timezone, Asia/Manila. A downloaded calendar is a snapshot. [iCalendar specification](https://www.rfc-editor.org/rfc/rfc5545.html)

Generate the preview and file for the same release or saved working revision. Default registrar View Mode to **Published** and Editor Mode to **Current edits**, with the source visible before download. If a builder has outstanding local changes, direct the registrar to close it and finish its normal save before exporting that draft.

## Import review and replacement

1. **Choose what to read.** Accept a tabular workbook, a single-table CSV, or calendar events from ICS. List recognized sheets with row counts and checkboxes. Offer column mapping when headings differ. Flag unknown sheets so the registrar can skip them. A calendar event needs a resolvable class or assessment card before it can become a placement. Start support for painted departmental grids with a reviewed, anonymized example. An empty painted cell leaves availability unknown. [Existing intake contract](../CLASS-SCHEDULE-INTAKE.md) · [Pilot source inventory](../CLASS-SCHEDULE-PILOT.md#source-sample-inventory)
2. **Resolve dependencies in order.** Programs and sections, custom subjects, class cards and required lab parts, class placements, eligible assessment cards, then dated assessment placements. A selected row can use an existing record or another selected row. If a required parent was unchecked, identify it and let the registrar include it or skip the dependent rows. Apply this to the proposed end state so a workbook can build and place a class, then use it for an assessment in one review.
3. **Compare with saved data.** Start with **Add missing**. Skip exact matches, including an existing standard class card. For differing matches, offer **Keep existing** or **Update matched fields**, showing old and new values. Use stable IDs or verified source keys, scoped to the term and record type. For third-party files propose unique catalog matches. Let the registrar resolve ambiguous names once for matching rows. A repeated course title across sections is insufficient to identify a card or placement.
4. **Make omissions safe.** A missing row has no effect on existing records. On updates a blank cell preserves the saved value. To clear an optional value, require an explicit clear choice and show its effect. On new records a blank headcount means unknown and zero means zero. For a corrected departmental release, offer scoped replacement only when issuer, previous revision, and exact coverage are known. List every removal and affected dependency before selection. A filtered export must be safe to re-import.
5. **Apply the reviewed selection once.** Group rows as **Ready**, **Unchanged**, **Needs review**, or **Blocked**. Each problem shows sheet and row (or event UID), the field, the reason, and the next action. Allow independent valid rows to proceed when the registrar explicitly excludes unresolved rows and their dependents. Recheck the selected batch on the server against its expected revision, including any affected catalog revisions. Commit the reviewed batch atomically. A stale revision, failed write, or retry must preserve the review and produce at most one successful application. Show applied, skipped, and unchanged counts. Only the existing **Publish** flow updates the published timetable.

### Decisions the reviewer needs to see

| Example | Review outcome |
| --- | --- |
| A workbook contains the existing IT 95 card for BSIT 3A with a new room. | Match the card and placement separately. Preview the room change and any conflict. Retain the source identity used by its assessment. |
| A department omits BSIT 3C from a corrected file. | Preserve its data in a normal import. In a verified scoped replacement, identify any proposed removal and block an operation that would orphan a linked assessment or delete a placed class. |
| A new partner section has no headcount and its offered subject is externally taught. | Accept unknown enrollment. For a new card, a blank venue defaults to Internal. Subject ownership and room location are separate fields. |
| A registrar imports a new custom subject definition. | Use Class Builder rules, including external ownership for a new typed subject and exactly three units for its optional lab. Identify the effective semester and any later terms affected before applying. Section counts and bookings are term-specific. |
| A class draft has no assigned faculty, or an assessment names an invalid section/subject pair. | Allow an eligible unassigned standard class draft. An assessment requires the actual same-term class pairing, placed with active faculty. A missing source blocks that assessment. |
| An exam date falls outside the confirmed semester, a room overlaps, or a target is locked. | Identify the date, conflicting resource and time, or relevant lock. Apply the same rules as the interactive builders for dates, groups, rooms, people, required labs, linked assessments, and finalized terms. |

Use the scheduling rules already exercised by the editor for every write. During review, retain the source coordinates and expected revision. Record who applied the batch, its scope, outcomes, and resulting revision. Validate the file type and size before parsing, bound workbook expansion and recurring events, and treat imported text as data when writing Excel or CSV. Follow the existing intake limits pending a representative school file. [Stage 1 functional rules](../stage1/FUNCTIONAL-SPEC.md) · [Editor writes](../../app/Http/Controllers/Scheduling/EditorScheduleController.php)

## Delivery and acceptance

1. **Start with printing the current timetable.** Compare BSIT 3C, CISC Room 1, an off-site venue, and a faculty member’s reserved week with the visible schedule. Verify role restrictions by direct request, keyboard access, phone layout, and a PDF with long names. Verify a private correction changes only the registrar’s draft output until publication.
2. **Prove one editable round trip.** Export a registrar workbook, change a placement, preview the exact difference, and apply it. Reimport the same workbook and expect zero changes. Check templates, selected sheets, a missing headcount, a repeated title, a duplicate key with conflicting values, a concurrent edit, and a linked assessment. A rejected batch must leave the saved draft intact.
3. **Add departmental and calendar intake.** Use a de-identified handoff to test replacement coverage and ambiguous aliases. For ICS, test a recurring class, a corrected occurrence, and a dated assessment. Surface unsupported recurrence or unresolved identity for review. Confirm the school’s actual paper size and preferred timetable layout with one printed example before refining batch PDF output.
