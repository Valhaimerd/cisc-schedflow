# SchedFlow documentation

Start with the [system plan](PRODUCT.md) for the purpose, users, scheduling workflows, and proposed path from preview to production.

For ITSD 85, the [submission record](COURSE-SUBMISSION.md) links the technical manual, user manual, API contract, paper, defense materials and outstanding course requirements.

## Stage 1 production proposal

- [Stage 1 — Production scheduling](stage1/README.md) defines the proposed transition from the reviewed prototype to persistent class and assessment scheduling. It links the functional specification, data and release design, and implementation plan.

## Stage 2 faculty workspace proposal

- [Stage 2 — Faculty workspace](stage2/README.md) records faculty timetable access, teaching load preferences, assessment requests, and the decisions needed before implementation.

## Stage 3 import and export

- [Import / Export guide](stage3/README.md) covers the workspace panel, role permissions, seven editable datasets, file review and publication. The [verification record](stage3/VERIFICATION.md) distinguishes browser fixtures, a disposable database rehearsal and the official Development deployment.

## Stage 4 · Tuki

- [Tuki, the registrar’s scheduling assistant](stage4/README.md) covers local setup for registrar chat, reviewable schedule changes, document-assisted imports and timetable planning. The [chat UI and motion specification](stage4/CHAT-UI-AND-MOTION.md) details the launcher, composer, approval controls and talking gecko.
- [Stage 4 numbered tasks](stage4/Task.md) indexes the assignments. The [readiness report](stage4/RELEASE-VERIFICATION.md) records the completed local rehearsal, the performance limits and the outstanding Development checks.

## Active Class Schedule prototype

- [CISC scheduling coverage](CLASS-SCHEDULE-COVERAGE.md) defines which classes belong in the workspace and walks through BSIT 1A PE at the Tennis Yard.
- [Class Schedule viewing and access](CLASS-SCHEDULE-VIEWING.md) details the weekly overlay, guest room and section timetables, and personal faculty timetables.
- [External faculty loading plan](superpowers/plans/2026-11-28-external-faculty-loading.md) covers hybrid card creation and automatic External Schedule entries.
- [Class Schedule assistant design](superpowers/specs/2026-11-28-class-scheduler-assistant-design.md) records deferred PDF and Excel review, class card suggestions, and placement review.
- [Initial frontend plan](superpowers/plans/2026-11-28-class-scheduler-assistant-frontend.md) records the first coverage and viewing designs and the deferred assistant checkpoints.
- [Delivery tracker](TASKS.md) carries the active checkpoints across sessions.

## Current workspace

- [Architecture](ARCHITECTURE.md) covers routes, room data, and Supabase.
- [Workspace responsiveness plan](superpowers/plans/2026-11-30-workspace-responsiveness.md) proposes shared term loading, panel feedback and validation, and restrained motion.
- [Workspace UI notes](WORKSPACE-UI.md) records the map, schedule overlays, and editor preview decisions.
- [Floor plan references](../public/floor-plans/README.md) document both floors and room IDs.
- [Map-only cleanup plan](superpowers/plans/2026-11-27-map-only-workspace.md) records the earlier source and database cleanup.
- [Development status](DEVELOPMENT-STATUS.md) records the implementation and verification. [Decisions](DECISIONS.md) records the scope change and pending hosted work.
- [Project README](../README.md) covers Docker, local setup, and submission material.

## Reserved Schedule preview

- [Exam planner design](superpowers/specs/2026-11-28-reserved-exam-planner-design.md) describes the shared exam-card workflow and dated timetable views.
- [Exam planner implementation plan](superpowers/plans/2026-11-28-reserved-exam-planner.md) gives the implementation sequence and verification after the Class Schedule card work.

## Deferred production references

- The earlier [production design](superpowers/specs/2026-11-28-class-scheduler-design.md) and [implementation plan](superpowers/plans/2026-11-28-class-scheduler-implementation.md) provide background for persistent scheduling and planned intake. The Stage 1 proposal defines the current plan for review.
- [Production intake contract](CLASS-SCHEDULE-INTAKE.md) and [pilot decisions and evidence](CLASS-SCHEDULE-PILOT.md) record future file review and rollout requirements.

## Archive

- [Pre-map-baseline documentation](archive/pre-map-baseline/) contains the previous workspace guides, backlog, and verification record.
- [Earlier project records](archive/2026-11/) contain proposal, conversion, and design history.
