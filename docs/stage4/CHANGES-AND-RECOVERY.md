# Changes, approval and recovery

### The save point belongs to the private draft

Consider a registrar who has already moved IT 95 since the last publication. Tuki then places a different class. Declining Tuki must preserve the earlier IT 95 edit. The existing **Clear edits** command restores a publication checkpoint and has a different scope. For Tuki, capture the private working state immediately before the first proposed schedule change. Keep the candidate work separately until a human decides. [Editor commands](../../app/Http/Controllers/Scheduling/EditorScheduleController.php) · [Publication](../../app/Scheduling/PublishTerm.php)

| State | Who sees it | How it changes |
| --- | --- | --- |
| Published release | Guests and authorized faculty through their existing views | Existing registrar Publish workflow |
| Saved private draft | Registrar editor | Normal saves outside a proposal, or an approved batch |
| Pending proposal | Its owning registrar in the affected semester, including reopened sessions | One initial batch from Tuki, followed by the registrar’s manual adjustments |

A proposal is a durable review record. A database transaction lasts only for the individual preview, adjustment or decision request. Waiting for a person, a PDF job or an AI response never holds open a transaction or a schedule lock.

### Lifecycle and server decisions

| Event | Server behavior |
| --- | --- |
| Read or simulate | Verify registrar identity, term and access. Read a consistent snapshot. Answer against the selected view and identify whether it is published, draft or pending. A read must cause zero scheduling writes. |
| Stage Tuki’s first batch | Resolve stable IDs, verify latest revision and all preconditions under the usual lock, validate the requested operations and atomically store the baseline reference, candidate, initial diff and receipt. Transition to **pending** and prompt for a decision. A no-op produces an explanation. A rejected batch leaves the draft intact. |
| Another Tuki request while pending | Allow questions, explanations, read-only alternatives and review. Deny every path that stages or modifies a candidate, including imports, delayed jobs, retries with different input and tool calls from another chat. State which decision is outstanding. |
| Registrar adjusts | The existing editor opens the candidate. Normal card commands and builder save-on-close validate against its latest version. Track every accepted manual adjustment, including changes to other cards in this semester. A browser omitting the proposal version receives a conflict and reloads the pending context. |
| Approve | Require a direct human UI action and the version shown. Under one transaction, recheck ownership, term status, current base, dependencies and final candidate. Apply the approved effects to the draft and related records, write the receipt and close the proposal. A net-zero proposal can close without incrementing the draft revision. |
| Decline | Require a direct human UI action and the current proposal version. Discard the candidate, including the manual adjustments. Record the decision and reload the current canonical draft. Earlier draft work and other actors’ independent writes survive. With an unchanged base the scheduling result equals the original save point. |
| Lost response, reload or concurrent tab | Re-fetch by authenticated actor and term. Identical requests return their recorded result. An opposite or stale decision gets a conflict. A closed batch cannot reopen through a replay. |

Enforce one pending proposal per registrar across terms and chats with a database uniqueness constraint and transactional checks. A new chat links back to the pending review. Manual work in another term remains independent. Two simultaneous Tuki generation jobs can compute suggestions, but only the first valid staging request can win. Recheck the original actor, request generation, term revision, captured selection and proposal state when a job completes. Discard a late result even if the earlier proposal has since been approved and the slot is free again.

### Integration with the existing writers

The regular class and assessment card panels, both Schedule Builders, Class Builder and the Stage 3 importer can save adjustments to an owned pending version. Manual transfer review pins the proposal ID and version. Chat findings enter the same importer with their original row or page evidence and require an explicit row selection. A staged result uses the normal Tuki review and decision flow. Published reads use the release. Saved draft reads use the canonical private draft. Pending exports pin the proposal identity and version, and pending calendars have separate event IDs.

| Surface | Behavior while the owner has a pending proposal in this term |
| --- | --- |
| Class and Reserved Schedule builders, loaded/built card panels, Class Builder | Read and save the candidate through one server-side draft selector. Map, weekly editor and pending review reflect the same candidate. Opening and closing an untouched builder changes no revision. |
| Stage 3 uploads and corrections using Import / Export | Manual imports can add an attributed registrar adjustment to the pending candidate. The registrar must re-review and renew update consent when the candidate version changes. Chat imports start one new proposal, so an existing proposal must be resolved first. |
| Draft preview and exports | Where the registrar can inspect the candidate, identify it as **Pending Tuki review**. Published previews and exports always resolve the real release. |
| Publish, Finalize, Clear edits and term-wide lock controls | Require the owner to resolve pending work before using these independent actions in the affected term. Enforce that rule on the server as well as in the UI. Tuki has no tools for these decisions. Existing public/faculty timetable readers keep using the release. |
| Faculty preferences and incoming requests | Independent faculty writes retain their own lifecycle. Converting a faculty request asks the registrar to finish pending review first. The term guard covers both card creation and updating the request link. |

The Stage 3 importer evaluates previews inside a rollback transaction. While a proposal is pending, transfer receipts and complete-source ownership stay with its candidate. Approve checks for changed source ownership and commits the approved draft, receipts and source updates in one transaction. Decline keeps the existing draft and receipts. An identical import retry returns its receipt. Class Builder subject edits follow the same candidate boundary for effective dates and later-term revisions. [Transfer controller](../../app/Http/Controllers/Scheduling/TransferDataController.php) · [Class setup](../../app/Scheduling/ClassSetupWrites.php)

### Data and concurrency contract

- Keep conversations and messages scoped to the authenticated registrar and the conversation’s semester. Tie each batch and its decisions to its chat. Store stable IDs, scope, base revision, fingerprints of additional dependencies, candidate version, attributed operations, source references and a durable decision receipt. A partial unique index on the owner for pending batches prevents double staging. Use private scheduling-schema tables with explicit grants and RLS consistent with the existing app. Keep Tuki out of anonymous APIs, public release projections, service-worker caches and browser transcript storage.
- Keep the relevant baseline and candidate or reproducible operations for the pending lifetime. Capture **before**, **after Tuki**, and **current candidate** for affected records. Compute a net summary and retain the chronological item history even if the registrar reverses one item manually. Keep timestamps, stage/adjust/decide request keys and a payload hash so double clicks and reconnects are idempotent.
- Represent side effects as part of the proposal. Subject revisions, effects on later terms, import receipts and source ownership need staging alongside the timetable. Allocate stable identifiers once. Show downstream impact in Review. For a shared catalog update, record affected later-term revisions and verify references again on approval. For complete-source imports retain issuer, venue, release version and withdrawal ownership. Commit their receipts only with the actual draft change. Gate any writer whose full effects cannot yet be represented.
- Reuse the advisory/term lock order in the normal writer. Verify the base revision and dependency versions when creating, adjusting and approving. Scope any preview-time catalog writes to an explicitly rolled-back evaluation, then persist only candidate records. Avoid replaying side effects twice when building both a preview and a receipt. Hold no lock during model inference. [Term writer](../../app/Scheduling/TermWrites.php) · [Source ownership](../../app/Scheduling/TransferDataSource.php)
- A concurrent canonical edit may make a proposal **stale**. Keep its history and candidate visible. Offer to refresh the comparison by reapplying the recorded intents against current data in a new preview. Highlight changed assumptions, leave conflicting items unresolved, and require a fresh human review and version. Decline remains available without overwriting newer data. If the term closes, approval stays blocked and the registrar can discard the pending work.
- Scope all candidate reads and writes server-side using the authenticated owner and term. Include proposal identity/version in any editor response, transfer review, client cache key or dirty-builder buffer that depends on it. On logout clear local private state. On term switch resolve an open builder’s local buffer for its original term, then load the appropriate context. Another user, old tab or imported file cannot supply an owner ID or approval flag to bypass this.

### Chat, editor and decision API

The chat endpoint accepts the saved `editorRevision` when the registrar sends from Editor Mode. It derives the placement from the message or the bound previous offer. Laravel checks the revision and the original request under the term lock before saving the proposal and assistant reply together. A read-only send can omit the editor revision.

The editor and its version endpoint return an optional `proposal` token with `id` and `version`. The ordinary placement save includes that token and the canonical `expectedRevision`. An old token or a write that omits the token while review is pending returns HTTP 409. Candidate saves advance the proposal version.

Tuki uses the existing authenticated registrar session and CSRF checks. The review route at `GET /schedules/terms/{term}/tuki/proposals` returns the registrar’s pending proposal and the selected term’s decision history. When the pending proposal belongs to another term, the response identifies its term and chat so the registrar can return there. The comparison shows saved baseline, Tuki’s initial placement and current candidate, with separate attributed manual adjustments.

`POST /schedules/terms/{term}/tuki/proposals/{proposal}/decision` takes a UUID `requestId`, the displayed `version` and `decision` of `approve` or `decline`. A successful response contains the durable receipt. An identical retry returns that receipt. An older version or contrary decision returns HTTP 409. A review can be reopened after an interrupted reply or a concurrent candidate edit. The provider is outside this request path.

`POST /schedules/terms/{term}/tuki/proposals/{proposal}/refresh` takes the displayed `version`. It checks whether the placement edits can be reapplied to the current private draft. Conflicts with independent edits keep the old comparison available, and the registrar can still decline. A successful refresh advances the candidate version and calls for a fresh review.

### Registrar review endpoints

All three endpoints require a registrar session. POST requests use the workspace CSRF token. Paths below are relative to `/schedules/terms/{term}/tuki`.

| Endpoint | Request and result |
| --- | --- |
| `GET /proposals` | Returns `pending` and up to 20 decisions for this term in `history`, newest first. Within the selected term, each review gives the proposal and chat IDs, version, base revision, status, three versions of each affected booking, and the registrar’s adjustment history. A pending proposal in another term returns its identity and version so the registrar can open the correct semester. |
| `POST /proposals/{proposal}/decision` | Supply the reviewed `version`, a `requestId` UUID and `decision` set to `approve` or `decline`. Returns `receipt` with the proposal ID, status and resulting private revision. Retrying the same request returns the stored receipt. |
| `POST /proposals/{proposal}/refresh` | Supply the reviewed `version` to replay its recorded placement changes onto the latest private draft. An unrelated draft change can yield a new review version in `pending`. A shared booking or changed card requires the registrar to compare the versions and decide how to proceed. |

A changed review version, stale approval or contrary replay returns HTTP 409. An ineligible approval or placement returns HTTP 422. A proposal ID outside the registrar’s selected term or ownership returns HTTP 404. Approval applies the current version to the private draft. The published release retains its own workflow.

### Example acceptance record

Assume the existing private draft is revision 22 and contains an unpublished IT 95 move. Tuki stages one eligible BSIT 3A placement at 10 AM. The registrar changes it to 11 AM. Review shows **unplaced → 10 AM → 11 AM**. With no concurrent work, Decline returns the registrar to revision 22 including the IT 95 move. In the alternative approval test, the new private draft contains the 11 AM placement and the IT 95 move. The guest and faculty releases retain their prior values in both tests until the registrar publishes.
