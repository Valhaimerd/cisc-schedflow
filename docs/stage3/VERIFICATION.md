# Stage 3 verification

Recorded 1 December 2026. The official Docker service uses the shared SchedFlow Supabase Development project. The write and publication rehearsal used a separate, disposable PostgreSQL database. This distinction matters when comparing the sample meeting times below.

## Official Development deployment

The official Compose service `cisc-schedflow-app-1` passed its health check on port 8080. It runs as `www-data` on PHP 8.4.25. The timetable update deployed image `9d8bcd6a71e0` with map asset `Explore-ij5o0W7A.js`. File-backed sessions and the application storage were verified during replacement. [Open the workspace](http://127.0.0.1:8080/explore)

A guest opened **Import / Export**, selected CISC Room 3 and printed the first-semester AY 2026–2027 timetable. The PDF contained **IT53 Fundamentals of Networking**, BSIT 2B, Wednesday 8:30–10:30 AM. The release ID returned by Laravel was `37f8a3f0-ab09-4ef8-ae63-8299d8e77759`. The faculty directory was empty for the guest. Direct requests for a draft, calendar file and second simultaneous venue each returned 403. Poppler confirmed a one-page, text-selectable landscape PDF. [Before](evidence/01-weekly-before.png) · [Deployed preview](evidence/official-guest-after.png) · [Printed timetable](evidence/official-guest-room3.pdf)

A read-only Development query found the same IT53 class in **draft revision 52**, Tuesday 9:30–11:30 AM. The registrar's screenshot and guest release represent two different saved times. After deployment, the guest weekly block and exported cell both began on Wednesday at 8:30 and occupied four half-hour slots. The release ID and database counts matched the previous check.

| Development database check | Before | After |
| --- | ---: | ---: |
| Academic terms | 9 | 9 |
| Sum of term draft revisions | 65 | 65 |
| Saved draft records | 4 | 4 |
| Published releases | 5 | 5 |
| Latest publication, UTC | 2026-11-30 23:11:11 | 2026-11-30 23:11:11 |
| Transfer review receipts / departmental sources | Tables absent | 0 / 0 |

The hosted migration versions were `20261201140049`, `20261201140052` and `20261201140143`. Both new tables have RLS enabled and deny direct browser-role access. The final migration indexes the source table's receipt reference following the database advisor review. The server uses its existing private scheduling connection. The shared environment received schema and application changes. All test imports and correction publications in the following rehearsal used fictional records.

## Database-to-browser rehearsal

Run from the repository root with Docker, npm dependencies and Playwright Chromium installed. The runner builds the application image and creates a dedicated PostgreSQL 17 database, a fixture identity service and the Laravel application. Only the fictional sign-in identities use a stand-in. Session cookies, CSRF, database transactions, release reads, byte streams, browser preview and print go through the application. The runner cleans up its own containers and network on success or failure. [Runner](../../tests/rehearsal/stage3.mjs) · [Workbook fixture helper](../../tests/rehearsal/workbook.php)

```powershell
node tests/rehearsal/stage3.mjs
```

To recapture the fictional PDF and screenshot, set `$env:SCHEDFLOW_REHEARSAL_EVIDENCE = 'docs/stage3/evidence'` before running. For a fast repeat against the already-built rehearsal image, add `--use-image`. Use the default command after changing application code.

| Exercise | Observed result |
| --- | --- |
| Download a blank workbook, fill all seven sheets and upload it | Review matched the program, section, subject, class, weekly placement, quiz and dated placement as one proposed change set. Reviewing left no persisted draft or subject rows. |
| Apply, retry, export the working workbook and reimport it | Two cards and two placements were saved. Retrying returned the first receipt. Reimport matched existing records and preserved revision 1. Conflicting selections and stale reviews returned 409. |
| Read before and after explicit publication | The guest saw zero draft meetings. Separate publication released one class and one quiz. The guest print redacted faculty identities. A signed-in faculty fixture could print a colleague's released schedule and was denied import access. |
| Download published Excel and calendar files | Both meetings were present. The weekly class retained its non-teaching-date exception. Reimporting the calendar matched the two meetings unchanged. |
| Receive a corrected departmental handoff | The first complete venue file established ownership. Omitting the class in its successor raised a blocker because the quiz depended on it. |
| Approve a move from 9 AM to 10 AM | The registrar's private draft changed. The guest continued to see 9 AM. After a separate publication, the guest saw 10 AM with the quiz intact. A download pinned to the previous release returned 409. |

The screenshot and PDF show the first release of the fictional QA 1A timetable. [PostgreSQL-backed preview](evidence/postgres-guest-preview.png) · [Rendered PDF](evidence/postgres-guest-timetable.pdf)

## Interface review

- Desktop checks exercised the center panel alongside the weekly overlay, inheritance of the selected section, opening and closing by keyboard, re-review after a stale draft, file downloads and explicit approval of a withdrawal. The guest could open the panel and print the section already on screen in two actions. [Weekly view](evidence/weekly-before.png) · [Print preview](evidence/guest-print-desktop.png)
- The phone review exposed cramped stacked controls and a duplicated native file input. The revised panel uses the available viewport and keeps the print action reachable. A narrow footer check caught an additional overlap at 320 px. Geometry and keyboard checks cover widths of 320, 390, 940, 1280 and 1440 px. Portrait and landscape viewing use the role's permitted output. [Guest portrait](evidence/guest-print-phone.png) · [Registrar landscape](evidence/registrar-phone-landscape.png)
- Registrar checks cover selected sheets and counts, explicit update consent, recovery after a 422 or stale revision, and repeating a corrected reference only for matching rows while retaining individually overridden cells. The review screenshots use fictional records. [Export controls](evidence/registrar-export-options.png) · [Import review](evidence/registrar-import-review.png)
- Print review used Chromium, `pdfinfo`, `pdftotext -layout` and rendered pages. A two-hour class met the following half-hour booking edge to edge. A quiz recorded for Tuesday, December 1 appeared under that date even when the stored weekday said Monday. The class and assessment printed on individual landscape pages. [Class and assessment example](evidence/class-and-assessment-grid.pdf)
- A fictional section timetable exercises six teaching days, long names, an evening class and two simultaneous Friday labs in different rooms. The labs have separate subcolumns and numbered details. The weekday columns to their right retain their positions. Poppler confirmed the complete section fits on one landscape A4 page. The official guest room PDF fits on one landscape US Letter page. [Busy section PDF](evidence/busy-section-grid.pdf)
- The PostgreSQL rehearsal exposed a guest-only rendering failure when an instructor field was omitted in a published meeting. A browser regression now uses the actual guest response shape. The guest rehearsal and the official Development print both passed after the correction.

## Automated checks

| Check | Result |
| --- | --- |
| `composer test` | 54 passed, 660 assertions. Includes date/weekday disagreement, dated assessments at the semester boundary, older room records, editable workbook and ICS round trips, review rollback and role checks. |
| `npm run lint`, `npm test`, `npm run build` | ESLint passed, the Node floor-geometry test passed and Vue type checking plus the Vite production build succeeded. |
| Composer dependencies | The five reported advisories were resolved by upgrading Symfony HTTP Kernel, HTTP Foundation, Mailer and Routing to 8.1.12. `composer validate --strict` and both the production and full lockfile audits passed on December 1, 2026. The disposable PHP 8.4.25 image contained all four patched packages and passed the transfer and publication rehearsal against PostgreSQL 17.12. |
| Transfer panel Playwright checks | 18 passed, 10 device-specific cases skipped. Coverage includes consecutive and simultaneous bookings, a dated assessment across a month boundary, guest redaction and returning from print to either editor with the card panels and navigation intact. The Docker rehearsal exercises real HTTP and PostgreSQL. |
| `npm run test:browser -- --workers=3 --reporter=line` | 175 passed, 109 skipped, zero failed. The 25 failures from the earlier baseline were resolved by updating fixture data and selectors, exercising the current placement/deletion rules, and restoring focus when an editor closes at phone width. |
| Database migrations | Applied to disposable PostgreSQL 17.12 before Development. The SQL checks passed for constraints, uniqueness, RLS and grants. [SQL checks](../../tests/stage3-database.sql) |

## Remaining acceptance work

1. Obtain one redacted copy of the department's actual color-filled timetable with its legend and the correction that followed it. The current readers support tables and calendar events. An arbitrary painted cell does not establish ownership, a faculty assignment or a free slot. [Departmental intake](../CLASS-SCHEDULE-INTAKE.md)
2. Print the [busy section example](evidence/busy-section-grid.pdf) on the registrar's normal printer. Confirm the school's preferred paper size, margins and legibility at actual size.
