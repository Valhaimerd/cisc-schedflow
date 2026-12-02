# Section and semester planning assignments

Parent [milestone 005](../Task.md#task-005). Read the [shared execution rules](../Task.md#shared-execution-rules) and the references below for the selected assignment. Each proof describes expected behavior for future implementation.

[Placement approach](../AI-AND-EVIDENCE.md#suggesting-placements-at-section-and-semester-scale) · [Semester review](../REGISTRAR-WORKFLOW.md#what-a-semester-review-should-say) · [Performance scorecard](../BUILD-REQUIREMENTS-AND-PERFORMANCE.md#performance-scorecard) · [Milestone acceptance cases](../ACCEPTANCE-CASES.md#task-005)

## Assignment 127

**Feasible options for one section**

**Requires** [110 · Simulate a single placement or move](REVERSIBLE-PLACEMENT.md#assignment-110), [115 · Class cards and lecture/lab groups](CARDS-AND-BUILDERS.md#assignment-115), [117 · Reserved placements, unplacing and swaps](CARDS-AND-BUILDERS.md#assignment-117). **Case coverage** 005-A, 005-B.

- [ ] Generate and rank validated options for the selected section’s outstanding card parts against the full timetable. Preserve fixed blocks, package requirements, external commitments and unknown coverage. Return versioned options with reasons for each outstanding part.
- [ ] Compare with a known feasible small fixture and a constrained lab fixture. Include BSIT 1A at the Tennis Yard and an external subject in a CISC room. Account for every part and verify generating options changes no draft or candidate.

## Assignment 128

**Bounded semester search**

**Requires** [122 · Recoverable background jobs in Docker](FILE-INTAKE.md#assignment-122), [127 · Feasible options for one section](#assignment-127). **Case coverage** 005-A, 005-B, 006-C.

- [ ] Run semester search through the job path using actual loaded cards. Honor resource limits and fixed commitments, retain partial results with reasons, and reject late results against the captured context. Compare coverage and time against section-by-section planning on the same dataset.
- [ ] Measure worker runtime, memory, outstanding parts and foreground map responsiveness for a representative fixture. Stop a timed run and change term/version mid-run. No stale result can stage, even after another proposal closes.

## Assignment 129

**Choose a plan and reconcile Review counts**

**Requires** [114 · Stage through chat and review on the map](REVERSIBLE-PLACEMENT.md#assignment-114), [128 · Bounded semester search](#assignment-128). **Case coverage** 005-B, 005-C.

- [ ] Bind explicit selection to the actual option shown; stage only its validated operations. Surface which existing bookings would move first. Derive requested, already placed, newly placed and outstanding counts from the saved timetable and requested part IDs, recalculating after manual edits.
- [ ] Use the 20-part example with three existing moves. Return one moved booking manually to its original time. Coverage stays at 18 and disruptions drop to two. Try a stale option, ask for alternatives while pending and decline the candidate.
