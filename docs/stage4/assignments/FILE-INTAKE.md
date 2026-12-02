# Evidence-backed file intake assignments

Parent [milestone 004](../Task.md#task-004). Read the [shared execution rules](../Task.md#shared-execution-rules) and the references below for the selected assignment. The checked items were verified locally in the [delivery record](../DELIVERY-RECORD.md#file-intake-verification).

[AI and file intake](../AI-AND-EVIDENCE.md) · [Stage 3 file contract](../../stage3/FILE-CONTRACTS.md) · [Attachment interactions](../CHAT-UI-AND-MOTION.md#file-chips-and-token-usage) · [Milestone acceptance cases](../ACCEPTANCE-CASES.md#task-004)

## Assignment 121

**Private attachments and chat file chips**

**Requires** [102 · Private conversation history](READ-ONLY-CHAT.md#assignment-102), [105 · Movable launcher and conversation panel](READ-ONLY-CHAT.md#assignment-105). **Case coverage** 004-A, 001-C.

- [x] Use the approved picker/drop target for PDF, TXT and CSV and the existing composer state. Store originals privately with owner, chat, term and fingerprint. Enforce limits, expiry/retention and authorized reads. Preserve staged attachments per chat and keep failed sends editable.
- [x] Attach through keyboard and drop, remove a chip, reject an unsupported file, switch chats and revisit. A second owner cannot fetch the content. Plain text in a filename or attachment cannot invoke a schedule action.

## Assignment 122

**Recoverable background jobs in Docker**

**Requires** [102 · Private conversation history](READ-ONLY-CHAT.md#assignment-102). **Case coverage** 004-A, 005-B, 006-A.

- [x] Add the bounded scheduling job path and an application worker using the same image and private shared storage. Persist ownership, progress, source revision, generation and idempotency key. Release term locks before extraction or search. Start with a harmless fictional job.
- [x] Restart a worker in disposable Compose, retry an interrupted job and complete an older job after its term context changes. Progress is recoverable and a repeated or stale job cannot stage or re-send anything.

## Assignment 123

**TXT and incomplete spreadsheet mapping**

**Requires** [121 · Private attachments and chat file chips](#assignment-121). **Case coverage** 004-A, 004-B.

- [x] Convert TXT lines and structured CSV values into candidate Stage 3 rows with raw text and coordinates. Reuse [TransferFiles](../../../app/Scheduling/TransferFiles.php) for supported tables. Track corrected mappings and uncertainty by source version. Retain the normal Import / Export route for XLSX and ICS.
- [x] Read a prose-only note, a shifted CSV and an incomplete file with a blank venue. Repeat mapping after correcting one cell. Report traceable findings and preserved overrides. Partial omission never withdraws an existing record.

## Assignment 124

**Extract PDF timetable blocks with evidence**

**Requires** [121 · Private attachments and chat file chips](#assignment-121), [122 · Recoverable background jobs in Docker](#assignment-122). **Case coverage** 004-A, 004-B.

- [x] Extract bounded PDF page regions with headers, dates, time axes and legends. Map each candidate block to source coordinates, reuse results by owner/fingerprint/extractor version, and isolate uncertain or scanned content. Verify any selected runtime dependency in the application image.
- [x] Use rotated/merged tables, a multi-hour block, ambiguous room and a prose-only PDF. Compare extracted intervals against the original page. Exercise size/time ceilings and provider restrictions; extraction alone leaves the timetable intact.

## Assignment 125

**Evaluate and apply Stage 3 against a candidate**

**Requires** [115 · Class cards and lecture/lab groups](CARDS-AND-BUILDERS.md#assignment-115), [116 · Assessment cards and source dependencies](CARDS-AND-BUILDERS.md#assignment-116), [117 · Reserved placements, unplacing and swaps](CARDS-AND-BUILDERS.md#assignment-117), [118 · Program, year and section changes](CARDS-AND-BUILDERS.md#assignment-118), [119 · Subject revisions and later-term effects](CARDS-AND-BUILDERS.md#assignment-119). **Case coverage** 004-B, 004-C.

- [x] Adapt [transfer evaluation](../../../app/Scheduling/TransferDataImport.php) to take the authorized working state. Keep existing [review/apply semantics](../../../app/Http/Controllers/Scheduling/TransferDataController.php). Bind selected rows and update consent to candidate version. Stage complete-source ownership, withdrawals and receipts with the candidate.
- [x] Through the normal Stage 3 workflow, apply a partial file and an authorized complete source revision, attempt a blocked withdrawal, then repeat approve/decline and stale review. Compare canonical receipts, source ownership and manual adjustment attribution.

## Assignment 126

**Review and stage chat imports**

**Requires** [114 · Stage through chat and review on the map](REVERSIBLE-PLACEMENT.md#assignment-114), [123 · TXT and incomplete spreadsheet mapping](#assignment-123), [124 · Extract PDF timetable blocks with evidence](#assignment-124), [125 · Evaluate and apply Stage 3 against a candidate](#assignment-125). **Case coverage** 004-A, 004-B, 004-C.

- [x] Hand evidence-backed chat rows to the existing [import review](../../../resources/js/explore/TransferImport.vue). Bind corrections and row consent to the owner, chat, file revision and candidate version. Show unresolved fields and source locations. Route an explicit accepted selection through staging once.
- [x] Walk a PDF, TXT and incomplete CSV through correction, row selection, staging, manual adjustment and decision. Exercise timeout, re-upload and an already-pending assistant proposal. Verify row provenance in Review and normal manual import behavior.
