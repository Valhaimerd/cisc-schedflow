# Tuki personality and small talk implementation plan

> Approved and implemented on 3 December 2026. See the verification record below.

## Recommendation

Make Tuki a friendly, mildly geeky gecko who enjoys untangling timetables. Give him a distinct voice in greetings, thanks, and the occasional lizard fact. For scheduling conflicts, pending changes, and approvals, use direct language with precise record names and next actions.

The screenshot shows the same generic reply after “how does scheduling works?” and “Hello”. The first message needs an introductory scheduling guide. The second needs a social reply. Handle greetings and lizard facts in Laravel with reviewed text. They can respond quickly with the provider off, and the chat stays private. Gemini can continue explaining reviewed SchedFlow guide excerpts. [Current reply flow](../../../app/Scheduling/Tuki/ReadAnswer.php) · [Provider boundary](../../../app/Scheduling/Tuki/GuideProvider.php)

## Voice and limits

- Keep casual replies to one or two short sentences. Use occasional wordplay about schedules, grids, or lizards. The topic and reply length set the bounds for small talk, and the registrar can ask for another fact.
- Support standalone greetings, thanks, farewells, “How are you?”, and “Who are you?” in English, Filipino, and Taglish. Use the chat’s existing language preference when set. Otherwise use the recognized phrase or default to English when it is ambiguous.
- Start with four reviewed fact topics, such as climbing, tails, calls, and activity patterns. A specific supported question gets the relevant fact. A general request for a random lizard fact gets one from the pool. Each fact gets a source in the repository and wording that accounts for differences between species. The stored reply makes retries replay the same fact.
- Keep lizard discussion to short, general-interest facts. For unrelated topics, unsupported lizard questions, pet-care instructions, or veterinary advice, offer a brief redirect to a supported fact or a scheduling task. Use the same narrow scope across semesters and with Gemini disabled.
- Use the existing registrar-only chat and private history. Casual replies carry no scheduling command, confirmation, or proposal action. Keep chat text, schedule data, and files in Laravel. Gemini receives only approved SchedFlow guide headings and excerpts.

| Registrar says | Proposed response |
| --- | --- |
| `Hello!` | “Hi, I’m Tuki! Want a hand lining up your classes?” |
| `Kumusta, Tuki?` | “Ayos naman! May klase ka bang gustong ilagay sa iskedyul?” |
| `Thanks, Tuki` | “Anytime! May your time slots line up.” |
| `Give me a random lizard fact` | Share one reviewed fact from the local pool. |
| `How do geckos climb walls?` | Give the reviewed climbing fact in plain language. |
| `What’s the weather tomorrow?` | “I’m best at timetables and the occasional lizard fact. Want help with a class or room?” |
| `Hi, check whether this lecture fits on Tuesday at 9:30 AM` | Check the actual lecture and slot through the existing scheduling flow. |
| `how does scheduling works?` | Explain how to open Editor Mode, load or build cards, place them, review the private draft, and use Publish. Cite the scheduling overview. |

## Implementation plan

Use the existing Laravel 13 and PHP 8.4+ chat endpoint, private history, and Vue renderer. Keep the work in two reviewable changes. Use test-driven development when implementation is requested.

### 1. Add local small talk and preserve scheduling intent

**Files**

- Create `app/Scheduling/Tuki/SmallTalk.php` for local phrase matching, reply text, and the reviewed fact pool.
- Modify [TukiMessageController.php](../../../app/Http/Controllers/Scheduling/TukiMessageController.php) and [ReadAnswer.php](../../../app/Scheduling/Tuki/ReadAnswer.php) where requests are routed and replies composed.
- Add endpoint regressions to [TukiSendTest.php](../../../tests/Feature/Scheduling/TukiSendTest.php). Use [TukiLanguageContinuityTest.php](../../../tests/Feature/Scheduling/TukiLanguageContinuityTest.php) and [TukiProposalTest.php](../../../tests/Feature/Scheduling/TukiProposalTest.php) for the cases that require scheduling fixtures.

- [x] Add failing endpoint tests for `Hello`, `hELLo!!!`, `Kumusta, Tuki?`, `Thanks po`, `Who are you?`, a farewell, and both general and specific lizard questions. Assert the expected reply category and local source, zero provider token use, and zero Gemini calls with the provider configured. Include a chat with an explicit language preference. Check facts against the reviewed pool, and verify the same request ID returns the same stored reply.
- [x] Add failing routing tests for `Hi, plan this semester` and `Hi, don't move this lecture. Check whether Tuesday at 9:30 AM works.` The first queues one job through the existing draft flow. The second checks availability and stages zero proposals. A greeting sent with an attachment starts the existing file review. A casual turn during a pending proposal leaves its version fixed, and `use the second one` after a casual reply requires a fresh scheduling reference. Run the focused tests and confirm the missing behaviors fail for the expected reasons.
- [x] Implement `SmallTalk::reply(string $text, ?string $languagePreference): ?string` for standalone social phrases and recognizable lizard questions. Normalize case, spacing, and punctuation for matching. Use focused whole-message rules so terms such as `gecko` in a class title, or `hi` inside another word, leave scheduling requests to their existing handlers.
- [x] Implement `SmallTalk::stripLeadingGreeting(string $text): string`. Remove one punctuation- or line-delimited greeting only when a substantive message follows. Use the result for interpretation, including section and semester planning. Store the original text with `Conversations::begin`. Keep attachment processing first, and pass the full remaining request, including any negation, to scheduling validation.
- [x] In `ReadAnswer::compose`, let release and explicit operation handlers run first. Resolve standalone social and lizard replies before the broader language parser can read words such as `move` as a scheduling intent. Return social replies with the existing local response shape and zero provider usage. A social reply has no scheduling interpretation or selection metadata. An ordinal follow-up uses the existing immediate-reply check and asks for a fresh reference after a casual reply.
- [x] Use a friendly scope reminder for clearly unrelated questions and when the existing fallback has no matching record, guide, or action. Retain specific record and ambiguity messages wherever the scheduling handlers can produce them. Test a weather question with a selected card and a lookup for a class with a lizard-related name. In a social-only fixture, compare the draft, revision, release, and proposal before and after sending.
- [x] Run `php artisan test --compact --filter='TukiSendTest|TukiLanguageContinuityTest|TukiProposalTest|TukiAttachmentTest|TukiSemesterJobTest'`. Expect every focused case to pass, including provider-disabled use and idempotent replay.

### 2. Answer broad scheduling questions and verify the chat

**Files**

- Modify [ReadTools.php](../../../app/Scheduling/Tuki/ReadTools.php) and [the Stage 4 guide](../../stage4/README.md) to add the reviewed **How scheduling works** passage.
- Extend [TukiReadToolsTest.php](../../../tests/Feature/Scheduling/TukiReadToolsTest.php) and [TukiSendTest.php](../../../tests/Feature/Scheduling/TukiSendTest.php) for discovery and provider input. Use [tuki-chat.spec.ts](../../../tests/browser/tuki-chat.spec.ts) for rendering and history checks.

- [x] Add failing tests for `how does scheduling works?`, `How does scheduling work?`, and `I’m new to scheduling. Where do I start?`. Assert the same current guide citation and a usable local answer with the model disabled. When Gemini is configured, capture its payload and assert it contains only the reviewed guide heading and excerpt, even when a real card is selected.
- [x] Add the reviewed passage and route common topic phrasings to it through `ReadTools::findGuidance`. Describe the selected semester, Editor Mode, loaded class cards, placements, private draft, and Publish in their normal order. Exercise a specific availability request to confirm it still gets a timetable answer.
- [x] Run `composer test` and `npm run build`. With Vite stopped, run `npm run test:browser -- tests/browser/tuki-chat.spec.ts`. Expect the focused and full PHP suites, build, and chat browser cases to pass.
- [x] Walk through a provider-disabled chat on an editing-size desktop and a viewing-only phone. Reproduce the screenshot’s two prompts, ask for a lizard fact, reload History, then ask about a real fixture placement. Verify that keyboard send works, each reply appears once, and the scheduling task gets the expected result. Record the observed cases in the delivery tracker.

## Verification record

- The focused scheduling and chat run passed 111 tests and 1,345 assertions. The scheduling overview regressions passed three tests and 29 assertions. The full PHP suite passed 252 tests and 3,708 assertions.
- The production assets built successfully. All 34 Tuki browser checks passed on desktop and phone. The term-switch test docks the launcher before selecting the year because the default mobile position can overlap the picker.
- A separate Chromium walkthrough used the real Laravel chat endpoint with a disposable PostgreSQL database and Gemini disabled. The desktop used keyboard send and the phone used the Send button. Both replayed exactly one copy of each reply after reopening history and retrieved the correct class slot. [Delivery tracker](../../TASKS.md#stage-4-tuki-conversation--3-december-2026)
