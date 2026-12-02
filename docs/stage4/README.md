# Stage 4 · Tuki, the registrar’s scheduling assistant

**Current implementation** · Assignments 101–129 provide an opt-in registrar chat with reversible class, assessment, placement and catalog changes. Tuki can explain Publish, inspect records and check a slot in English, Filipino or Taglish. It can suggest a plan for a section or queue a semester search. The worker also processes private PDF, TXT and CSV files. Registrars can correct and select extracted rows in Import / Export and stage them for review. Approval saves a private draft, and Publish releases the timetable separately. [Delivery record](DELIVERY-RECORD.md) · [Local rehearsal and Development readiness](RELEASE-VERIFICATION.md)

### Running the registrar pilot

1. Use a local scheduling database with the Stage 1 foundation and subsequent scheduling migrations. Apply the Stage 4 [private chat](../../supabase/migrations/20261202000001_stage4_private_chats.sql), [proposal](../../supabase/migrations/20261202000002_stage4_tuki_proposals.sql), [attachment](../../supabase/migrations/20261202000003_stage4_tuki_attachments.sql), [intake job](../../supabase/migrations/20261202000004_stage4_tuki_intake_jobs.sql), [semester job](../../supabase/migrations/20261202162809_stage4_tuki_semester_jobs.sql) and [intake storage](../../supabase/migrations/20261202233033_tuki_hosted_intake.sql) migrations in order with the same private Laravel database role used by the scheduling service. Run `composer install` and `npm run build` or rebuild the application image. Start the [local worker](AI-AND-EVIDENCE.md#runtime-fit) for attachment processing and semester planning.
2. Set `SCHEDFLOW_SCHEDULING_ENABLED=true` and `SCHEDFLOW_TUKI_ENABLED=true` in the application environment. Compose reads overrides from `.env.docker`. Reload the application configuration and sign in as the registrar. Choose the term, open Tuki and ask **What does Publish do?** Change the selected card to inspect its current records. Switching terms opens that term’s chat history.
3. Set `TUKI_GEMINI_MODEL` and `GEMINI_API_KEY` in server settings to enable Gemini workflow guidance in every term. Tuki matches questions to reviewed guides locally. [Gemini](../../app/Scheduling/Tuki/GuideProvider.php) receives only headings and excerpts from those guides. Ask “What happens after I publish?” and open **Usage** to check measured tokens. Laravel handles schedule lookups, changes, planning, and file review. A multi-instance deployment needs a shared atomic Laravel cache for request locks. [Gemini project quotas](https://ai.google.dev/gemini-api/docs/rate-limits)
4. Confirm that the answer cites the correct view, then reopen History. Approve keeps changes in the private draft until the registrar publishes through the existing release workflow. Resolve active proposals before turning off `SCHEDFLOW_TUKI_ENABLED` so registrars can reach their decisions. Disabling the provider separately leaves local review available.

Tuki helps a registrar answer two different questions. “Where can I put this class?” returns options and explains trade-offs. “Put it in the first slot” opens a private, editable proposal on the map. The registrar can try a different slot in Schedule Builder and then accept the result or return to the draft they had before asking Tuki.

### How scheduling works

Choose the semester and open Editor Mode. Load or build the class cards, then place each part at an eligible time and venue. Review the private draft and resolve any conflicts. Use Publish to release the reviewed timetable to guests and faculty.

In Editor Mode, select a class and say “Bea is taking over the lecture. Same room and time.” Tuki resolves the instructor against this semester’s roster and shows the old and new names for review. “Would Bea work here?” checks the reassignment. You can also ask “Can you split this lecture into two 90-minute meetings?” or name the subject and section when assigning an instructor.

### Plan a timetable

Ask Tuki for timetable options for a section or say “Plan this semester” in Editor Mode. Tuki checks the loaded class cards against the selected semester’s schedules and keeps existing bookings fixed unless you name bookings it may move. Review the options and any parts that still need a slot before choosing one.

### Review a proposal

A Tuki proposal is a private set of suggested changes. Open Review to compare the original schedule, Tuki’s proposal, and any adjustments you made. Approve saves the reviewed changes to the private draft. Decline discards the proposal. Use Publish to release the saved timetable separately.

### Review scheduling files

The Docker app and worker share a private upload volume. The [on-demand Vercel worker](../stage3/VERCEL.md#enable-the-on-demand-tuki-worker) uses a private Supabase bucket for encrypted originals and starts when jobs are ready. Set `TUKI_WORKER_AVAILABLE` to match the deployment.

Attach a PDF, TXT, or CSV to a Tuki chat. Tuki queues Laravel processing and shows the results in Import / Export. Check the source evidence, correct ambiguous values, and select the rows to stage for proposal review.

To rehearse a timetable, attach either the [sample PDF](../../output/pdf/tuki-timetable/weekly-timetable.pdf) or [sample TXT](../../output/pdf/tuki-timetable/weekly-timetable.txt) and say “Put this on the timetable and build whatever is missing.” In the fictional rehearsal, BSIT 3A, both catalog subjects and both instructors exist in the selected semester. IT 95 already has an unplaced card. **Review rows** shows a new IT 62 card and two placements. Select the ready rows and stage the proposal. **Review** shows the candidate timetable, **Approve** saves it to the private draft, and **Publish** is a separate decision.

“Just read this PDF” shows a summary. “Set up the classes from this list. I’ll place them later” prepares unplaced cards. You can ask for a different outcome in the next message using the same file. Tuki asks which file when the reference is ambiguous. A missing instructor, ambiguous card, required lab details or scheduling conflict can block a row. Review shows the reason and source.

### Small talk and lizard facts

Say hello, ask what Tuki can do, thank him, or ask for a short lizard fact in English, Filipino, or Taglish. Tuki answers locally and uses the chat’s language preference. When two questions in a row are outside his scope, he offers specific scheduling tasks to try. A greeting followed by a scheduling question still uses the normal workspace flow. Small talk carries no proposal action.

The reviewed fact pool covers toe pads, tail regrowth, calls, and day or night activity. [Tokay gecko](https://www.nationalzoo.si.edu/animals/tokay-gecko) · [Leopard gecko](https://animals.sandiegozoo.org/animals/leopard-gecko) · [Madagascar giant day gecko](https://nationalzoo.si.edu/animals/madagascar-giant-day-gecko)

“Give me a gecko break” followed by “Another one?” uses different reviewed facts until all four have been shared. Tuki reads the [local handbook](../../resources/scheduling/tuki/) for voice, facts and examples appropriate to the current view.

**For a numbered implementation assignment, start at [Task.md](Task.md).** The directory maps 33 assignments to seven milestones and includes the [repeatable chat prompt](Task.md#repeatable-chat-prompt). The language milestone, 007, follows the read-only chat and precedes the first registrar-facing proposal. The [acceptance cases](ACCEPTANCE-CASES.md), [drift guards](DRIFT-GUARDS.md) and [delivery record](DELIVERY-RECORD.md) carry decisions and verified progress into the next chat.

| Read in order | What it decides |
| --- | --- |
| [Registrar workflow](REGISTRAR-WORKFLOW.md) | Floating chat, questions and actions, manual adjustments, review history, and suggested capabilities |
| [Chat UI and motion](CHAT-UI-AND-MOTION.md) | Panel layout, history, PDF/TXT/CSV attachments, token usage, approval controls and Tuki’s two SVG poses |
| [Changes and recovery](CHANGES-AND-RECOVERY.md) | Where pending work lives, how every write is accounted for, and what approval, decline and publication do |
| [Scheduling function catalog](FUNCTION-CATALOG.md) | Which functions Tuki can call, the arguments it can propose, and where to adapt the existing builders and import code |
| [Message understanding](MESSAGE-UNDERSTANDING.md) | Filipino, English and Taglish requests, typos, editable dictation transcripts, clarifications and evaluation |
| [AI, evidence and file intake](AI-AND-EVIDENCE.md) | Framework and provider recommendation, privacy, persistent context, placement suggestions and PDF/CSV review |
| [Build requirements and performance](BUILD-REQUIREMENTS-AND-PERFORMANCE.md) | What five comparable assistants demonstrate, which approaches fit Tuki, and how to measure correctness, speed and registrar effort |
| [Implementation and acceptance plan](IMPLEMENTATION-PLAN.md) | Ordered increments, integration points, regression scenarios and evidence required before enabling live writes |

### Approved recommendations

- Verify the exact timetable changes against the registrar’s words, give moves and swaps precise meanings, and show the smallest feasible alternatives when a request is blocked. Derive Review summaries from the actual bookings and turn recurring registrar corrections into fictional regression cases. [Request semantics](FUNCTION-CATALOG.md#how-a-request-determines-the-permitted-change) · [Semester review](REGISTRAR-WORKFLOW.md#what-a-semester-review-should-say) · [Evaluation procedure](BUILD-REQUIREMENTS-AND-PERFORMANCE.md#how-to-evaluate-and-choose-upgrades)

- Give the registrar **one pending Tuki proposal at a time**, across chats and semesters. Each proposal targets one semester. A whole semester can be one batch with one decision. Read-only help remains available throughout.
- Show the proposed timetable in the registrar’s existing builders. All subsequent scheduling edits made by that registrar in that semester join the proposal until **Approve** or **Decline**. **Review** shows every batch in that chat and identifies Tuki’s edits and the registrar’s adjustments separately.
- **Approve** saves the reviewed result into the private draft. **Decline** discards the entire pending batch. The existing **Publish** review remains the step that releases the timetable to guests and faculty.
- Use the **Laravel AI SDK** for Gemini workflow guidance. Keep schedule data, files, rules, and approvals in Laravel. [Laravel AI SDK](https://laravel.com/docs/13.x/ai-sdk) · [Gemini pricing](https://ai.google.dev/gemini-api/docs/pricing) · [Gemini data terms](https://ai.google.dev/gemini-api/terms)

### What already exists

The [registrar command handler](../../app/Http/Controllers/Scheduling/EditorScheduleController.php) validates editor actions against a term revision. [Publication](../../app/Scheduling/PublishTerm.php) maintains a separate release. [Stage 3](../stage3/FILE-CONTRACTS.md) already supports editable sheets, row review, approved updates and draft application. Tuki extends those workflows. The [earlier assistant study](../superpowers/specs/2026-11-28-class-scheduler-assistant-design.md) supplies useful fixtures for off-map teaching, incomplete evidence and faculty load. Its simulated screens are historical design examples.
