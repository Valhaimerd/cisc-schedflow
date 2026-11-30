# Project decisions

- **Class Schedule first.** Keep the map as the workspace and validate Class Schedule with a frontend prototype. Reserved Schedule, exams, and individual student records remain deferred. [Product scope](PRODUCT.md)
- **CISC coverage.** Include classes connected through a CISC section, instructor, controlled venue, or managing department. Track coverage separately from who prepares or confirms the meeting. [Coverage rules and PE walkthrough](CLASS-SCHEDULE-COVERAGE.md)
- **Class timetable access.** Guests and students browse room, venue, and section timetables. Signed-in faculty also get a personal timetable. Prototype these audience states with prepared fixtures. [Viewing and access design](CLASS-SCHEDULE-VIEWING.md)
- **Schedule assistant design (deferred).** Keep the workflow for priority timetable review, class card suggestions, and placement review in the design documentation. [Assistant design](superpowers/specs/2026-11-28-class-scheduler-assistant-design.md)
- **Production work deferred.** Live uploads, AI providers, backend changes, and Supabase integration can follow the validated frontend workflow. [Production implementation plan](superpowers/plans/2026-11-28-class-scheduler-implementation.md)
- **Public map foundation.** The current workspace consists of the two-floor canvas, clickable rooms, and map controls. The app uses checked-in geometry and floor-plan images. [Baseline plan](superpowers/plans/2026-11-27-map-only-workspace.md)
- **Welcome and map routes.** The welcome page is at `/` and the building map is at `/explore`. [Architecture](ARCHITECTURE.md)
- **Hosted Supabase cleanup.** Reassess the map-baseline cleanup against the revived scheduling scope. Confirm the target, affected records and access policies, and a recoverable backup before applying a reviewed migration. [Cleanup plan](superpowers/plans/2026-11-27-map-only-workspace.md#4-clean-up-the-retired-supabase-setup)

See the [previous decision log](archive/pre-map-baseline/DECISIONS.md) for earlier project decisions.
