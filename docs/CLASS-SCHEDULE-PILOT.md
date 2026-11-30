# Class scheduler pilot record

> **Deferred production record.** The [delivery tracker](TASKS.md) tracks current frontend work. This record is for the later pilot with official data.

Use this record to carry decisions and verification between sessions. The [design](superpowers/specs/2026-11-28-class-scheduler-design.md) defines the product behavior. The [implementation plan](superpowers/plans/2026-11-28-class-scheduler-implementation.md) defines the checkpoints. Record only redacted metadata and links to approved private storage for school files.

## Confirmed workflow

- Other departments release service-subject schedules first, including Mathematics, Philosophy, and History. CISC waits for those classes and room occupations before filling the remaining timetable.
- PDFs and painted Excel grids are current timetable handoffs. CISC needs a working editor that can ingest and verify those inputs, then manage class placement and changes on the map.
- Class Schedule is the implementation scope. Reserved Schedule is deferred.

## Repository evidence

| Evidence | Planning implication |
| --- | --- |
| [Public routes](../routes/web.php) and [ExploreController](../app/Http/Controllers/ExploreController.php) | The current app serves a public explorer. Its sample Editor mode is separate from future verified staff access. |
| [Preview meetings](../resources/js/explore/preview-schedule.ts) and [workspace notes](WORKSPACE-UI.md#cross-department-samples) | The five fictional cases are available for acceptance fixtures. They do not establish school calendar, capacity, ownership, or coverage policy. |
| [Campus timezone configuration](../config/app.php) and [local database configuration](../supabase/config.toml) | The app defaults to Asia/Manila and the local Supabase setup specifies PostgreSQL 17. Confirm the school timezone and actual target database before rollout. |
| [Map-baseline migration](../supabase/migrations/20261127092000_retire_scheduling_for_map_baseline.sql) and [SQL checks](../tests/map-baseline-database.sql) | Retired grants and preserved historical data need an isolated upgrade review. The hosted migration state remains to be verified on the authorized target. |
| School source files | The repository scan for workbook and PDF files returned no matches. Adapter layouts remain provisional until representative redacted samples are reviewed. |

## School decisions for the pilot

| Decision | Evidence to record | Proposed starting point |
| --- | --- | --- |
| Pilot term and source issuer | Term start and end, timezone, closed dates, primary issuing department, and named contact | One term, CISC, and one issuer |
| Official release and correction policy | Name of the approved source, how a revision is identified, and who can verify a late change | Treat verified room, faculty, and section claims as priority inputs. Resolve overlaps with already published classes explicitly. |
| Coverage | Rooms, instructors, and sections covered by each source and any standing CISC-only time windows | Treat missing coverage as waiting. Review the effect of accepted empty intervals with the issuer. |
| Room and directory mapping | Approved room codes, floor-plan links, capacities if used, and aliases for courses, instructors, and groups | Keep the CISC SVG room IDs and add other buildings through directory entries. |
| Staff permissions and public fields | Who can review, configure coverage, edit, publish, withdraw, and see each view | Start with verified staff roles and approved guest room timetable fields. |
| Source retention and limits | Approved file retention, storage owner, designated private repository, actual file sizes, and unambiguous input limits | Retain review provenance separately from raw attachments and test the parser against approved limits. |

## Source sample inventory

Record the issuer, source timezone, term, release version, date boundaries, room labels, and a de-identified description for each sample. Use these rows to determine parser coverage.

| Requested sample | Layout details to capture | Status |
| --- | --- | --- |
| Tabular Excel or CSV | Sheet, column names, time cell types, row identifiers, known aliases | Awaiting school example |
| Painted Excel grid | Sheet and room headers, weekday/time axes, merge patterns, legends, and neighboring same-fill blocks | Awaiting school example |
| Timetable PDF | Page layout, text or scan, grid heading, issuer designation, and how revisions are communicated | Awaiting school example |

## Evidence for release

When a checkpoint is completed, record its date, commit or diff, environment, commands, actual results, and open findings. Keep prototype browser results distinct from the new production flow.

| Check | Evidence required |
| --- | --- |
| Priority release | Accepted source trace, known occupancy, unverified interval, and explicit confirmed coverage |
| Cross-department assignments | Each of the five cases visible in the correct Room, Faculty, and Section views |
| Late correction | Archived previous source, identified impacted meeting, authorized resolution, and audited replacement |
| Concurrent publication | One winning publication, declined competing claim, and safe retry on isolated PostgreSQL |
| Privacy and access | Anonymous viewer, scoped staff, unrelated staff, and attachment access checks |
| Registrar rehearsal | One weekly CISC schedule drafted and published from the map after priority intake |

**Current status** Planning documents prepared. Official sources, the institutional decisions above, real-data verification, and deployment evidence remain to be collected.
