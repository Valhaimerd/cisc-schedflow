# Before implementing Stage 1

**Local migration baseline verified.** The repository chain passed on empty PostgreSQL, a synthetic upgrade, and the restored archive. The rebuilt Laravel image connected to PostgreSQL and completed a transaction. This document records the review before the term, public reader, and registrar work. [Verification evidence](CODE-AND-DATABASE-AUDIT.md#local-foundation-verification) · [Local workspace](LOCAL-WORKSPACE.md)

## What the code review found

| Current code | What to carry into implementation |
| --- | --- |
| `Explore.vue` sends in-memory `editorEntries` to the public timetable as well as the editor. The overlay also derives its pickers and dates from those rows. | Give Weekly Schedule a published read source of its own. Keep the existing controls and ensure drafts never enter its payload or pickers. [Explore](../../resources/js/pages/Explore.vue) · [Schedule overlays](../../resources/js/explore/ScheduleOverlays.vue) |
| `academic-terms.ts` calculates the horizon in the browser. `class-builder.ts` seeds some defaults only for the sample term, and its Class Schedule branch bypasses the term-offering rules. | Move the horizon to the server and start each term from approved subject and section defaults. Use one eligibility rule for class picker options and saves. Keep exceptions, cards, and bookings tied to their term. [Academic terms](../../resources/js/explore/academic-terms.ts) · [Class Builder rules](../../resources/js/explore/class-builder.ts) |
| The editors use synchronous saves and compare local booking objects. Assessment eligibility checks faculty names against a fixture. | Preserve the existing card and placement flows. Send operations with stable IDs and the expected revision. Validate faculty, eligibility, and conflicts on the server before updating the UI. [Explore](../../resources/js/pages/Explore.vue) · [Assessment catalog](../../resources/js/explore/assessment-catalog.ts) |
| The audited Docker runtime reported SQLite as its only PDO driver. | Verify that the Stage 1 image can connect to isolated PostgreSQL before testing any Laravel persistence. [Dockerfile](../../Dockerfile) · [Database configuration](../../config/database.php) |

## First work, in order

1. **Reconcile migration history locally.** Completed. The recovered CSV migration keeps its original version, the SMS migration handles the missing trigger, and the bridge closes the CSV importer before the shared function is removed. A separate migration retires the 17 legacy tables. [Cleanup sequence](CODE-AND-DATABASE-AUDIT.md#exact-cleanup-boundary)
2. **Verify the migration chain and application runtime.** Completed. The migrations passed on fresh and restored databases. The Laravel image now includes `pdo_pgsql`. [Task 1](IMPLEMENTATION-PLAN.md#task-1--term-calendar-and-persistence-foundation)
3. **Build the smallest working application slice.** Implement stable academic term IDs and the server-side planning horizon, then wire the existing guest Weekly Schedule to a published-only read. Use synthetic released data for this slice. Check that a registrar in AY 2026–2027 can select all three terms of AY 2027–2028, a guest sees an empty state for an unreleased term, and a guest response contains no draft data. [Public reader](IMPLEMENTATION-PLAN.md#task-2--public-weekly-schedule-reader)

## Decisions that gate later work

| Before this work | Confirm |
| --- | --- |
| Hosted table retirement | Confirm the supplied project’s environment and recheck the legacy data against the archive. The archive and isolated restore are already verified. |
| Seeding operational data | Approve campus dates, predefined subjects and sections, semester exceptions, active faculty, venues, and external commitments. |
| Releasing schedules | Confirm who authorizes publication, what triggers it, and which fields guests may see. **Finalize** keeps its existing term-closing behavior. |

Local migration reconciliation and the first read-only slice can proceed with isolated data while the hosted and school decisions are pending. The map, scheduling controls, and panel workflow are the interaction baseline. [Functional specification](FUNCTIONAL-SPEC.md)
