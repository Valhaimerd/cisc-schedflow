# Priority class schedule intake contract

> **Deferred production reference.** The [assistant design](superpowers/specs/2026-11-28-class-scheduler-assistant-design.md) governs the active frontend prototype, which uses sample source evidence and simulated extraction.

This contract supports the [map-first class scheduler design](superpowers/specs/2026-11-28-class-scheduler-design.md). All adapter output goes through the same review and activation workflow. SchedFlow becomes the working timetable for CISC. Excel and PDFs are evidence of priority schedules issued by other departments.

## Intake paths

| Source | First supported workflow | Required evidence |
| --- | --- | --- |
| PDF of an official grid, including a scan | Attach the original privately. Open it beside the review form and enter or import transcribed rows. A reviewer checks the subject or busy block against the time and room, then confirms the affected scope. | Page number, location within the page if several grids share it, and issuer/release reference. |
| CSV or tabular Excel | Load the fixed row template below. Map resource codes through the directory. Return valid candidates and row-level problems in the review screen. | CSV record number or workbook sheet and row. |
| Painted Excel grid | Enable automatic staging for a named layout only after testing a representative redacted workbook. Select the sheet and room grid, validate explicit day and time headers, then stage labeled blocks for review. Use the manual path for ambiguous blocks or unsupported layouts. | Sheet and source cell or merged range. |
| Issuer confirmation without a file | Use authorized manual entry when the issuer has a verifiable reference such as a release notice. | Issuer, release reference, and reason for manual entry. |

Capture the term, issuing department, stable source stream, official release reference, source timezone, file fingerprint where applicable, reviewer, and review time. A stream represents one contributor's versioned release for a defined scope within a term. Two formats of the same release are evidence for one stream, even when the bytes differ. Record which file and location supplied each row.

### Tabular template v1

Use UTF-8 CSV with a header or text cells in the named Excel worksheet `Schedule`. The initial Excel adapter requires explicit text for dates and times. A later validated profile can accept numeric Excel date/time cells when the type and format establish their meaning. Treat formulas in scheduling fields as review errors. Accept only `.csv`, `.xlsx`, and `.pdf` through their respective paths.

| Field | Rule |
| --- | --- |
| `external_key` | Required stable row key unique within the submitted revision. Use this for version comparisons. Manual and painted-grid reviewers can keep an existing key or assign one when verifying a new meeting. |
| `kind` | `class` or `room_busy`. A busy block contributes room occupancy only. |
| `course_code`, `course_title` | Required for class rows. A room-only block uses the approved display label “Priority room occupancy.” |
| `room_code` | Required directory code. Resolve using the issuer's mapping or the canonical code. An unknown or ambiguous code needs an explicit choice. |
| `instructor_keys`, `section_codes` | Pipe-separated directory codes, each unique within its field. A class requires at least one instructor and one section. Leave both empty for a room-only block. |
| `weekday` | ISO weekday as an integer from 1 (Monday) to 7 (Sunday). |
| `start_local`, `end_local` | 24-hour time at minute precision, in `HH:mm` form. Require a positive same-day interval. Keep minutes as supplied. |
| `effective_from`, `effective_to` | Inclusive local dates in `YYYY-MM-DD` form within the selected term. A one-day meeting uses the same date in both fields and the matching weekday. |

The campus timezone and excluded teaching dates come from the verified term. The pilot accepts campus-local times. A source in another timezone requires a reviewed conversion to local dates and times before staging. Recurrence produces dated intervals only on the matching weekday and removes excluded teaching dates. When the source appears to prescribe a class on an excluded date, require the registrar to resolve the discrepancy with the issuer. Record the approved date exception before accepting that occurrence.

Synthetic example for a term containing November 24, 2026.

```csv
external_key,kind,course_code,course_title,room_code,instructor_keys,section_codes,weekday,start_local,end_local,effective_from,effective_to
math-210-lab-a,class,MATH 210,Applied Mathematics,SCI-204,FAC-SANTOS,BSIT-2A,2,10:00,11:00,2026-11-24,2026-11-24
```

Normalize to one candidate with resolved IDs, the local time bounds, recurrence dates, source row evidence, and reviewer edits. Generate dated meetings on the server. File adapters never write committed meetings. Validate an adapter against the same contract used by the manual form.

### Painted workbooks and PDFs

- A painted-grid profile records the worksheet, header coordinates, direction, room mapping, and supported block labels. Validate these against the file before scanning the bounded grid. Interpret a block using its explicit day/time axes and labeled extent. Two adjacent blocks can share a fill color. An unlabeled or ambiguously merged block stays unresolved until the reviewer verifies the source. Unknown layouts use the manual path.
- Preserve format masks and styles where the profile uses them. When PhpSpreadsheet loads only data, it discards format masks that can distinguish Excel dates and times from ordinary numbers. [PhpSpreadsheet reader documentation](https://phpspreadsheet.readthedocs.io/en/latest/topics/reading-files/#reading-only-data-from-a-spreadsheet-file)
- PDF extraction cannot be relied on to recover the visual grid from reading order alone. An image-only page requires a human or a separate OCR step. The first release keeps a private source preview or authorized download and a manual form. Future extraction must retain page provenance and stage results for review. [pypdf text extraction limitations](https://pypdf.readthedocs.io/en/stable/user/extract-text.html#why-text-extraction-is-hard)
- The proposed pilot caps an uploaded attachment at 10 MiB, tabular input at 5,000 rows, and a named grid at 25,000 inspected cells. Bound expanded archive sizes and parser work before loading a workbook. Use private storage, verify extension and actual file type, and keep raw filenames and contents out of logs and public URLs. Approve retention and parser limits against redacted school samples before production.

## Coverage and activation

1. Configure the term's required coverage windows for each affected room, instructor, and section. Attach each window to the source stream expected to cover it. Use an explicit exemption for a verified interval that depends on no priority source. An exemption cannot overlap a source requirement for the same resource. Coverage boundaries can divide a day into smaller windows.
2. The issuer or authorized reviewer declares the exact resources and intervals covered by a release. Verified room-only information establishes room occupancy and can certify room coverage. It leaves instructor and section coverage waiting when that data is required. A blank grid or a missing row cannot certify an interval without an explicit declaration.
3. Check every candidate for a known resource, valid term dates, a unique row key, valid hours, and conflicts inside the revision. Review a proposed replacement as added, moved, and removed meetings. Show CISC drafts and published commitments affected. Unresolved rows block activation of the relevant stream. A school can track independently released scopes as separate streams.
4. Activate a verified revision with its expected review and previous active revision. Replace the stream's entire active snapshot in one transaction and retain the old snapshot in history. An official removal must be visible in the review. Require the replacement to cover at least the previously verified scope. Route a reduced or withdrawn scope to reconciliation with the issuer. The review and activation state is separate from CISC publication.
5. Compare the candidate's normalized content and coverage against the current active snapshot. Equivalent content is a no-op. A repeated successful activation for the same revision returns that result. A stale base revision requires a new review. If a newly verified revision conflicts with a published CISC class or another active priority release, keep the previous active snapshot, record the conflict, and mark the affected coverage waiting until staff resolve it.

Commitment changes preserve a stable publication and source history. Exact retries cannot duplicate occupancy. Reviewing a file, attaching a corrected file, accepting an official source, and publishing a CISC class are separate actions in the audit log.

## Review fixtures

Use synthetic or redacted fixtures. Keep real faculty schedules, rosters, and original files outside Git.

- Reordered rows and matching content from CSV and Excel produce one effective set of meetings.
- Two same-colored blocks with distinct labels remain separate. An unlabeled painted block and a merged column crossing two weekdays require review.
- Friday 9:15 AM remains 9:15 AM. An ambiguous time or unmatched room requires review.
- A version covering only half a previously verified interval cannot silently release the other half.
- A room-only source makes Room 204 occupied while the relevant section remains unverified.
- An image-only PDF and a PDF containing a table produce source-linked manual rows. Opening them creates no committed occupancy.
- A correction that reaches a published CISC class opens a review conflict. After authorized withdrawal and source activation, the new priority meeting occupies the interval.
