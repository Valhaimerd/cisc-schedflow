# Stage 1 — Production scheduling

**Status** The database-backed workspace is available behind a local feature flag. It includes the term horizon, public release reader, registrar sign-in, and both working schedules. Production data, the publication workflow, and the hosted cutover are pending. [Local workspace](LOCAL-WORKSPACE.md)

## Proposal

Stage 1 completes the scheduling features CISC has already reviewed in the prototype. The registrar works from the same map, cards, and timetable editors. Saved work survives reloads and is available to authorized registrars. Everyone can browse published schedules by room, venue, or section. Predefined subjects and sections are available across semesters. Each term owns its working cards, bookings, and settings. The registrar can plan through the next academic year. For AY 2026–2027, that means First semester, Second semester, and Midyear of AY 2027–2028 are already selectable.

The Class Schedule workflow begins with approved CISC subjects, service subjects, external subjects, programs, and the selected term’s actual sections. **Faculty Loading Cards** creates the class assignment. **Loaded Faculty Cards** shows the saved assignment and its placement status. **Class Builder** handles occasional subject and section adjustments. **Schedule Builder** places the cards on the recurring weekly timetable.

The Reserved Schedule workflow uses class assignments that have been built, fully placed in the selected term, and assigned to an active instructor. **Assessment Card Builder** lists each eligible subject once and filters sections and subjects by their actual pairings. **Built Assessment Card** shows the saved cards. **Schedule Builder** places those assessments on specific dates.

Both **Faculty requirements** panels remain clearly labeled demonstrations until the faculty workspace exists. The account work in this stage is limited to access for named registrars through the existing **Log in** control. Faculty accounts and submissions, account management, file intake automation, and the Schedule assistant belong to later stages.

## Delivery order

| Step | Result |
| --- | --- |
| 1. Database baseline and terms | Reconcile the hosted migration ledger, rehearse retirement of the deprecated tables, and provision the rolling term horizon. |
| 2. Public Weekly schedule | The first public deliverable. Guests can select a term and browse its published data. An empty term has an honest empty state. |
| 3. Registrar access and Class Builder data | Server-verified access, predefined subjects and sections across semesters, and term-specific overrides for actual offerings, headcounts, and active faculty. |
| 4. Class Schedule | Build, list, and place class cards through the existing editor. Release the reviewed weekly timetable. |
| 5. Reserved Schedule | Build and place eligible assessments, then release their dated timetable through the same publication path. |

## Documents

- [Before implementing Stage 1](BEFORE-IMPLEMENTATION.md) gives the code findings, first local tasks, and decisions that gate later work.
- [Local workspace](LOCAL-WORKSPACE.md) explains the current implementation, local setup, and remaining rollout work.
- [Functional specification](FUNCTIONAL-SPEC.md) describes the behavior of the existing controls, eligibility, conflict handling, and the acceptance scenarios.
- [Data and release design](DATA-AND-RELEASE.md) defines records, authority, migration, and how the first term goes live.
- [Implementation plan](IMPLEMENTATION-PLAN.md) orders the code changes and names the owning files, contracts, and tests.
- [Code and database audit](CODE-AND-DATABASE-AUDIT.md) records the prototype gaps, hosted inventory, and exact scope of the legacy cleanup.

## Decisions to confirm

| Decision | Proposed Stage 1 treatment |
| --- | --- |
| Who releases a schedule | Confirm the school’s approved trigger and authorized actor. **Finalize** keeps its existing term-closing behavior. Stage 1 assumes the existing screens and adds no publication control or operator workflow by default. |
| What the public sees | Subject or event title, section or group, venue, and time. Confirm any additional fields such as instructor names before exposing them. |
| Which data goes live | Confirm the campus calendar, the predefined curriculum and section defaults, any semester exceptions, the named faculty and proctors, venue aliases, and the source and coverage of external commitments. |
| How legacy data is retired | All 33 legacy bookings are archived and the restore and cleanup rehearsal passed. Confirm the target environment before clearing the deprecated tables. Start Stage 1 with a clean schedule, as agreed. [Archive and rehearsal evidence](CODE-AND-DATABASE-AUDIT.md#tools-and-evidence) |

Stage 1 is ready when a registrar can save a class, place it, reload, build and place a valid assessment from that class, and complete a reviewed release that a guest can open on a phone. Exercise both CISC and off-site venues, a rejected conflict, a second term, and a correction after publication. [Acceptance scenarios](FUNCTIONAL-SPEC.md#acceptance-scenarios)

The [workspace UI notes](../WORKSPACE-UI.md) document the prototype. The earlier [production design](../superpowers/specs/2026-11-28-class-scheduler-design.md) and [pilot record](../CLASS-SCHEDULE-PILOT.md) supply background and evidence for future work. Use the scope and sequence in this folder for Stage 1.
