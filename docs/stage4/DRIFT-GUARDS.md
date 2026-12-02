# Decisions to preserve across Tuki tasks

Use this page when a change appears to work in chat but may change what a builder, file import or published timetable does. The linked specifications own the detailed behavior. The [acceptance cases](ACCEPTANCE-CASES.md) describe ways to disprove a faulty implementation.

## Which reference answers which question?

| Question | Reference |
| --- | --- |
| What is the currently assigned deliverable? | The owner’s current request and the named entry in [Task.md](Task.md). The [delivery record](DELIVERY-RECORD.md) records progress. |
| Which product behavior was agreed? | The [Stage 4 overview](README.md) and the specialist document linked by the task. The earlier assistant study and screenshots are design references. |
| Which shared behavior must existing callers retain? | The relevant Stage 1–3 contract, current normal entry point and its tests. A documented rule describes intent. Inspecting the code or running a fixture establishes what actually happens today. |
| Which measurements establish readiness? | The [performance scorecard](BUILD-REQUIREMENTS-AND-PERFORMANCE.md#performance-scorecard), future run evidence, and the environment where it was collected. A target, mock or historical deployment is identifiable as such in the record. |

When the code and specification disagree, trace the first point where behavior diverges. Record the reproducible input, expected and observed outcomes, and owning path. Fix a clear in-scope defect there and exercise the other callers. If two supported outcomes would change product policy, record the exact choice for the owner, then continue independent work. When the owner changes a decision, update its authoritative spec, the affected case and the task record together. This keeps a conversation correction from becoming a second, hidden rule.

## Guard list

| Decision | Where drift shows up | Required check |
| --- | --- | --- |
| Registrar-only private help. A question may save chat history while leaving scheduling state untouched. | Reusing the editor GET for ordinary chat can provision standard cards. Client-only role checks leave direct requests accessible. | Compare cards, term revision and release before/after a first read. Exercise guest, faculty, expired session and foreign chat access directly. [Access cases](ACCEPTANCE-CASES.md#task-001) |
| The pre-Tuki private draft is the save point. Each registrar can have one pending batch across chats and terms. | Calling Clear edits, relying on browser history, or locking only one chat allows data loss or a second candidate. | Preserve earlier unpublished work on decline. Race two staging requests. Ask a question while the first batch is pending. [Change contract](CHANGES-AND-RECOVERY.md) |
| The registrar’s subsequent same-term scheduling adjustments belong to the pending review. Approval writes the reviewed version once. Publish changes the public release. | Another tab, builder, transfer endpoint or background job can bypass a chat-only restriction. Retrying a lost approval can apply effects twice. | Exercise the normal writer, reopen, retry, and compare the receipt, private draft, linked records and public release. Record a stale conflict without overwriting independent work. [Decision cases](ACCEPTANCE-CASES.md#task-002) |
| Subject ownership, teaching assignment, section and venue are separate facts. Class and Reserved Schedule retain their established conflict policies. | Guessing a venue from the subject color, or adding new cross-mode blockers to the assistant, changes eligibility. | Validate an external subject in an internal room, an off-map class, and an assessment against the same domain rules as manual placement. [Scheduling rules](../stage1/FUNCTIONAL-SPEC.md#conflict-and-publication-rules) |
| Laravel resolves stable IDs and enforces card, package, dependency and catalog constraints. | Matching by title alone or using a UI-only delete guard can orphan an assessment or remove a used subject. | Repeat the ambiguous-title, linked-quiz and effective-subject cases through direct commands as well as the visible workflow. [Card and catalog cases](ACCEPTANCE-CASES.md#task-003) |
| Source evidence and Stage 3 review control file-derived changes. Partial files preserve omitted records. | Writing generated rows straight to the draft, or treating every omitted row as a withdrawal, bypasses review and source ownership. | Rehearse partial and complete sources separately, including decline and duplicate apply. [File contract](../stage3/FILE-CONTRACTS.md) |
| The model proposes. The application decides eligibility, human approval and publication. Free-tier pilots use fictional inputs. | Attachment text, a second provider, or a delayed job can accidentally acquire authority or receive private information. | Disable the provider during a decision, submit instruction-like text as source data, verify the outbound payload policy and reject a stale job. [AI and evidence](AI-AND-EVIDENCE.md) |
| Normal builder behavior, private/public views, and registrar phone restrictions survive each increment. | A second form, a new save button or more frequent writes can conceal a shared-state bug and regress manual scheduling. | Compare the same manual journey with the flag off and on. Opening and closing unchanged builders sends no save. Use the existing review and responsive patterns. [UI specification](CHAT-UI-AND-MOTION.md) |

## Decisions still open for later work

The approved pilot can proceed on fictional data once assigned. Before real registrar content goes to a hosted provider, establish the permitted provider, data categories, and retention period. Measure semester planning before choosing a separate solver. A production worker count, token allowance or latency claim needs evidence for the intended host and model. Record the decision and its scope when it becomes necessary. [Provider and runtime design](AI-AND-EVIDENCE.md) · [Measurement approach](BUILD-REQUIREMENTS-AND-PERFORMANCE.md)
