# Cards, catalogs and builders assignments

Parent [milestone 003](../Task.md#task-003). Read the [shared execution rules](../Task.md#shared-execution-rules) and the references below for the selected assignment. The checked items were verified locally. See the [delivery record](../DELIVERY-RECORD.md#cards-catalogs-and-builders-verification) for observed results.

[Function catalog](../FUNCTION-CATALOG.md) · [Candidate writer contract](../CHANGES-AND-RECOVERY.md#integration-with-the-existing-writers) · [Scheduling rules](../../stage1/FUNCTIONAL-SPEC.md) · [Milestone acceptance cases](../ACCEPTANCE-CASES.md#task-003)

## Assignment 115

**Class cards and lecture/lab groups**

**Requires** [114 · Stage through chat and review on the map](REVERSIBLE-PLACEMENT.md#assignment-114). **Case coverage** 003-A, 003-D.

- [x] Implement build, edit and removal for a resolved class or lecture/lab group against the candidate. Reuse [DraftRules](../../../app/Scheduling/DraftRules.php) and the existing transfer card construction where appropriate. Route manual Loaded Faculty Cards operations through the same state owner.
- [x] Build and adjust a complete lecture/lab group, compare with the normal builder, then try a placed removal, duplicate card and a partly invalid batch. Both the staged group and any rejection must have the expected full set of IDs.

## Assignment 116

**Assessment cards and source dependencies**

**Requires** [114 · Stage through chat and review on the map](REVERSIBLE-PLACEMENT.md#assignment-114). **Case coverage** 003-A, 003-C, 003-D.

- [x] Resolve actual section/subject pairings through [AssessmentCatalog](../../../app/Scheduling/AssessmentCatalog.php). Support building, editing and removal in chat and the normal assessment panel. Track or guard a [faculty request](../../../app/Scheduling/FacultyRequirements.php) conversion and its source link as one change.
- [x] Try the IT 95 quiz with an active placed source, an inactive instructor and a missing source. Exercise source removal with a linked quiz. Approve and decline a request conversion or demonstrate that the documented guard prevents both effects together.

## Assignment 117

**Reserved placements, unplacing and swaps**

**Requires** [115 · Class cards and lecture/lab groups](#assignment-115), [116 · Assessment cards and source dependencies](#assignment-116). **Case coverage** 003-A, 003-D, 003-E.

- [x] Extend the single-class operations to dated assessment placements and unplacing. Compose two booking moves into one final-state validation for a swap. Use the existing locks, term-date and venue validators. Cover both internal and off-map builders and save-on-close.
- [x] Swap two occupied slots, then repeat with a longer part colliding with a third booking. Try an out-of-term exam, an off-map constraint and an unplace that would orphan a quiz. Check atomicity and the exact stored candidate through both normal builders.

## Assignment 118

**Program, year and section changes**

**Requires** [114 · Stage through chat and review on the map](REVERSIBLE-PLACEMENT.md#assignment-114). **Case coverage** 003-B, 003-D.

- [x] Translate scoped program and section edits into the full [Class Builder setup](../../../app/Scheduling/ClassSetupWrites.php) for the selected candidate. Preserve sibling years, blank headcounts and existing program defaults. Route manual plus/minus and year toggles through the same selector.
- [x] Enable two years for one program, then add one section and try removing an in-use program. Reopen Faculty Loading Cards and check section IDs, headcounts and rollback. Untouched programs and other semesters retain the expected values.

## Assignment 119

**Subject revisions and later-term effects**

**Requires** [114 · Stage through chat and review on the map](REVERSIBLE-PLACEMENT.md#assignment-114). **Case coverage** 003-B, 003-D.

- [x] Separate calculating a proposed subject change from writing the effective [subject revision](../../../app/Scheduling/ClassSetupWrites.php). Add/edit/delete custom subjects and handle parent/lab references through the existing rules. Include downstream terms in Review and recheck their dependencies at approval.
- [x] Try removing an in-use subject or lab. Stage an allowed edit, inspect it in the candidate and compare future term definitions/revisions before staging, after decline and after approval. The approved effects occur once even on retry.

## Assignment 120

**Publication review and export versions**

**Requires** [114 · Stage through chat and review on the map](REVERSIBLE-PLACEMENT.md#assignment-114). **Case coverage** 003-C, 006-B.

- [x] Inspect release readiness using the existing [publication comparison](../../../app/Scheduling/PublishTerm.php). Resolve the registrar’s pending preview/export, canonical draft and published release deliberately, including pending labels. Exercise the direct Publish, Finalize, lock and Clear edits guards introduced in 113.
- [x] Set different times in release, private draft and candidate. Compare the authorized previews and exports for each version and the guest/faculty timetable. Pending controls cannot publish, clear or finalize. The assistant can explain these differences without a write.
