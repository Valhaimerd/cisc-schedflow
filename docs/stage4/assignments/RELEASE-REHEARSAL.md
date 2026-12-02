# Release rehearsal and evidence assignments

Parent [milestone 006](../Task.md#task-006). Read the [shared execution rules](../Task.md#shared-execution-rules) and the references below for the selected assignment. Each proof describes expected behavior for future implementation.

[Performance scorecard](../BUILD-REQUIREMENTS-AND-PERFORMANCE.md#performance-scorecard) · [Delivery record](../DELIVERY-RECORD.md) · [Repository verification](../../../AGENTS.md#verification) · [Milestone acceptance cases](../ACCEPTANCE-CASES.md#task-006)

## Assignment 130

**Database, recovery and release isolation**

**Requires** [120 · Publication review and export versions](CARDS-AND-BUILDERS.md#assignment-120), [126 · Review and stage chat imports](FILE-INTAKE.md#assignment-126), [129 · Choose a plan and reconcile Review counts](TIMETABLE-PLANNING.md#assignment-129). **Case coverage** 006-A, 006-B.

- [ ] Rehearse the integrated feature on disposable fresh and Stage 3 upgrade PostgreSQL in local/Docker environments. Exercise disabled and enabled flows, restart with a pending candidate and compare privacy grants, caches, canonical draft and release. Run applicable repository release checks.
- [ ] Record exact checkout and databases, commands and results. With guest/faculty views open, exercise stage, adjust, approve, decline and an isolated test publication. Verify only the explicit publication changes public data. Record recovery after interrupted decision.

## Assignment 131

**Registrar usability and workload rehearsal**

**Requires** [126 · Review and stage chat imports](FILE-INTAKE.md#assignment-126), [129 · Choose a plan and reconcile Review counts](TIMETABLE-PLANNING.md#assignment-129), [120 · Publication review and export versions](CARDS-AND-BUILDERS.md#assignment-120). **Case coverage** 006-C, 001-C.

- [ ] Exercise the entire UI on supported desktop/tablet and viewing-only phones, including keyboard, themes, motion and error recovery. Compare a manual and assisted task on the same fixture. Run foreground reads and saves alongside a semester job in the intended local container shape.
- [ ] Capture representative screenshots and record action counts, avoidable waits, elapsed time, workload size, latency sample size and memory with the feature off/on. Record actual gaps by viewport and retry the specific journey after any in-scope fix.

## Assignment 132

**Evaluate language and tool accuracy**

**Requires** [126 · Review and stage chat imports](FILE-INTAKE.md#assignment-126), [129 · Choose a plan and reconcile Review counts](TIMETABLE-PLANNING.md#assignment-129). **Case coverage** 006-D, 007-A, 007-B, 007-C, 007-D.

- [ ] Run held-out fictional conversations and file layouts, including fixtures derived from registrar corrections. Compare results across English, Filipino and Taglish, card-order variants, timeouts and repeated runs. Separate fake-provider determinism from an approved fictional hosted-provider trial.
- [ ] Record model/fixture version, exact outcomes per attempt, wrong/blocked changes, clarification cost, missing rows, citations, tokens and latency. Mark any unrun provider trial explicitly. Treat wrong-target scheduling writes as a failed result for the affected operation.

## Assignment 133

**Development rehearsal and readiness report**

**Requires** [130 · Database, recovery and release isolation](#assignment-130), [131 · Registrar usability and workload rehearsal](#assignment-131), [132 · Evaluate language and tool accuracy](#assignment-132). **Case coverage** 006-A, 006-B, 006-C, 006-D.

- [ ] Consolidate the verified local evidence and residual limits by capability. For an authorized Supabase Development rollout, rehearse one fictional term under a registrar session. Use the existing Publish workflow only when publication in that environment is also authorized.
- [ ] Record environment, revision, starting release, stage/adjust/decline/approve outcomes and guest/faculty visibility. If hosted access or publication is pending, deliver the local readiness report and identify exactly which hosted evidence is outstanding.
