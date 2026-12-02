# Tuki companion context and conversation plan

**Approved and implemented locally · 3 December 2026**

## Implementation and verification record

The chat uses the three [reviewed handbook files](../../../resources/scheduling/tuki/) for social replies, capability examples and four gecko topics. Laravel interprets supported requests against the current view, selection, term and active roster. The registrar can choose a matching card, ask about a potential reassignment, or request an instructor, preferred venue or meeting-part change for review. Typed operations run through the existing scheduling validators. A clear edit in Editor Mode produces a pending proposal.

The [sample PDF](../../../output/pdf/tuki-timetable/weekly-timetable.pdf) and [TXT](../../../output/pdf/tuki-timetable/weekly-timetable.txt) each went through chat upload, local worker extraction, row review, staging and approval in a disposable fixture. Each reused IT 95, built IT 62 and staged both bookings together. The saved draft changed only on approval. Decline restored the original and a cross-format re-import produced two unchanged bookings. The tests also cover card-only notes, summary followed by a new request, an unknown filename, a changed semester, unknown faculty, an occupied slot and selecting half of a dependent group. [Endpoint rehearsal](../../../tests/Feature/Scheduling/TukiImportTest.php)

Desktop and phone browser checks exercised the native file chooser and selecting a card for the next chat turn. The rebuilt PHP image loaded all three handbook files, answered a published-view capability question, matched a scheduling guide, and extracted two meeting rows from each sample with network access disabled for the extraction check. The importer rehearsal used an isolated database. [Browser checks](../../../tests/browser/tuki-chat.spec.ts)

### Private model trial

A disposable localhost-only llama.cpp server ran Qwen2.5-1.5B-Instruct Q4_K_M on Docker Desktop with four CPUs and 3.125 GiB available. Its observed container memory was 1.44 GiB. It received fictional examples only. The card trial asked it to choose edit, read or clarify and identify the instructor. The conversational trial covered eight non-writing prompts. These were small development-host samples. A fluent registrar has yet to assess the wording. [Model card](https://huggingface.co/Qwen/Qwen2.5-1.5B-Instruct-GGUF) · [Inference server](https://github.com/ggml-org/llama.cpp/blob/master/tools/server/README.md)

| Trial | English | Filipino | Taglish | Median | Slowest |
| --- | --- | --- | --- | --- | --- |
| Card intent | 2/4 | 1/2 | 1/3 | 1.25 s | 2.64 s |
| Non-writing intent | 1/3 | 1/2 | 2/3 | 2.94 s | 4.79 s |

The model called all five read-only, conditional or compound card examples edits. It stays disabled. The local endpoint now passes all nine [card-language regression cases](../../../tests/Fixtures/TukiLanguage/companion-holdout.json), including four correct proposals, three grounded reads and two clarifications. Those cases have informed fixes and are now regression coverage. Broader conversational generalization needs new examples and fluent review. Gemini continues to receive reviewed guide excerpts only.

## Original design and acceptance criteria

Give Tuki a small, maintained handbook and enough context to carry a conversation across turns. A registrar should be able to talk to him in English, Filipino, or Taglish, take a short gecko break, and return to a scheduling question in any semester. Success is answering the thought behind a message and choosing the right action when one is requested.

## What the screenshot tells us

“What are you capable off?” asks for a capability and a usable example. “You keep repeating the same words XD” says the previous answer missed. Those are different conversational jobs. The current workspace recognizes both phrases, but many neighboring phrasings still depend on matching a rule. The fallback looks at the previous reply’s literal wording. Alternating two redirects can still leave the original question unanswered. [Small-talk rules](../../../app/Scheduling/Tuki/SmallTalk.php) · [Reply routing](../../../app/Scheduling/Tuki/ReadAnswer.php)

Tuki already has useful context. Laravel looks up 11 reviewed workflow passages, the registrar’s chat has scoped history, and scheduling answers can inspect current records. Gemini receives the headings and excerpts of matching guides. It never sees the registrar’s wording, so it cannot interpret an unexpected casual message in this setup. [Guide selection](../../../app/Scheduling/Tuki/ReadTools.php) · [Chat memory](../../../app/Scheduling/Tuki/Conversations.php) · [Gemini payload](../../../app/Scheduling/Tuki/GuideProvider.php)

## Give him a handbook he actually uses

Put three reviewed files in `resources/scheduling/tuki/`. The existing Docker runtime already copies the parent directory. Keep the PHP handlers in their existing location and scheduling instructions in their original guides. [Runtime packaging](../../../Dockerfile) · [Existing personality decisions](2026-12-03-tuki-personality-and-small-talk.md)

| Proposed file | Contents | When Tuki uses it |
| --- | --- | --- |
| `voice.md` | Short examples and reply variants for greetings, encouragement, corrections, and getting unstuck in all three language styles. Curious, lightly geeky, comfortable giving a straight answer. | A local social reply uses the relevant entry. A future local model can read the voice guidance and nearby examples. |
| `capabilities.md` | A plain-language description, example request, and pointer to the current handler or guide for each supported feature family. Include lookups, slot checks, class and assessment changes, catalog work, planning, file review, and casual chat. | “What can you do?” gets two or three examples appropriate to the current view. A registrar can ask for the full list. Laravel determines which actions are available. |
| `gecko-facts.md` | Give each reviewed fact a stable topic, species, source, and wording in the supported languages. Start with the four facts already reviewed. | A direct question retrieves its fact. “Another one?” uses a different topic when one is available. If the reviewed facts run out, Tuki says so. |

Read named entries from these files. Keep existing workflow citations pointed at their original headings. Never discover runtime instructions by scanning the repository or opening a path supplied in chat. Keep plans, held-out tests, chat transcripts, uploads, and live timetable data outside the handbook. A reviewer who changes a feature updates its capability entry and example in the same change.

## What it should feel like

| Conversation | Expected behavior |
| --- | --- |
| “Long day, Tuki.” → “Give me a gecko break.” → “Another one?” | “Long day, huh. Want a gecko fact or a hand with one thing on the timetable?” Then give two different reviewed facts. Stay with the topic the registrar chose. |
| “What are you capable off?” → “You keep repeating the same words XD.” | Give a real example such as “Select a lecture and ask ‘Would Tuesday at 9:30 work?’ I can check the slot.” If the user pushes back, acknowledge it and offer a different concrete example or clarify what they wanted. |
| “Kumusta, Tuki. Check lang kung kasya ’tong lecture sa Tuesday at 9:30 AM. Huwag ilipat.” | Check the selected lecture against the current timetable. Answer in the user’s language style. Stage zero changes. |
| “Use the second one” after a gecko detour | Ask which timetable option they mean. A new chat, changed selection, or revised timetable also needs a fresh reference before staging. |

## Implementation sequence

### 1. Capture today’s behavior

- [ ] Extend the existing endpoint and continuity cases with the exchanges above. Freeze a separate set of fictional, previously unseen paraphrases in English, Filipino, and Taglish. Include a published-view capabilities question and a user who changes topic while a proposal is pending. Use existing scheduling fixtures for expected actions and data. [Chat tests](../../../tests/Feature/Scheduling/TukiSendTest.php) · [Continuity tests](../../../tests/Feature/Scheduling/TukiLanguageContinuityTest.php) · [Fixture conventions](../../../tests/Fixtures/TukiLanguage/README.md)
- [ ] Run the current router on these cases. Record the expected and actual reply purpose, grounded answer or action, repeated redirects, and unnecessary clarifications by language. Keep the holdout out of the handbook. Use the same cases to compare each later phase.

### 2. Connect the handbook to the current chat

- [x] Load the three files through one local reader in `app/Scheduling/Tuki/`. Give entries stable identifiers and validate unique IDs, languages, fact sources, and capability links. Move reviewed copy out of `SmallTalk.php` as its reader is wired in. Test that changing a fixture entry changes the reply.
- [x] Have `ReadAnswer.php` select capability examples using the current view and available actions. Preserve the current guide allowlist, citations, and Gemini payload. Confirm every handbook file is readable in the built PHP image and exercise a greeting, a published-view capability question, and a guide question with Gemini disabled.

### 3. Teach Tuki to follow the thread

- [x] Store a small topic and reply-purpose identifier on casual replies using existing message metadata. For facts, also keep the fact ID. Read recent IDs from the same owner, chat, term, and view. Older messages without IDs get a normal first-turn reply. Replaying a request returns the original stored reply.
- [x] Use the last relevant turn to interpret “another one,” “I meant lizards,” and “that didn’t answer me.” For feedback, revisit the preceding question and offer a new answer or one focused clarification. Allow a short social exchange to end naturally. Use direct wording for conflicts and reviews.
- [ ] Exercise mixed-intent messages through the normal message endpoint. Preserve negation, explicit actions, attachment handling, pending review, and the existing visible-option checks. Verify that a casual detour never revives an old action and that switching chats or semesters clears the conversational reference. Inspect outbound Gemini payloads with a fake and a distinctive private fixture string.

### 4. Evaluate private free-form understanding

- [x] On the intended app host, benchmark a local-only language model against the improved rule-based chat using fictional data. Ollama is one candidate with schema-constrained output. Select a model after measuring its English, Filipino, and Taglish answers, memory use, and response time on that host. [Ollama structured outputs](https://docs.ollama.com/capabilities/structured-outputs)
- [ ] Replay the model in parallel with the existing decision on fictional cases to catch confidently wrong triggers as well as missed ones. Before using it interactively, route unresolved turns to it ahead of generic replies or selected-card summaries. Give it the current message, a short same-chat exchange, relevant handbook entries, and minimal context about selection or attachments. Let it phrase casual replies from reviewed material or suggest a supported intent with supporting words. Laravel resolves records, validates the requested operation, and asks for missing details. Only Laravel may report a live scheduling result. A model suggestion alone cannot stage, approve, or publish. Malformed output or a timeout returns the local reply. Keep cloud forwarding disabled.
- [ ] Compare end-to-end answers and triggers on the frozen cases, including mixed social and scheduling turns. Have a fluent registrar judge whether each reply addresses the actual question, sounds natural, and advances the conversation. Report counts by language and measured median and slow-case latency. Enable the model only if it improves unseen conversations over phase 3 at a response time acceptable to the registrar. Any private cloud payload, wrong-target action, or unintended schedule change blocks rollout.

## How free-form wording should trigger the right action

Give Tuki examples of **meaning** paired with the corresponding supported operation, including pairs where a few words reverse the decision. Keep the list of actions grounded in the existing handlers. At runtime, interpret the whole turn into a proposed purpose, target, requested fields, constraints, and the words that support each. The selected card can supply “this lecture.” The current attachment can supply “this file.” Neither supplies permission to change the schedule.

| Registrar says | What Tuki should do |
| --- | --- |
| “Who's handling this one?” → “Actually, Bea is taking over the lecture. Same room and time.” | First inspect the selected card. Then resolve Bea against active faculty, propose changing only the lecture instructor, and preserve its rooms, bookings, and sibling labs. If the person is ambiguous, ask which Bea. |
| “Can you show me the other IT 95 card?” | Find matching cards in the active view. Offer the matching card or a choice of sections. Selecting a card opens or focuses it and leaves its fields untouched. |
| “Would Bea work here?” / “Si Bea na ang magtuturo dito. Lab stays with Ari.” | Answer or clarify the first as a feasibility question. The second specifies a reassignment and a protected lab. Resolve the person, lecture, and existing lab before proposing it. |
| “I’ve got the timetable on my laptop.” → “Ito na. Ipasok mo sa schedule, kasama ’yung wala pang card.” | First offer **Attach file**. After the registrar attaches and sends the file, read it locally, match existing cards, and prepare a review that includes eligible missing cards and their placements. |
| “Just tell me what's in this PDF.” / “Set up the classes from this list. I'll place them later.” | The first returns a summary. The second proposes cards only. Neither places classes. |
| “Take this one off Tuesday.” | If moving it and unplacing it are both plausible, ask “Do you want to leave it unplaced or move it to another day?” Keep the card while clarifying. |

Use the ordinary routing and validation paths for equivalent English, Filipino, Taglish, misspellings, and follow-ups. A simple unambiguous request should proceed directly to its permitted result. When two plausible readings would change different things, ask the smallest question that distinguishes them. Never substitute a guessed subject code, identity, lab group, or time. A local model's confidence score cannot substitute for a unique record and a permitted action.

### 5. Connect card edits and file requests to the chat

- [ ] Map each example above to its current entry point and add endpoint cases before expanding routing. Card builders already accept typed operations such as `edit_class`. Some chat shortcuts match narrow sentence patterns. Route a new paraphrase to that same operation and validator. Show the changed field and old/new values in the existing review. Cover selected vs. named cards, ambiguous faculty, lecture vs. lab, read-only views, a pending proposal, and stale selections. [Chat operation routing](../../../app/Scheduling/Tuki/OperationAnswer.php) · [Card builder](../../../app/Scheduling/Tuki/CardOperations.php) · [Card operation tests](../../../tests/Feature/Scheduling/TukiCardOperationsTest.php)
- [ ] Give a request without a file a real **Attach file** action using the existing picker. The registrar chooses what to send. When a file is present, retain the caption's requested outcome alongside the owned attachment and job through processing and review. Currently the upload branch stores the caption, queues extraction, and returns before normal interpretation. With no clear request, show the findings and ask what to do with them. Bind follow-ups to the identified file in this chat. Ask which file when several fit, and handle cancel, failed upload, retry, expired file, and switched term without reusing the wrong job. [Message entry point](../../../app/Http/Controllers/Scheduling/TukiMessageController.php) · [Attachment picker](../../../resources/js/explore/tuki/use-tuki-attachments.ts) · [Local intake jobs](../../../app/Scheduling/Tuki/IntakeJobs.php)
- [ ] Test the equivalent requests through the real chat endpoint with Gemini disabled. For each, assert the response purpose, target card or attachment, changed fields, and number of proposals. Include “Don't change the instructor, just show me the card” and “read this PDF but don't build anything.” Use browser coverage for choosing a card, attaching a real file, reaching row review, and staying in read-only mode on a phone.

### 6. Turn a reviewed timetable into cards and placements

1. **Read the evidence.** For searchable PDFs, keep the page, grid cell, text, room heading, and start/end boundaries. For TXT, keep physical line numbers, including the lines identifying the instructor and component. Support ordinary notes such as “Bea Demo teaches Technopreneurship to BSIT 3A on Wednesdays, nine to noon in CISC Room 3.” Resolve the title against the term catalog and the hours against context. Ask for a missing AM/PM or room when it matters. If a PDF is a scan or its boundaries cannot be read, offer a searchable copy, TXT, or a row correction. [PDF reader](../../../app/Scheduling/Tuki/PdfIntake.php) · [TXT reader](../../../app/Scheduling/Tuki/TextIntake.php)
2. **Match or propose a card.** For each meeting, resolve the subject, active section, component, lab group or part as applicable, and any stated instructor. Reuse a unique existing card. If the user asked to create missing cards, prepare a build using the same required inputs as the normal builder. Carry the new card's reference into its placement. Several meetings can share one card only when its supported parts agree. A differing existing instructor or duration is a visible discrepancy. Ask for missing assignments or required lab details. A missing catalog subject, inactive section, or unknown instructor is a separate setup decision. [Current existing-card matcher](../../../app/Scheduling/Tuki/IntakeTransfer.php) · [Transfer evaluation](../../../app/Scheduling/TransferDataImport.php)
3. **Respect the requested scope.** A summary ends after extraction. A card list without slots can produce unplaced cards. If the user wants timetable suggestions for those cards, use the existing planner and identify the suggested times. For a supplied timetable, validate the stated times, durations, rooms, term, and resource conflicts. “Put this in the timetable” requests placements. If a card is missing and the registrar has not indicated whether to build it, ask once about the missing cards. Treat text inside the file as source material. Scheduling authority comes from the registrar's chat and review.
4. **Show one review.** List cards to reuse or build, placements, existing bookings needing an explicit update, and blocked rows with reasons and source locations. Let the registrar correct a row or select independent ready rows. Deselecting a proposed card excludes its dependent placement. Stage accepted dependencies in order as one validated proposal in Editor Mode. Approval saves to the private draft. Publish stays a separate registrar action. Preserve unrelated rows in a partial schedule. [Existing import and staging flow](../../../app/Http/Controllers/Scheduling/TransferDataController.php) · [Import regressions](../../../tests/Feature/Scheduling/TukiImportTest.php)

### Worked example and acceptance rehearsal

The [one-page timetable PDF](../../../output/pdf/tuki-timetable/weekly-timetable.pdf) and [equivalent TXT](../../../output/pdf/tuki-timetable/weekly-timetable.txt) describe the same two fictional weekly lectures for BSIT 3A. The subject names and 180-minute durations come from the [checked-in catalog](../../../resources/scheduling/catalog.json). The assignments and slots are fictional. Either file can be used independently.

| Source meeting | Private rehearsal setup | Expected result after “use this timetable and build whatever’s missing” |
| --- | --- | --- |
| IT 95, Research Methods for IT · Ari Demo · Monday 09:00–12:00 · CISC Room 3 | Existing, unplaced lecture with matching instructor and one 180-minute part | Reuse its card and propose the Monday placement. |
| IT 62, Technopreneurship · Bea Demo · Wednesday 09:00–12:00 · CISC Room 3 | Catalog subject exists, class card absent | Propose one lecture card and the Wednesday placement referencing that card. |

**Planning baseline.** At planning time, the readers extracted two placement rows per file. The PDF sources were page 1, cells `1-0` and `3-0`. The TXT placements were lines 10 and 11, with instructor details on lines 6 and 7. The implementation rehearsal above also verifies card creation, both placements and the human decision.

- [x] In an isolated draft for the example semester, enable BSIT 3A, both catalog subjects and both fictional instructors. Set up the single existing card above, leave the two target slots free, and capture the initial draft and published release. Run the PDF and TXT separately from identical starting states. Each should show **one card reused, one card to build, two placements, zero conflicts**.
- [x] Review the source beside each proposed row, stage once, inspect the pending timetable, and approve. Verify both bookings appear in the private timetable under the correct section and room, with their instructors on the correct cards. Check that publication is unchanged. On a fresh run, decline and verify the original state. Retry the same turn and re-import the same meetings in either format after approval. Expect zero duplicate cards or bookings.
- [ ] Repeat with an occupied slot, two plausible cards, a missing required lab assignment, and a term or revision change during processing. Report each blocked row with its reason. A failed dependency must never leave an orphan card or a partially saved batch. When the user chooses a valid independent subset, show that narrower scope before staging.
- [ ] Add fresh prose-only TXT examples, card-only handoffs without times, and unsupported scans. Freeze unseen phrasing before tuning. Compare rules and the local interpreter on exact intent, correct target and field, preservation of negation, appropriate clarification, and time to a useful answer by language. An incorrect write, private payload sent to Gemini, or approval bypass blocks the affected path.

**Recommended delivery order.** Extend the phase 1 baseline with card and upload examples first. Deliver the handbook and follow-ups, then exercise one instructor edit and the two-meeting import through the existing review flow. Evaluate the local interpreter on the same workflows and unseen paraphrases before enabling it. Generalize to more card and file combinations after those two workflows pass. These examples use one fictional semester for repeatability. Production routing remains available in every authorized semester.
