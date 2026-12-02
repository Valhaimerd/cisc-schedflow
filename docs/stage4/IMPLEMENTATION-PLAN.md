# Tuki implementation plan

**Goal** — Deliver a registrar-only assistant that can explain SchedFlow, prepare evidence-backed scheduling changes and let the registrar safely keep or revert a whole batch.

**Architecture** — Vue owns the chat and review interaction. Laravel owns identity, context, domain validation and decisions. PostgreSQL stores private conversation and proposal records. The Laravel AI SDK supplies the model interface. [Product workflow](REGISTRAR-WORKFLOW.md) · [Change contract](CHANGES-AND-RECOVERY.md) · [AI and evidence](AI-AND-EVIDENCE.md)

**Execution gate** — All tasks below are planned. Start implementation only after the project owner gives the signal. Build each increment behind a server-side feature flag, initially off. Give the read-only assistant its own usable checkpoint before enabling proposal writes.

The seven numbered steps below are milestones. For a single implementation chat, select an assignment from the [101–133 directory](Task.md#assignment-directory), check its prerequisites and use its scoped proof of completion. Record actual results in the [Stage 4 delivery record](DELIVERY-RECORD.md#assignment-checkpoints).

### 1. Establish a registrar-only, read-only chat

- [ ] Add failing access and isolation cases alongside [registrar access tests](../../tests/Feature/Scheduling/RegistrarAccessTest.php). Cover guest, faculty, expired registrar session, preview mode, another conversation owner, and a term whose templates have never been provisioned. Compare schedule rows/revisions before and after a help message.
- [ ] Add proposed `TukiController` under `app/Http/Controllers/Scheduling/` and term-scoped routes in [web routes](../../routes/web.php). Use `requireRegistrar` and the live scheduling flag. Store chats under the private scheduling schema and validate ownership on every read. Serve private responses with no-store. Use a read-only term projection which cannot trigger template creation.
- [ ] Introduce a single Laravel AI agent with approved documentation search and read tools. Bundle the allowlisted knowledge index into the image. Configure a fake model in CI. In a separate provider smoke test, send a curated fictional example and check that the response cites the right term, card or guide. Disable free-tier network calls for real workspace content.
- [ ] Replace the disabled control in [WorkspaceInfo](../../resources/js/explore/WorkspaceInfo.vue) and integrate the movable launcher/chat in [Explore](../../resources/js/pages/Explore.vue). Update the old “Tiko” accessibility locator in [the theme test](../../tests/browser/workspace-theme.spec.ts). Follow the [chat UI and motion walkthrough](CHAT-UI-AND-MOTION.md) for the two SVG poses, history, usage meter, streamed reply, keyboard docking, reduced motion, themes and registrar-only visibility.

**Exit evidence:** “What is this card?” and “What does Publish do?” return traceable answers. A help question on a new term leaves its stored cards, revision and release unchanged. Registrar logout removes chat from view immediately.

### 7. Verify multilingual message understanding

Run this milestone after the read-only chat and before enabling a scheduling write. Its number preserves the existing assignment IDs.

- [ ] Have fluent reviewers label equivalent English, Filipino and Taglish questions and change requests on fictional terms. Include negation, exceptions, corrections, typos and dictation errors that alter the target.
- [ ] Connect the original message and captured workspace context to the same typed interpretation and record lookup. Exercise clarification, language switching, pending-proposal rules and natural replies with exact UI labels. Keep scheduling operations simulated in this milestone.
- [ ] Run the [language acceptance cases](ACCEPTANCE-CASES.md#task-007) against held-out phrasing. Record which behaviors were tested with the fake provider and which with the selected model. Carry the fixtures into the real operations in 002–005 and the integrated rehearsal in 006. [Functional requirements](MESSAGE-UNDERSTANDING.md)

### 2. Prove the save point with a single class placement

- [ ] For a single class, support a feasibility question and an explicit placement or move. Bind what may change to the resolved request, validate the candidate, and compare the actual changes with that scope before staging. Exercise a time-only move and a blocked slot with a verified alternative. [Request semantics](FUNCTION-CATALOG.md#how-a-request-determines-the-permitted-change)

- [ ] Add a dated migration in `supabase/migrations/` for the private review records described in the [change contract](CHANGES-AND-RECOVERY.md). Test ownership, RLS/grants, one pending proposal per registrar, unique request keys, version checks and a transactional decision receipt on isolated PostgreSQL.
- [ ] Implement a proposal service next to [TermWrites](../../app/Scheduling/TermWrites.php). Define server actions for staging, reading review, manual adjustment, approval and decline. Bind every mutation to actor, term, proposal/version, base revision and idempotency key. Return the existing receipt for identical retries, a conflict for stale input, and a field or dependency reason for an invalid placement. Only explicit registrar UI decisions may invoke approve/decline.
- [ ] Start with one supported operation, placing an existing class card. Add the pending draft selector to the normal [editor controller](../../app/Http/Controllers/Scheduling/EditorScheduleController.php) and [workspace client](../../resources/js/explore/schedule-workspace-api.ts). Route manual placement edits through the candidate and gate other affected writers until covered. Keep pre-existing dirty builders out of the baseline until their ordinary save completes.
- [ ] Render **Review**, **Approve** and **Decline** in chat. Have the modal read its before/Tuki/current values from stored data, including earlier decided batches in the same chat. Connect review revisions and decision conflict recovery before enabling staging in the UI.

**Exit evidence:** Run the revision-22 scenario in the [change contract](CHANGES-AND-RECOVERY.md) for both outcomes. Repeat with a second chat, a stale tab and a lost approval response. Chat answers a follow-up but cannot stage another move. Decline and approve work with the provider disconnected. The public release ID and its contents stay the same.

### 3. Cover card, catalog and builder operations

- [ ] Extend the scope check to batches. For a swap, apply both moves to a temporary timetable before checking conflicts. Verify one feasible swap and one exchange where a longer meeting overlaps a third booking. [Card and batch cases](ACCEPTANCE-CASES.md#task-003)

- [ ] Reuse [DraftRules](../../app/Scheduling/DraftRules.php), [ClassSetupWrites](../../app/Scheduling/ClassSetupWrites.php) and [AssessmentCatalog](../../app/Scheduling/AssessmentCatalog.php) for building, editing, removing, placing and unplacing class and assessment cards. Add scope resolution, simultaneous lecture/lab parts, eligible faculty, and explicit targeting for destructive requests. Preserve the normal dependency messages.
- [ ] Extend the candidate to setup changes, effective subject definitions and required side effects. Verify later semesters’ revision numbers and catalogs during staging, decline and approval. Add parity tests for adjustments through both schedule builders, Class Builder and loaded/built cards. Keep ordinary save-on-close and no-save-on-unchanged behavior. Keep transfer application gated for pending work until step 4.
- [ ] Connect the pending indicator to the map and affected builders. Enforce Publish, Finalize, clear and lock preconditions in both UI and backend. Check the faculty-request conversion path, release reads and export versions. Either carry each side effect into the approved transaction or explain the unsupported action and preserve the pending work.

**Exit evidence:** A quiz linked to IT 95 blocks removing its source. A registrar can adjust a different card in the same pending semester and revert both changes. A later-semester subject dependency prevents an invalid update. An unrelated term edit survives a decline. The section/subject chooser retains the same actual pairings as the manual builder.

### 4. Add PDF, plain text and incomplete spreadsheet intake

- [ ] Preserve Stage 3 reader, mapping, evaluator and ownership rules. Extend [TransferDataImport](../../app/Scheduling/TransferDataImport.php) to evaluate against an explicit working state; today it loads the canonical term internally. Route manual Stage 3 review/apply in a pending workspace to the same candidate and candidate version. Keep short-lived session-bound file reviews separate from durable Tuki proposals.
- [ ] Implement bounded PDF extraction and plain-text reading. Preserve PDF page regions, TXT line ranges and CSV row/column references when passing field-level corrections into [TransferImport](../../resources/js/explore/TransferImport.vue). A prose-only attachment can support questions without producing scheduling rows. Mark uncertain rows, dependency exclusions and replacements. For incomplete CSV allow header mapping and propagate only registrar-confirmed repairs. Reuse Stage 3’s receipt and ownership logic for accepted complete departmental sources.
- [ ] Exercise both a supported file and an ambiguous one. Include shifted CSV columns, duplicate codes across sections, a scanned grid with a merged time block, a changed room, a missing faculty, a wrong term and instruction-like text in a file. Simulate a timeout, repeated upload, expired file review and stale candidate. Verify no partial canonical changes on failure.

**Exit evidence:** A PDF with an unambiguous class creates the intended candidate block with a page reference. One ambiguous row stays unresolved. The registrar’s subsequent time correction shows in Review. Declining leaves no cards, placements, new canonical source receipt or effective catalog effects from that batch. Approval of a repeated request produces one receipt.

### 5. Extend planning from one section to a semester

- [ ] Rank feasible alternatives by the registrar’s stated constraints and how little each option disrupts existing work. Generate Review counts from the stored timetables and requested parts. Recompute the counts after a manual adjustment. [Semester review example](REGISTRAR-WORKFLOW.md#what-a-semester-review-should-say)

- [ ] Implement a bounded deterministic planner around [PlacementConflicts](../../app/Scheduling/PlacementConflicts.php) and the complete scheduling validator. Gather actual template/loaded cards, assignments, existing blocks and available evidence for fixed external commitments. Rank only valid candidates and return alternatives with their reasons.
- [ ] Add fixtures for BSIT 1A at the Tennis Yard, simultaneous lab subgroups, a partly placed class, a missing active instructor, a lecture and required labs, a dated assessment outside the term, and a semester with insufficient space. Check that existing placements move only when the request explicitly allows it.
- [ ] Run a representative whole semester in a bounded job. Compare feasible coverage, unchanged fixed blocks, unresolved reasons, elapsed time and peak memory to the same fixture solved section-by-section. Use these measurements to decide whether to add a solver. Never hold a DB transaction across the search or inference. Recheck permissions, revisions and the pending state before delivering the result.

**Exit evidence:** Zero invalid staged placements, a reason for each unplaced part, reproducible results for the same inputs and an explicit partial outcome when constrained. Other editors remain responsive while the job runs. A late job cannot start a second proposal.

### 6. Rehearse the release

- [ ] Replay fictional cases derived from registrar corrections across different card orders, selections and paraphrases. Record repeated-run outcomes for each variant and inspect the resulting schedule. [Evaluation procedure](BUILD-REQUIREMENTS-AND-PERFORMANCE.md#how-to-evaluate-and-choose-upgrades)

- [ ] Run `composer test`, `npm run lint`, `npm test`, `npm run build` and the repository Playwright suite with Vite stopped. Test both an empty database and an upgrade from Stage 3 on disposable PostgreSQL. Check that the ordinary builders operate with the feature disabled.
- [ ] Use a fixed, human-labelled evaluation set for provider comparison. Measure correct citations, exact card/section/venue/date/time matches, detection of unresolved rows, recipient data isolation, invalid actions blocked, decision latency and per-run cost. Require zero unauthorized writes and zero silently scheduled ambiguous rows. Record model, fixture and source versions so comparisons are reproducible.
- [ ] Capture evidence with fictional data for the floating launcher, grounded answer, ambiguous import row, pending edits on the timetable, three-way review, decline and approval. Exercise keyboard, reduced motion, a supported tablet, registrar phone viewing and guest isolation. Test recovery after a provider outage, a worker restart and a Docker restart.
- [ ] After an authorized Development rollout, rehearse with one fictional term. Record baseline draft and release, stage and adjust a batch, decline, repeat and approve. Observe the guest and faculty release before any publication. Rehearse actual Publish separately with explicit authorization. Record verified results and remaining limits in Stage 4 before enabling real data.

**Release decisions still needed:** which provider/data agreement permits real registrar prompts and files, how long chat and evidence are retained, and whether measured semester-scale planning warrants a separate solver. These decisions do not prevent a fictional, read-only pilot once implementation is authorized.
