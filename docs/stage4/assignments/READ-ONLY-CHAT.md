# Read-only registrar chat assignments

Parent [milestone 001](../Task.md#task-001). Read the [shared execution rules](../Task.md#shared-execution-rules) and the references below for the selected assignment. The local implementation and acceptance evidence are recorded in the [delivery record](../DELIVERY-RECORD.md).

[Chat UI and motion](../CHAT-UI-AND-MOTION.md) · [AI and evidence](../AI-AND-EVIDENCE.md) · [Function catalog](../FUNCTION-CATALOG.md) · [Milestone acceptance cases](../ACCEPTANCE-CASES.md#task-001)

## Assignment 101

**Registrar-only workspace context**

**Requires** a project checkout only. **Case coverage** 001-A, 001-B.

- [x] Start at [registrar sessions](../../../app/Http/Controllers/Scheduling/RegistrarSessionController.php) and the [editor read](../../../app/Http/Controllers/Scheduling/EditorScheduleController.php). Add the opt-in Tuki access boundary and a read-only term projection. Return authorized term, view, revision and selection facts. Use a term with no provisioned templates.
- [x] Exercise the real read entry point as registrar, guest, faculty and expired session, with live scheduling or Tuki disabled, and across terms. Compare stored cards, revision and release before and after the successful first read.

## Assignment 102

**Private conversation history**

**Requires** [101 · Registrar-only workspace context](#assignment-101). **Case coverage** 001-A, 001-B.

- [x] Introduce private chat/message storage in a reviewed scheduling migration. Implement registrar-owned create, list and reopen for a conversation bound to its term. Preserve message order and tie message requests to stable IDs across retries. Use the existing private response and session conventions.
- [x] Use two registrar identities and two terms. Reopen the right history after reconnect, retry the same send once, and deny a direct request using the other owner’s ID. Verify grants on disposable PostgreSQL and that scheduling state does not change.

## Assignment 103

**Grounded guide and card lookups**

**Requires** [101 · Registrar-only workspace context](#assignment-101). **Case coverage** 001-A, 001-B.

- [x] Implement `find_guidance`, `find_records` and `inspect_card` against the term projection, [class catalog](../../../app/Scheduling/ClassCatalog.php) and [assessment sources](../../../app/Scheduling/AssessmentCatalog.php). Bundle the allowlisted guide headings and revisions in the application image. Keep planned guidance identifiable and projections bounded.
- [x] Ask why IT 95 cannot be removed and what Publish does. One answer identifies the actual quiz, the other the relevant current guide. Repeat with duplicate titles in another section and an empty term. Verify direct lookups in the built image.

## Assignment 104

**Read-only answers through the provider**

**Requires** [102 · Private conversation history](#assignment-102), [103 · Grounded guide and card lookups](#assignment-103). **Case coverage** 001-A, 001-B.

- [x] Connect the approved Laravel AI SDK behind the server flag and the normal chat send endpoint. Assemble messages from owned history, current facts and cited headings. Compact older turns with references. Allow only read tools at this checkpoint. Enforce outbound fictional-data policy, quotas, timeouts and usage accounting at the provider boundary.
- [x] Use the provider fake to check named selection, citation, budget exhaustion, interrupted response and retry. A prohibited real-data input makes zero provider calls. A long chat still recovers the last relevant choice from its source. Record hosted-model evidence separately when available.

## Assignment 105

**Movable launcher and conversation panel**

**Requires** [102 · Private conversation history](#assignment-102). **Case coverage** 001-C.

- [x] Start at [WorkspaceInfo](../../../resources/js/explore/WorkspaceInfo.vue) and [Explore](../../../resources/js/pages/Explore.vue). Integrate the registrar-only launcher, dock/keyboard move, minimize, history list, per-chat composer drafts and focus return. Exercise the UI with the history endpoint and a controlled reply fixture while the provider path is developed.
- [x] Test drag versus click, keyboard docking, chat switching, logout, both themes and phone viewing. Reopen to the same draft and scroll position. Verify guest/faculty absence and save screenshots at the supported desktop and narrow viewports.

## Assignment 106

**Send, reveal, stop and show usage**

**Requires** [104 · Read-only answers through the provider](#assignment-104), [105 · Movable launcher and conversation panel](#assignment-105). **Case coverage** 001-C.

- [x] Wire real send/retry and message history to the panel. Tie both gecko poses to visible text, support Stop and Show full reply, and distinguish measured token usage, estimated context and unavailable quota. Keep file and approval controls dependent on their owning tasks.
- [x] Test delayed chunks, interruption, IME composition, a stored reply, reduced motion and a failed send. The face closes with the last visible text, the draft survives a retry, screen readers hear coherent messages, and the usage display agrees with the supplied accounting.
