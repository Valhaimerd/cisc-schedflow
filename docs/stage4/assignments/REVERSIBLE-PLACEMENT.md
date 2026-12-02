# One reversible class placement assignments

Parent [milestone 002](../Task.md#task-002). Read the [shared execution rules](../Task.md#shared-execution-rules) and the references below for the selected assignment. The [delivery record](../DELIVERY-RECORD.md#reversible-placement-verification) contains the verification for this milestone.

[Changes and recovery](../CHANGES-AND-RECOVERY.md) · [Function catalog](../FUNCTION-CATALOG.md) · [Review interaction](../REGISTRAR-WORKFLOW.md#a-registrars-review) · [Milestone acceptance cases](../ACCEPTANCE-CASES.md#task-002)

## Assignment 110

**Simulate a single placement or move**

**Requires** [101 · Registrar-only workspace context](READ-ONLY-CHAT.md#assignment-101), [103 · Grounded guide and card lookups](READ-ONLY-CHAT.md#assignment-103). **Case coverage** 002-D, 002-E, 002-F.

- [x] Resolve an existing class/part and simulate a scoped placement or move against the entire snapshot using [DraftRules](../../../app/Scheduling/DraftRules.php). Compare actual differences with the request. For a conflict, find the smallest valid alternative respecting fixed room/time and full duration.
- [x] Test siblings, a wrong-section move that otherwise fits, a mid-meeting conflict and a time-only request. Preview returns exact before/after fields or actionable options. The draft and release revisions stay unchanged.

## Assignment 111

**Store the proposal and its save point**

**Requires** [102 · Private conversation history](READ-ONLY-CHAT.md#assignment-102). **Case coverage** 002-B, 002-C.

- [x] Build private baseline, candidate, attribution, version and receipt storage. Stage an explicitly requested, prevalidated change under [TermWrites](../../../app/Scheduling/TermWrites.php). Enforce one pending batch per registrar across all chats and terms; tie replay to request identity and content. Exercise the service with a supplied valid change before exposing it in chat.
- [x] Race two staging requests from different chats. Lose the response and retry. Only one pending candidate and one receipt exist, the prior private draft survives and a late worker cannot claim a newer request.

## Assignment 112

**Approve, decline and recover a stale proposal**

**Requires** [111 · Store the proposal and its save point](#assignment-111). **Case coverage** 002-A, 002-B, 002-C.

- [x] Add direct authenticated human decision/read endpoints. Under the term lock, approve the exact reviewed version or discard the owned candidate. Handle stale bases, changed term status, net-zero outcomes and replay without the provider. Show the stored comparison when fresh review is needed.
- [x] Drive both decisions from the same fictional baseline in independent runs. Include an unrelated earlier edit, independent concurrent work, stale approval and a contrary replay. Compare actual draft, receipts and release.

## Assignment 113

**Route the ordinary editor to the candidate**

**Requires** [110 · Simulate a single placement or move](#assignment-110), [111 · Store the proposal and its save point](#assignment-111), [112 · Approve, decline and recover a stale proposal](#assignment-112). **Case coverage** 002-A, 002-C, 003-C.

- [x] Integrate the candidate selector through the [editor](../../../app/Http/Controllers/Scheduling/EditorScheduleController.php) and [workspace client](../../../resources/js/explore/schedule-workspace-api.ts). Route manual placement changes, cache keys and dirty buffers by owner, term and candidate version. Guard other write paths until their effects can be staged, including imports, term controls and publication.
- [x] Use a seeded candidate in the normal builder. Move 10 AM to 11 AM, close, reopen, switch tabs/terms and test untouched close. The right version shows one manual adjustment. Direct guarded requests and a stale tab cannot mutate canonical or published data.

## Assignment 114

**Stage through chat and review on the map**

**Requires** [106 · Send, reveal, stop and show usage](READ-ONLY-CHAT.md#assignment-106), [109 · Handle corrections and time across turns](LANGUAGE.md#assignment-109), [110 · Simulate a single placement or move](#assignment-110), [112 · Approve, decline and recover a stale proposal](#assignment-112), [113 · Route the ordinary editor to the candidate](#assignment-113). **Case coverage** 002-A, 002-B, 002-C, 002-D, 002-E, 002-F.

- [x] Connect explicit chat intent to staging after normal dirty saves finish. Integrate the existing panel’s Review, Approve and Decline, before/Tuki/current values and decision history. Recover a pending batch after reconnect or a second chat. Keep explanations and simulations available while further assistant changes are blocked.
- [x] Run the complete 10 AM → 11 AM walkthrough with the provider disabled at decision time. Rehearse both decisions, a pending follow-up in Taglish, and a failed save. Capture the actual review and assert that published timings stay fixed.
