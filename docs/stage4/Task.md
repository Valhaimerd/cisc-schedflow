# Tuki implementation tasks

Start here for a single Tuki assignment or a batch in one chat. **101–133** are independently verifiable work items. **001–007** are milestone references. Start with assignment 101 or request the first [batch](#batch-prompt) of 101–106.

## Assignment directory

Ascending assignment number is a workable execution order. Each brief’s **Requires** line names its dependencies. For example, 101 and 107 can start independently. Once history and lookups are available, 104 can connect the provider while 105 builds the chat panel against a controlled reply. Coordinate edits when assignments touch shared files.

| Milestone | Assignments in suggested order |
| --- | --- |
| [001 · Read-only registrar chat](#task-001) | [101 Registrar-only workspace context](assignments/READ-ONLY-CHAT.md#assignment-101) · [102 Private conversation history](assignments/READ-ONLY-CHAT.md#assignment-102) · [103 Grounded guide and card lookups](assignments/READ-ONLY-CHAT.md#assignment-103) · [104 Read-only answers through the provider](assignments/READ-ONLY-CHAT.md#assignment-104) · [105 Movable launcher and conversation panel](assignments/READ-ONLY-CHAT.md#assignment-105) · [106 Send, reveal, stop and show usage](assignments/READ-ONLY-CHAT.md#assignment-106) |
| [007 · Filipino, English and Taglish](#task-007) | [107 Label multilingual scheduling fixtures](assignments/LANGUAGE.md#assignment-107) · [108 Interpret intent and resolve noisy references](assignments/LANGUAGE.md#assignment-108) · [109 Handle corrections and time across turns](assignments/LANGUAGE.md#assignment-109) |
| [002 · One reversible class placement](#task-002) | [110 Simulate a single placement or move](assignments/REVERSIBLE-PLACEMENT.md#assignment-110) · [111 Store the proposal and its save point](assignments/REVERSIBLE-PLACEMENT.md#assignment-111) · [112 Approve, decline and recover a stale proposal](assignments/REVERSIBLE-PLACEMENT.md#assignment-112) · [113 Route the ordinary editor to the candidate](assignments/REVERSIBLE-PLACEMENT.md#assignment-113) · [114 Stage through chat and review on the map](assignments/REVERSIBLE-PLACEMENT.md#assignment-114) |
| [003 · Cards, catalogs and builders](#task-003) | [115 Class cards and lecture/lab groups](assignments/CARDS-AND-BUILDERS.md#assignment-115) · [116 Assessment cards and source dependencies](assignments/CARDS-AND-BUILDERS.md#assignment-116) · [117 Reserved placements, unplacing and swaps](assignments/CARDS-AND-BUILDERS.md#assignment-117) · [118 Program, year and section changes](assignments/CARDS-AND-BUILDERS.md#assignment-118) · [119 Subject revisions and later-term effects](assignments/CARDS-AND-BUILDERS.md#assignment-119) · [120 Publication review and export versions](assignments/CARDS-AND-BUILDERS.md#assignment-120) |
| [004 · Evidence-backed file intake](#task-004) | [121 Private attachments and chat file chips](assignments/FILE-INTAKE.md#assignment-121) · [122 Recoverable background jobs in Docker](assignments/FILE-INTAKE.md#assignment-122) · [123 TXT and incomplete spreadsheet mapping](assignments/FILE-INTAKE.md#assignment-123) · [124 Extract PDF timetable blocks with evidence](assignments/FILE-INTAKE.md#assignment-124) · [125 Evaluate and apply Stage 3 against a candidate](assignments/FILE-INTAKE.md#assignment-125) · [126 Review and stage chat imports](assignments/FILE-INTAKE.md#assignment-126) |
| [005 · Section and semester planning](#task-005) | [127 Feasible options for one section](assignments/TIMETABLE-PLANNING.md#assignment-127) · [128 Bounded semester search](assignments/TIMETABLE-PLANNING.md#assignment-128) · [129 Choose a plan and reconcile Review counts](assignments/TIMETABLE-PLANNING.md#assignment-129) |
| [006 · Release rehearsal and evidence](#task-006) | [130 Database, recovery and release isolation](assignments/RELEASE-REHEARSAL.md#assignment-130) · [131 Registrar usability and workload rehearsal](assignments/RELEASE-REHEARSAL.md#assignment-131) · [132 Evaluate language and tool accuracy](assignments/RELEASE-REHEARSAL.md#assignment-132) · [133 Development rehearsal and readiness report](assignments/RELEASE-REHEARSAL.md#assignment-133) |

## Shared execution rules

1. Read [AGENTS.md](../../AGENTS.md), the [Stage 4 overview](README.md), [drift guards](DRIFT-GUARDS.md), the selected brief, its parent milestone and the latest [delivery record](DELIVERY-RECORD.md). Use the relevant parts of the linked specifications. The function catalog owns the operation contracts and the change contract owns approval and recovery.
2. Check the working tree and verify each prerequisite’s actual interface or recorded evidence. If an equivalent implementation exists, use it. If a required dependency is missing, finish any independent work in scope and record the blocking ID and missing behavior. Preserve unrelated in-progress changes. A repeated assignment resumes its checkpoint, or reports existing verified evidence if it still applies.
3. Trace the normal entry point. Make the smallest correct change at the owner of the behavior, including other in-scope callers that share it. Honor registrar-only and term-scoped access, the one-pending-proposal rule, private drafts, explicit publication and the existing manual builders. Follow the repository’s authorization rules for external actions.
4. Exercise the brief’s success and rejection paths and the normal workflow it touches. For server changes run the relevant Laravel feature checks; for UI changes build the assets and exercise the relevant Playwright journey with Vite stopped. Follow [repository verification](../../AGENTS.md#verification) for cross-stack changes and releases. Use disposable databases for destructive test fixtures. A brief may own only part of a milestone case; record the part actually exercised.
5. Record each assignment’s ID, tested checkout, environment, results, evidence and unfinished work in the [delivery record](DELIVERY-RECORD.md#assignment-checkpoints). For a single assignment, stop at that ID. For a batch, continue through the requested range in dependency order. When the range covers a milestone, run its combined acceptance checks before marking it verified.

## Repeatable chat prompt

Change the number on the first line and paste the entire block in the implementation chat.

```text
Perform Stage 4 Assignment 101.

Start at docs/stage4/Task.md. Follow its shared execution rules, the repository AGENTS.md, the linked assignment brief, and the latest delivery record. Verify the prerequisites against the current checkout.

Complete only this assignment. Trace the real workflow, fix issues at the layer that owns them, and preserve existing scheduling, access and approval rules. Run the assignment’s acceptance checks and the relevant normal workflow. Record what you verified, where you verified it, and anything still blocked in docs/stage4/DELIVERY-RECORD.md. Report the result and the next ready assignment ID.
```

## Batch prompt

```text
Perform Stage 4 assignments 101-106 in this session. Follow docs/stage4/Task.md.
```

Both endpoints are included. Change only the range for the next batch. One request authorizes work on every assignment in that range. Verify and record each one as you go, then continue without a routine approval between IDs. If a prerequisite is genuinely missing, record the affected IDs and continue with any independent assignment in the requested range. Existing permissions for hosted operations and publication still apply. Repeating the range resumes from its verified checkpoints. At the end, report completed and blocked IDs, supporting evidence and the next ready assignment.

The natural milestone batches are **101–106**, **107–109**, **110–114**, **115–120**, **121–126**, **127–129** and **130–133**.

## Milestone references

The [implementation plan](IMPLEMENTATION-PLAN.md) describes each milestone’s outcome. Tasks 001–006 cover the approved design. Task 007 records the multilingual requirements. A future assignment request starts that assignment.

| ID | Outcome |
| --- | --- |
| [001](#task-001) | The registrar can ask about a card or workflow in a private, read-only chat. |
| [007](#task-007) | Tuki understands Filipino, English and Taglish scheduling requests and can distinguish harmless typos from ambiguous record references. |
| [002](#task-002) | The registrar can try, adjust, approve or decline one class placement. |
| [003](#task-003) | Cards, catalog changes and both builders follow the same proposal rules. |
| [004](#task-004) | PDF, TXT and spreadsheet findings can enter the existing import review with evidence. |
| [005](#task-005) | The registrar can compare feasible section or semester timetables and stage a choice. |
| [006](#task-006) | A release rehearsal establishes which behaviors and environments have been verified. |

## Starting or resuming a task

Use the [shared execution rules](#shared-execution-rules) and find the selected assignment in the [directory](#assignment-directory). The milestone order is **001 → 007 → 002 → 003 → 004 → 005 → 006**. Task 007 exercises message understanding against read tools and simulated operations before the first registrar-facing proposal is enabled.

For Tasks 002–003, use the [request semantics and scope checks](FUNCTION-CATALOG.md#how-a-request-determines-the-permitted-change) to verify a time-only move, conflict alternatives and a two-booking swap. Task 005 owns the [semester review counts](REGISTRAR-WORKFLOW.md#what-a-semester-review-should-say). Task 006 owns [replaying registrar corrections](BUILD-REQUIREMENTS-AND-PERFORMANCE.md#how-to-evaluate-and-choose-upgrades).

## Task 001

**Deliver registrar-only, read-only chat.** Start at session authorization and a term that has never provisioned standard cards. Deliver grounded help and card lookup, a movable launcher, persistent private history and the accessible chat interactions for this phase. Restrict the hosted free-provider pilot to its approved fictional inputs. The intake and decision controls belong to the phases that make them functional.

- **Read:** [Plan step 1](IMPLEMENTATION-PLAN.md#1-establish-a-registrar-only-read-only-chat), [registrar workflow](REGISTRAR-WORKFLOW.md), [chat UI and motion](CHAT-UI-AND-MOTION.md), [AI and evidence](AI-AND-EVIDENCE.md), [workspace access](../CLASS-SCHEDULE-VIEWING.md).
- **Trace:** [Registrar session](../../app/Http/Controllers/Scheduling/RegistrarSessionController.php), [editor read and template provisioning](../../app/Http/Controllers/Scheduling/EditorScheduleController.php), [existing launcher](../../resources/js/explore/WorkspaceInfo.vue).
- **Done when:** an authorized question returns the correct source or record, access and term isolation hold, and asking for help creates zero scheduling writes. Record the [access and chat cases](ACCEPTANCE-CASES.md#task-001).

## Task 007

**Understand how registrars ask for work.** Build on the read-only chat from 001. Map equivalent English, Filipino and Taglish messages to the same typed intent and arguments. Cover mixed-language follow-ups, informal spellings, corrections, spoken-form transcripts and clarification of ambiguous records. Use fictional input and simulated operation results at this checkpoint.

- Read the [message understanding requirements](MESSAGE-UNDERSTANDING.md), [implementation step](IMPLEMENTATION-PLAN.md#7-verify-multilingual-message-understanding) and [function catalog](FUNCTION-CATALOG.md).
- Record the [language acceptance cases](ACCEPTANCE-CASES.md#task-007) for each language style and identify the operations and provider actually tested. Task 002 verifies the first live proposal against the same expected meaning.

## Task 002

**Prove one reversible placement.** Build on the registrar identity, term context and chat from 001. Stage one movement or placement of an eligible existing class, show the candidate in the normal editor, allow a manual adjustment there and expose Review, Approve and Decline. Cover the server boundaries that could bypass the pending proposal before exposing it to the registrar.

- **Read:** [Plan step 2](IMPLEMENTATION-PLAN.md#2-prove-the-save-point-with-a-single-class-placement), [changes and recovery](CHANGES-AND-RECOVERY.md), [review interaction](REGISTRAR-WORKFLOW.md#a-registrars-review), [Stage 1 publication design](../stage1/DATA-AND-RELEASE.md).
- **Trace:** [Term write transaction](../../app/Scheduling/TermWrites.php), [editor commands](../../app/Http/Controllers/Scheduling/EditorScheduleController.php), [release boundary](../../app/Scheduling/PublishTerm.php).
- **Done when:** a manual 11 AM adjustment appears in the three-way review, both decisions work during an AI outage, retries yield one decision and a second chat cannot stage another proposal. Record the [decision and concurrency cases](ACCEPTANCE-CASES.md#task-002).

## Task 003

**Extend the proven save point to cards, catalog and builders.** Start with the proposal behavior from 002. Include Class Builder, Loaded Faculty Cards, Built Assessment Cards, Class and Reserved Schedule Builders, and their dependent writes. Account for effective-dated subject definitions, assessment links, release controls and preview/export version selection. Preserve manual save-on-close behavior.

- **Read:** [Plan step 3](IMPLEMENTATION-PLAN.md#3-cover-card-catalog-and-builder-operations), [integration with existing writers](CHANGES-AND-RECOVERY.md#integration-with-the-existing-writers), [Stage 1 scheduling rules](../stage1/FUNCTIONAL-SPEC.md), [Stage 2 faculty requirements](../stage2/FUNCTIONAL-SPEC.md).
- **Trace:** [Card and placement rules](../../app/Scheduling/DraftRules.php), [class setup writes](../../app/Scheduling/ClassSetupWrites.php), [assessment sources](../../app/Scheduling/AssessmentCatalog.php), [faculty request conversion](../../app/Scheduling/FacultyRequirements.php).
- **Done when:** both the ordinary editor and Tuki enforce dependencies, needed side effects travel together and discarding a candidate preserves unrelated records and later terms. Record the [card and catalog cases](ACCEPTANCE-CASES.md#task-003).

## Task 004

**Accept file-derived proposals through Stage 3.** Start with the candidate, catalog and card paths from 002–003. Add PDF, TXT and CSV via chat and preserve the existing structured transfer formats in Import / Export. Carry original source locations and registrar corrections through review. Use the same candidate version when the registrar applies manual transfer changes during a pending proposal.

- **Read:** [Plan step 4](IMPLEMENTATION-PLAN.md#4-add-pdf-plain-text-and-incomplete-spreadsheet-intake), [Stage 3 file contract](../stage3/FILE-CONTRACTS.md), [AI and evidence](AI-AND-EVIDENCE.md), [file chips and usage](CHAT-UI-AND-MOTION.md#file-chips-and-token-usage).
- **Trace:** [File reader](../../app/Scheduling/TransferFiles.php), [import evaluator](../../app/Scheduling/TransferDataImport.php), [review and apply endpoints](../../app/Http/Controllers/Scheduling/TransferDataController.php), [existing review UI](../../resources/js/explore/TransferImport.vue).
- **Done when:** resolvable rows stage once, doubtful rows retain their source, and declining removes candidate effects without producing canonical source receipts. Record the [intake cases](ACCEPTANCE-CASES.md#task-004).

## Task 005

**Suggest placements for one section, then a semester.** Reuse the approved scope, card rules and proposal path from 002–003. Use confirmed external commitments and any reviewed inputs already available. Start with actual loaded cards, preserve fixed blocks and return reasons for unplaced parts. Only an explicit request to stage a choice creates a proposal.

- **Read:** [Plan step 5](IMPLEMENTATION-PLAN.md#5-extend-planning-from-one-section-to-a-semester), [CISC and off-map coverage](../CLASS-SCHEDULE-COVERAGE.md), [placement approach](AI-AND-EVIDENCE.md#suggesting-placements-at-section-and-semester-scale), [performance scorecard](BUILD-REQUIREMENTS-AND-PERFORMANCE.md#performance-scorecard).
- **Trace:** [Standard cards](../../app/Scheduling/StandardClassCards.php), [conflict checks](../../app/Scheduling/PlacementConflicts.php), [batch validation](../../app/Scheduling/DraftRules.php).
- **Done when:** every requested part is accounted for, a feasible small example matches its known solution, and a delayed job cannot stage stale work. Record the [planning cases](ACCEPTANCE-CASES.md#task-005) and the measured limits of the semester run.

## Task 006

**Rehearse the integrated release and report readiness.** Start with the evidence from 001–005 and 007 and the exact checkout under test. Exercise the normal builders with Tuki disabled, then the enabled workflows on fictional data. Test fresh and Stage 3 upgrade databases, interrupted requests, responsive behavior, privacy boundaries and resource use. Report language results by operation. Separate local evidence, Docker evidence and any authorized hosted rehearsal.

- **Read:** [Plan step 6](IMPLEMENTATION-PLAN.md#6-rehearse-the-release), [acceptance and rehearsal cases](ACCEPTANCE-CASES.md#task-006), [performance scorecard](BUILD-REQUIREMENTS-AND-PERFORMANCE.md#performance-scorecard), [Stage 1 local setup](../stage1/LOCAL-WORKSPACE.md), [Stage 3 verification precedent](../stage3/VERIFICATION.md).
- **Check:** use the [repository verification commands](../../AGENTS.md#verification), focused PostgreSQL checks and the affected browser journeys. Use a disposable database for destructive fixtures. The earlier Stage 3 results identify existing coverage; Stage 4 results need their own evidence.
- **Done when:** the [delivery record](DELIVERY-RECORD.md) identifies tested revision, environments, results, remaining limits and the state of the guest/faculty release. Hosted changes or actual publication require authorization for that action. If those steps are pending, report the completed local rehearsal and the exact outstanding step.
