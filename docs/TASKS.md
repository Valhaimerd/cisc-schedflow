# Class Schedule frontend delivery tracker

The [frontend implementation plan](superpowers/plans/2026-11-28-class-scheduler-assistant-frontend.md) groups the first Class Schedule release into three frontend phases. The [workspace UI notes](WORKSPACE-UI.md) describe the existing room editor and the new walkthrough controls.

## Tuki launcher and panel review · 3 December 2026

The square launcher reveals a larger chat bubble. The simplified header puts History beside Minimize and doubles as the panel’s drag handle. Review covered desktop mouse and keyboard interaction, the dark theme at tablet width, and touch on a 320 px phone. Screenshot review tightened the title focus ring and moved the initial phone panel toward the side with more space. [Chat UI and motion](stage4/CHAT-UI-AND-MOTION.md)

The Tuki lifecycle regression delays the first conversation response, minimizes twice, and reopens after a completed job. That sequence dropped from 11 reads to four, all belonging to the initial load. The browser fixtures also cover a reply received while minimized, workspace version changes, and a term switch with an unfinished conversation read. [Playwright coverage](../tests/browser/tuki-chat.spec.ts)

The follow-up keeps the square launcher fixed and selected while Tuki is active. The panel opens with one click, and minimizing places the draggable bubble at the panel’s last position. The delayed-reply walkthrough checks that Enter clears the composer and scrolls the transcript to Thinking before the response arrives. [Chat UI and motion](stage4/CHAT-UI-AND-MOTION.md)

The open panel now hides the floating bubble. Motion covers the panel entrance and collapse, new outgoing messages, and the loading and Thinking indicators. The browser checks exercise the transition and the reduced-motion setting. [Playwright coverage](../tests/browser/tuki-chat.spec.ts)

## Tuki card edits and file rehearsal · 3 December 2026

English, Filipino and Taglish chat requests can propose an instructor change against the current card and roster. Searchable PDF and TXT each passed a rehearsal with one card reused, one built and both weekly meetings staged in a single proposal. Approval, decline, retries, duplicate imports and conflicting rows were exercised with an isolated draft. [Plan and model evaluation](superpowers/plans/2026-12-03-tuki-companion-context.md) · [Registrar instructions](stage4/README.md#review-scheduling-files)

## Stage 4 Tuki conversation · 3 December 2026

Tuki now gives local greetings and reviewed lizard facts and answers broad scheduling questions with a workspace guide. A provider-disabled Chromium rehearsal used disposable PostgreSQL and fixture sign-in. The desktop editor at 1440 × 900 and phone viewer at 390 × 844 preserved greetings, facts, and the scheduling overview across reload, then returned the expected fixture placement. The two chats saved 16 messages with zero provider tokens, scheduling writes, or proposals. [Personality and small talk plan](superpowers/plans/2026-12-03-tuki-personality-and-small-talk.md)

## Stage 4 release rehearsal · 3 December 2026

Disposable PostgreSQL and live Chromium verified that a registrar can recover and adjust a Tuki proposal, retry approval after an interruption, and release the approved draft with Publish. The local report records the builder-save slowdown under concurrent semester planning and the outstanding hosted Development and Gemini rehearsals. [Release verification and readiness](stage4/RELEASE-VERIFICATION.md)

## Stage 4 file intake and proposal review · 3 December 2026

Tuki can process PDF, TXT and CSV attachments through a recoverable local worker. Source evidence survives corrections in the shared Import / Export review and remains available in the proposal. The registrar selects rows, can make further adjustments in the ordinary builders, and decides the proposal. Approval commits the private draft and any transfer receipts. Publish remains the separate guest and faculty release. [Assignment evidence and next batch](stage4/DELIVERY-RECORD.md)

## Stage 3 workspace review · 1 December 2026

Guest and faculty printing and registrar import review now share the center panel. Desktop and phone review led to a single accessible file picker, narrower footer spacing and repeated-reference corrections that retain individual overrides. A class-and-quiz workbook was exercised through two real release revisions on disposable PostgreSQL. The official Development container served a published room timetable. See the [Stage 3 checks, screenshots and open acceptance items](stage3/VERIFICATION.md).

## Phase 1 — Coverage foundation

- [x] **0 — Design fixtures.** Added cases for section, faculty, venue, and managing-department coverage. The ready BSIT 1A PE meeting uses one identity across views.
- [x] **1 — CISC Coverage workspace.** Added the worklist and Room / Venue, Faculty, and Section views. The venue search groups the Tennis Yard under Other locations. Closing the workspace restores map context and keyboard focus.

## Phase 2 — Registrar assistant (deferred)

- [ ] **2 — Priority timetable review.** Review PDF and Excel results with source references, unresolved rows, venue holds, and source revisions.
- [ ] **3 — Class card review.** Review proposed assignments, projected faculty load, and unstaffed needs.
- [ ] **4 — Placement review.** Review occupied, waiting, and ready outcomes for PE at the Tennis Yard across the affected timetables.

The original demo screens were removed after review. The workflow and examples are retained in the [Schedule assistant design](superpowers/specs/2026-11-28-class-scheduler-assistant-design.md).

## Phase 3 — Public and faculty viewing

Reserved Schedule accepts any valid date in the confirmed semester, including times used by recurring classes. Each timetable checks its own bookings when placing and publishing. [Conflict and publication rules](stage1/FUNCTIONAL-SPEC.md#conflict-and-publication-rules)

**Finalize** now checks lecture and lab groups once any part is placed. The confirmation lists missing lecture and lab time and allows completely unused groups to stay as drafts. Browser checks covered lecture-only and lab-only placements, and the server test verified finalization with unused cards. [Term controls](WORKSPACE-UI.md#map-and-viewing-mode)

Stage 2 adds verified faculty sign-in, a published Faculty timetable, teaching preferences, and assessment requests with registrar review. The six pilot accounts are linked in Supabase Development. Verification covers release visibility by role, independent lab loads, private request handling, and responsive panel layouts. [Stage 2 local workspace](stage2/LOCAL-WORKSPACE.md)

Faculty feedback led to a compact teaching preferences form with typed ranges, floating search menus for sections and subjects, and removable selections. The form clears sections when their year is unchecked and the server validates the eight-section limit. [Teaching preferences](stage2/FUNCTIONAL-SPEC.md#class-schedule--teaching-preferences)

The faculty toolbar now has separate **Faculty Preferences** and **Assessment Request** controls. Faculty can open either from either timetable. The registrar’s Reserved Schedule **Faculty requirements** panel receives the submitted requests. [Faculty preferences and assessment requests](stage2/FUNCTIONAL-SPEC.md#faculty-preferences-and-assessment-requests)

The workspace now has a persistent sun/moon control beside **About SchedFlow**. The map uses translucent floor fills and separate wall masks. Dark mode uses charcoal surfaces and off-white walls. Verified on desktop, tablet, and phone, including both floors, the offline page, and retained room and draft state. The wider browser run reproduced 12 existing failures on the pre-theme commit. [Theme and map verification](superpowers/plans/2026-11-30-workspace-theme-and-map.md#verification)

The registrar’s **Review and publish** dialog now shows release readiness, server blockers, public additions and removals, before-and-after booking comparisons, and unplaced cards that stay private. Desktop and supported tablet review covered validation after a rejected publish, a refreshed stale revision, and the separate clear-edits confirmation. [Registrar review and approval](stage1/LOCAL-WORKSPACE.md#registrar-review-and-approval)

The [shared prototype schedule data plan](superpowers/plans/2026-11-29-shared-prototype-schedule-data.md) is implemented. First semester, AY 2026–2027 uses one fictional set of class and assessment cards, placements, load targets, and assessment requests. Weekly schedule and Schedule Builder share placements. Faculty requirements use the same cards as their respective builder lists.

The [workspace responsiveness pass](superpowers/plans/2026-11-30-workspace-responsiveness.md) shares the two published modes in one term read and keeps the registrar draft separate. In the same initial-load and three-switch scenario, timetable reads fell from four to one. The bundled response was 350 bytes in the two-entry fixture, and warm switches took 44–58 ms from the scripted click to the expected row in that run. Held-response checks exercise disabled navigation, cross-term responses, same-version probes, retained data during refresh failures, and retry. The loading states were reviewed at 1440 × 900 and 940 × 768, and on a phone in portrait and landscape.

The focused workspace-loading and registrar browser suites passed 22 checks with 12 viewport-specific skips. The PHP suite passed 17 tests. Lint, the Node test, and the build passed. The wider browser run reported failures in legacy sample timetable assertions and some dialog checks. The registrar dialog cases passed in the focused run against the rebuilt assets.

The [multi-program Class Builder plan](superpowers/plans/2026-11-29-multi-program-class-builder.md) is implemented in the in-memory preview. The catalog includes 114 BSIT and 17 CISC service rows. Both card builders use term-scoped offerings, and linked labs inherit the parent subject’s eligibility. Retirement keeps saved records. Class and assessment placements check shared resources, with dated class suspensions, and manual finalization blocks unplaced required labs. Catalog entries with unresolved evidence, including the ROTC I booking code and unconfirmed track assignments, remain references.

Verification passed ESLint, the Node test, the Laravel feature suite, and the type-checked production build. Playwright passed 90 checks with 68 device-specific skips. The Class Builder layout was inspected at 1440 × 900 and 940 × 820 with touch emulation. Phone portrait and landscape viewing checks passed in Playwright.

The Class Builder Sections panel now uses equal-height BSIT and Other programs areas with compact year rows. The local Docker preview was checked at 1440 × 900, 940 × 820, and 900 × 600. All four default BSIT years fit without scrolling on the first two viewports. The shorter touch viewport scrolls each area independently. The Class Builder and academic term browser checks passed after the layout adjustment.

The Sections header shows only its title. The local preview verified the header and the em dash for empty student counts at 1440 × 900 and 900 × 650.

The Class Builder panels start at the top of the dialog and share Schedule Builder’s floating close button. Keyboard dismissal, touch dismissal, and focus restoration were verified on the local Docker preview at 1440 × 900 and 900 × 768.

Add program opens a centered modal over a dimmed, blurred Class Builder. The local Docker preview confirmed keyboard and touch dismissal and focus restoration at 1440 × 900 and 900 × 650. The browser regression covers duplicate codes and selecting a successfully added program.

The Class Builder launcher is available only in Class Schedule editor mode. The local preview verified switching between schedules on desktop and touch tablet, opening the assessment tools in Reserved Schedule, and viewing-only access on phone.

Faculty Loading Cards and Assessment Card Builder now show the catalog source filter beside search on every tab. The local preview verified the shared row and combined search and source filtering at 1440 × 900 and 900 × 768 with touch emulation.

Loaded Faculty Cards and Built Assessment Card use **Custom cards** for the status filter that finds cards with manually entered details. The label was verified in both panels on the local preview.

Faculty Loading Cards and Assessment Card Builder show green **BSIT** cards and blue **Other** cards in the Subject and Section catalogs. The browser checks verified the rendered colors with both source filters. The local preview was inspected at 1440 × 900 and 940 × 900 with touch emulation.

For split cards, **Locate** is a dropdown in the built-card footer. Choosing a placed part opens and focuses its booking. The focused browser checks covered separate rooms, repeat selection, and the single-placement assessment button. The local preview also verified keyboard selection and same-row alignment.

The workspace login opens a centered dialog with the SchedFlow wordmark and CISC ground-floor plan beside the form. On phones the artwork fits into a compact header. Browser review covered desktop, tablet, and phone layouts in portrait and landscape, along with password visibility, pending and rejected submissions, guest preview dismissal, and focus restoration. The browser suite also exercised the registrar sign-in and sign-out flow with fixture responses.

The updated SchedFlow wordmark appears in the login dialog, and the matching symbol precedes **Log in** on the map and in the dialog heading. The local preview was checked at 1440, 390, and 320 pixels wide.

Class Builder now saves valid section edits on dismissal. Its subject editor records a name, code, units, and an optional lab for exactly 3 units. New subjects are available to both card builders for active sections. The browser checks cover mixed instructor assignments for custom classes, assessment authoring, retained curriculum eligibility, and protection for sections with bookings. The simplified form and dismissal were reviewed in the Docker preview at 1440 × 900 and 940 × 820.

The Class Builder program picker searches program codes and names as the registrar types. Selecting a subject card opens it in the editor. Keyboard selection, touch selection, and card activation were verified in the Docker preview at 1440 × 900 and 900 × 650.

The Class Builder subject library shows documented courses and user-created subjects, with the source placeholders hidden. The editor and library split the available height equally. Cancel returns to creation, and Delete removes unused custom subjects from the selected term forward. Browser checks verified term boundaries and protection for linked cards and bookings. Keyboard and touch deletion and the equal split were verified in the Docker preview at 1440 × 900 and 900 × 650.

Class Builder displays the Has lab checkbox for catalog and custom subjects. The local Docker preview verified the read-only checked state for ABM83 and the editable state for 3-unit custom subjects at 1440 × 900 and 900 × 650.

Current CISC service subjects appear in the Internal subject catalog in Faculty Loading Cards. The registrar chooses an active section in the documented program and year when adding a class. Browser checks built ABM83 and ABM83A for BSAM 4B and verified that ESC33 accepts BSEE 2C. Class Builder subject cards now show catalog details without section eligibility text. Desktop and touch walkthroughs were verified at 1440 × 900 and 940 × 768.

The November 29, 2026 verification passed lint, the Node and Laravel tests, and the production build. Playwright passed 74 checks with 52 device-specific skips. The rebuilt local Docker preview was verified on desktop, a 900 px tablet, and phone portrait and landscape.

The Class Schedule catalog now uses documented BSIT and current CISC service subject codes. Class Builder shows non-IT BSIT subjects and registrar-created subjects. Faculty Loading Cards lists the selected partner sections in their documented years. A fresh workspace starts without class cards or placements. The catalog, partner years, and empty schedule were checked on the Docker preview at 1440 × 900 and 940 × 768 with touch emulation.

Focused verification passed 18 desktop and four phone browser checks, including linked labs, external placement, and the assessment request checklist. The broader desktop run still needs scenario setup for tests that depend on the retired class fixtures.

Faculty Loading Cards now colors external subjects and partner sections blue and CISC-owned subjects green. The Class Builder program picker matches all 22 service program codes. It seeds example sections in the 19 programs with documented years. Verified that saving BSACCY 2A in Class Builder updates Faculty Loading Cards alongside BSACCY 1A at 1440 × 900 and 940 × 768. All 22 focused Playwright checks passed.

First semester, AY 2026–2027 now loads seven catalog-backed class assignments and five linked lab cards. Their instructors and times are fictional. The same cards and bookings feed Loaded Faculty Cards, the internal and external schedule editors, and the guest Weekly schedule. Verified all 12 placed cards on desktop and touch tablet, including PE 31 under BSIT 1A and ESC31 under Jamie Lim in External Schedule.

Reserved Schedule now derives its subject and section choices from fully placed class cards with rostered instructors in the selected term. Subjects are listed once and either choice narrows the other. The old assessment cards, placements, and faculty requests were cleared from the live preview. Eight replacements from eligible pairs are placed in the week of November 30, 2026. [Reserved Schedule eligibility plan](superpowers/plans/2026-11-30-reserved-class-eligibility.md)

- [x] **5 — Guest viewing.** The weekly overlay opens as Guest with Room / Venue and Section choices. Personal faculty timetables remain in the [viewing and access design](CLASS-SCHEDULE-VIEWING.md).
- [x] **6 — Click-through review.** Verified the registrar flow on desktop and at 900 × 768, including keyboard focus and map context. Verified guest and faculty viewing, including scrolling to a class and opening details, with the iPhone 13 Chromium profile.

The November 28, 2026 verification passed lint, the Node test, and the production build. Playwright passed 33 checks and skipped 13 checks outside their target device profile. The local Docker preview was rebuilt and verified. Vite reported its existing warning for the Manrope font URL, which returned HTTP 200 from the preview.

Live imports, AI calls, accounts, and persistence remain in later work.

## External Schedule follow-up

The desktop **External Schedule** editor replaces the original CISC Coverage entry. It offers section, faculty, and room paths, conditional card fields, room-only holds, split controls, and timed placement using the same in-memory timetable as the standard room editor. [External Schedule frontend plan](superpowers/plans/2026-11-28-external-schedule.md)

Verified on November 28, 2026 with lint, the Node test, the production build, and Playwright. Playwright passed 36 checks with 16 device-specific skips. The rebuilt local Docker preview showed the amber overlap in the standard editor and the three-column External Schedule at desktop and 900 px tablet widths.

After the assistant demo was removed, lint, the Node test, and the production build passed again. Playwright passed 35 checks with 15 device-specific skips, including a check for the manual editor with the assistant entry removed.

The External Schedule sidebar now uses a term-specific shortlist with a type dropdown, search, and an entry picker. Verified that removing a card preserves its bookings and that shortlist changes survive reopening the editor. Lint, the Node test, and the production build passed. Playwright passed 36 checks with 16 device-specific skips. The rebuilt Docker preview was checked at desktop and 900 px tablet widths.

External card placement now uses the timetable directly. Verified blocked instructor, venue, and section overlaps, adjacent slots, drag-and-drop, and keyboard placement. Lint, the Node test, and the production build passed. Playwright passed 37 checks with 17 device-specific skips. The rebuilt local preview showed blocked drag feedback at desktop width and accepted direct slot selection at 900 px.

The regular room editor also places cards directly on the timetable. Premade cards can be filtered by placement status beside the search field. Browser verification covered the partly placed filter, conflict retries, and keyboard placement. The rebuilt preview was checked on desktop and at 900 px. Lint and build passed, and Playwright passed 37 checks with 17 device-specific skips.

The room editor puts the location dropdown beside room search. The faculty and section timetables open from Card details. The standalone professor and section filters were removed from the room header. Verified the Class and Reserved room editors in the local preview at 1440 px and 940 px. Playwright passed 59 checks with 39 device-specific skips.

Both schedule types now switch between **Internal** and **External** within one dialog. The layouts and footer shortcuts are available, and the editor restores the room and external entry when switching back. Verified keyboard focus, the toolbar at 1440 px and 900 px, shared exam weeks and locks, and conflicts across both views. Playwright passed 59 checks with 39 device-specific skips. [Schedule editor toggle plan](superpowers/plans/2026-11-29-schedule-editor-toggle.md)

The shared editor also opens **Section** and **Faculty** timetables in Class and Reserved Schedule. The left directory selects the timetable and scopes the premade cards. The right panel filters to booked CISC rooms or off-site bookings and keeps Card details below the filters. Faculty assessment timetables include proctoring assignments. [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

Internal premade cards now offer **Manually built** alongside the placement filters. Typed details retain their source when a card is edited or placed. External uses the Internal desktop column widths. The four scope buttons sit beside the timetable title, with the lock at the upper right. Playwright passed 62 checks with 42 device-specific skips. [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

**Lock external sources** now protects manually built cards and external bookings for the selected term while regular internal cards remain schedulable. Verified independent lock states, blocked swaps, and the shared header at 1440 px and 900 px. Playwright passed 63 checks with 43 device-specific skips. [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

Class and Reserved Schedule use blue for external, partner, and manually built cards and timetable blocks. Fully CISC cards and blocks use green. [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

**Section** and **Faculty** now open read-only timetables in both schedule types. Use **Internal** or **External** for changes. [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

**Lock external sources** now also prevents movement of blue partner bookings in CISC rooms. Playwright verified that ENG 201 stays in its slot during drag and keyboard attempts and can move after unlocking. The browser suite passed 64 checks with 44 device-specific skips. [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

In View Mode, selecting a room opens **Weekly schedule** in both schedule types. Verified the room shortcut in the local preview at desktop, tablet, and phone widths. [Workspace UI notes](WORKSPACE-UI.md#map-and-viewing-mode)

The floor picker and cross-floor venue selections preserve the map's pan and zoom. Playwright verified mouse and touch gestures, floor switching, and the **Fit Center** reset. [Workspace UI notes](WORKSPACE-UI.md#map-and-viewing-mode)

The map footer offers **Log in** for faculty and registrar accounts and places **About SchedFlow** beside it. The controls match the navigation height. Log in shows a preview notice. The map opens at `/`, and About opens the welcome page at `/welcome`. [Workspace UI notes](WORKSPACE-UI.md#map-and-viewing-mode)

Both timetable editors now share a term lock and let the registrar move, swap, and unplace editable bookings. Placed card pieces have dashed outlines. Playwright verified blocked swaps, successful swaps, keyboard moves, and the shared lock. On November 28, 2026, lint, the Node test, and the build passed. The browser suite passed 39 checks with 19 device-specific skips. The rebuilt local preview was checked at 1440 px, 940 px, and 900 px. [Schedule movement plan](superpowers/plans/2026-11-28-moving-schedule-blocks.md)

External Schedule now flags CISC subjects assigned to a CISC section and room, including classes taught by visiting instructors, and directs the registrar to the room editor. The local preview showed the flag at 1440 px and 900 px. The same class was successfully placed in the room editor. Lint, the Node test, and the build passed. Playwright passed 40 checks with 20 device-specific skips.

Scheduled placements now have a **Locate** action that focuses the booking in its room. External Schedule shows partner bookings, displays Booking details below the Custom card form, and supports editing with the shared schedule lock. The form clears after placing the last piece. Verified cross-room location, conflict checks against ordinary classes, and locked editing in the rebuilt preview at 1440 px and 900 px. Lint, the Node test, and the build passed. Playwright passed 40 checks with 20 device-specific skips.

The Class Schedule card builder now checks sample curricula and builds lectures with up to three separately schedulable lab groups. Verified both curriculum filters, targeted instructor drops, keyboard assignment, group editing, and parallel lab placement. The rebuilt preview was checked at 1440 px and 900 px. Lint, the Node test, and the build passed. Playwright passed 41 checks with 21 device-specific skips. [Lab card builder plan](superpowers/plans/2026-11-28-lab-card-builder.md)

Built cards and Premade cards now show each lab as its own card with a `Lab`, `Labx`, or `Laby` suffix. The room editor keeps labs whole. Verified the Computer Programming cards at 1440 px and 900 px. Playwright passed 41 checks, including lab split controls and existing lecture splitting.

Restored the 7:00 PM label below the final slot in the viewing calendar, room editor, and External Schedule. The rebuilt preview verified the label position and original grid dimensions in all three views. Playwright passed 42 checks with 22 device-specific skips.

Removed the Program filters from the Card builder and Built cards. Built cards now combines its search with Section, Subject, and Faculty filters. Verified combined filtering, lab groups, and the filter row at 1440 px and 900 px. Playwright passed 42 checks with 22 device-specific skips.

External Schedule now shows room-editor bookings alongside external bookings. Edits apply across the split card when a field changes, and removing a placement makes that piece available again. Clicking blank space clears the booking selection in both editors. Verified the recovery workflow in the local preview at 1440 px and 900 px. Playwright passed 44 checks with 24 device-specific skips.

Renamed the Class Schedule panel controls and headings to **Faculty Loading Cards** and **Loaded Faculty Cards**. [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

Faculty Loading Cards can now build external classes from catalog and typed details. Loaded cards populate the External Schedule sidebar by CISC section, instructor, or room. The right panel shows the matching premade cards, and all entries share their placements. Verified BSIT 1A at the Tennis Yard, partner use of CISC Laboratory 25, and keyboard placement at 1440 px and 900 px. [External faculty loading plan](superpowers/plans/2026-11-28-external-faculty-loading.md)

The next checkpoint is a review of the Class Schedule prototype with the registrar. The [production implementation plan](superpowers/plans/2026-11-28-class-scheduler-implementation.md) and [pilot record](CLASS-SCHEDULE-PILOT.md) remain deferred. [Reserved Schedule and exams](PRODUCT.md#prototype-boundaries) are follow-on work.

Design feedback on November 29, 2026 confirmed the current map workspace feels ready to carry forward as the production UI baseline. The production plan places GSAP motion, shareable timetables, and Playwright accessibility checks in the live workspace checkpoint, PhpSpreadsheet in Excel intake, and calendar export and placement suggestions in follow-on work. [Production workspace checkpoint](superpowers/plans/2026-11-28-class-scheduler-implementation.md#checkpoint-4--connect-the-map-to-persistent-cisc-drafts-and-publication)

Class Schedule now uses one Faculty Loading Cards builder with plain Faculty, Subject, and Section fields. Both editors open that builder, and every built card appears in **Loaded Faculty Cards**. The scheduling context supplies the room or venue. Catalog subjects retain their duration and custom cards default to one hour. Verified the unified authoring and keyboard placement at 1440 px and 900 px. Playwright passed 49 checks with 29 device-specific skips.

The Class Schedule builder now requires a mapped room when the entered faculty, subject, and section have no CISC match. The room anchors that card in External Schedule. External bookings are confirmed when placed, and the tentative status and confirmation action were removed. The rebuilt preview verified the conditional room selector and immediate confirmation at 1440 px and 900 px. Playwright passed 49 checks with 29 device-specific skips.

Typing a subject now opens a **Total time** selector with five choices from 1:00 to 3:00. Unplaced cards retain their selected total when reopened for editing. Verified the selector beside the conditional room chooser at 1440 px and 900 px, and verified that a 2:30 card occupies two and a half hours on the timetable. Playwright passed 49 checks with 29 device-specific skips.

Faculty Loading Cards flags non-CISC subjects assigned to CISC faculty. Selecting a CISC faculty member disables subject typing and prompts the registrar to add a catalog subject. Verified both Add and drag-and-drop selection, including the disabled field and restored typing at 1440 px and 900 px. Playwright passed 49 checks with 29 device-specific skips.

Faculty requirements credits one unit per lecture hour and one unit per three lab hours. The sample three-unit lecture and lab subjects now use a two-hour lecture and a three-hour lab for each group. The lab builder browser check verifies the credit for each assigned instructor and that removing the group clears the credit.

Class Schedule cards now default to Internal, which lets the registrar assign a CISC room and time together. An off-map venue follows its card into External Schedule. A class with no CISC faculty, subject, or section requires a specific mapped room. Verified the venue fields and keyboard room switching at 1440 px and 900 px. Browser coverage includes dragging between rooms, retaining the original booking after a blocked move, and preventing placements outside the card's venue.

Faculty Loading Cards applies the faculty and subject rule in both directions. Recognized CISC subjects require CISC faculty for the lecture and lab groups. The builder flags an incompatible name entered earlier and prompts the registrar to select faculty from the catalog.

The Class Schedule viewer now repeats by weekday for the selected term. Its heading names the active timetable, and class details show the weekday and time. Eight desktop and mobile browser checks verified the viewer, term switching, and the dated Reserved Schedule navigation.

Class card routing now follows the venue. Off-map cards supply the CISC faculty and section entries in External Schedule. Internal cards, including those fixed to a CISC room, are placed in the room editor. Verified both card libraries, fixed-room placement and removal, and conflicts across the shared timetable. Playwright passed 54 checks with 34 device-specific skips. [Workspace UI notes](WORKSPACE-UI.md#external-schedule)

The academic term controls include Midyear. View Mode shows current and earlier terms, while Editor Mode also shows future terms. Each term becomes read-only after its final month. The registrar can confirm an early lock during that month. Verified the three campus-time cutoffs, the confirmation flow, and the footer at 1440 px, 900 px, and 861 px. Early locks use page memory. [Academic term closing plan](superpowers/plans/2026-11-29-academic-term-closing.md)

Class Schedule and Reserved Schedule use one **Schedule Builder** button. It opens the Internal room view, with External available inside the editor. Map room clicks open **Weekly schedule** in both View Mode and Editor Mode. In Editor Mode, it shares the left slot with the active card builder. [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

Loaded Faculty Cards and Built Assessment Card show placement status on their tiles and filter by status. Built Assessment Card keeps subject search and uses the filter row for Section, Proctor, Type, and status. [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

Class Schedule and Reserved Schedule share compact title-only catalog rows and a built-card grid with a fixed status row. A 600 ms hover displays details beside each panel, including the loaded and built cards on the right. Double-click adds a catalog card, and a white background with a dashed outline marks its presence in the draft. Reviewed both builders at 1920 px with a mouse and at 900 px with touch. [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

Reviewed the rounded dropdowns in the term controls, card filters, Schedule Builder, and Class Builder. Browser checks covered keyboard selection and Escape in the desktop panels, and floor selection on a touch viewport.

The right-side tiles are square. They show the title at 14 px and the subject code, duration, and placement status at 13 px. The faculty member or proctor, section, and venue appear in the floating preview.

Both builder forms now use the assessment card’s field spacing and sizing. On narrow panels, fields stack and scroll above the action row. Reviewed both forms, typed class settings, and one to three lab groups at 1920, 1024, and 900 px. [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

**Class Builder** sets up BSIT sections, optional student counts, and reusable external subjects for the selected term. Both card builders use its catalog. Reviewed section sliders, subject creation, and modal sizing at 1920 × 1080 with a mouse and 900 × 768 with touch. The tool is hidden at 390 × 844. The browser scenario covers BSIT 1D at the Tennis Yard, updating its headcount without moving its booking, retirement, term switching, and protected sections. [Implementation plan](superpowers/plans/2026-11-29-class-builder.md) · [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

Both card panels offer **Locate** beside **Remove** for scheduled cards. The split-part picker lists the placed parts. Locate opens the selected booking in the Internal or External view of Schedule Builder. Assessments open to their booking week. [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

The builders flag duplicate subject and section combinations in the component catalog. With either component selected, matching options show **This card already exists** and cannot be added or dragged. Typed duplicates block saving. Assessments also match by type. [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

## Reserved Schedule design brief

The Reserved Schedule weekly viewer shares the Class Schedule header and its Room / Venue and Section controls. The active picker sits at the right of the toggle row. Reserved Schedule shows the week range beside the date controls. The selected timetable provides the default exam week, with the floor and term as date fallbacks. [Workspace UI notes](WORKSPACE-UI.md#map-and-viewing-mode)

The registrar plans exams, practicals, long quizzes, and room proctor assignments. Every activity links to an existing subject and section in the selected term, including minor subjects planned by partner departments. A subject can have several activities on separate dates across consecutive weeks. Project submission deadlines are deferred.

For the frontend walkthrough, show dated activities across two weeks, a partner exam marked as external, and a room session awaiting a proctor. Use the map and weekly grid for timed room sessions. Block placement when the room, section, or instructor is already booked at that time, including an external exam that takes place in another venue. The multi-week planner must compare actual dates and overlapping times. The proposed proctor assignment belongs to a room and time slot, with a check against simultaneous assignments in other rooms.

Confirm which regular classes still occupy rooms or affect section availability during exam weeks. Carry that decision into the conflict illustrations. Use fixtures and transient frontend state for the first design pass.

The initial Reserved Schedule preview included a confirmed off-site exam for BSIT 2B. The browser suite verified that a conflicting placement in an empty CISC room is blocked, that the conflict opens the section's timetable, and that a session can start when the external exam ends. On November 28, 2026, the build, lint, and Node test passed, along with 42 browser checks and 22 device-specific skips. The rebuilt preview was checked at 1440 px and 900 px.

The initial dated editor added **Assessment builder**, **Exam plan**, and **Add external exam**. The dated room grid supports placement and navigation across weeks. It checks external section commitments and overlapping room, instructor, and proctor assignments. A partner exam recorded after a local draft flags that draft for review. Drafts and bookings use the existing term's in-memory collections. [Reserved Schedule frontend plan](superpowers/plans/2026-11-28-reserved-schedule-frontend.md)

Verified on November 28, 2026. Lint, the Node test, and the production build passed. Playwright passed 44 checks with 24 device-specific skips. The rebuilt preview verified external intake, the visible save action, and dated Locate at 1440 px and 900 px.

**Assessment Card Builder** supports editing the bottom card directly and filling fields from separate Section, Subject, and Proctor catalogs. A blank or recognized CISC venue keeps the card internal, with its room assigned at placement. A typed off-map venue generates an External Schedule entry for the card’s section. **Built Assessment Card** lists only cards created in the current term. The panel uses search, Section, Subject, Proctor, and Assessment Type filters, and shared Remove and Edit controls. The room editor handles placements and continues to display the sample bookings. Venue and Duration share an equal-width row. Assessment dates are assigned on the timetable. The BSIT Section and Subject catalogs narrow each other using the section curriculum and known offerings.

Lint, the Node test, and the build passed. Playwright passed 46 checks with 26 device-specific skips. The rebuilt preview verified drag-and-drop assembly and saving at 1440 px and 900 px.

The earlier confirmed-time prototype supported editing and withdrawing official bookings. The current preview assigns external times through the dated grid and routes assessments by venue. The sample external exam still appears in the dated timetables and blocks overlapping placements. Faculty timetables reflect both instructor and proctor roles. [Reserved Schedule exam planner plan](superpowers/plans/2026-11-28-reserved-exam-planner.md)

The Reserved Schedule editors share a dated week and conflict checks. Internal cards are placed through the CISC room editor. External cards are placed through the section directory. [Dated assessment placement plan](superpowers/plans/2026-11-28-dated-assessment-placement.md)

The Reserved Schedule **Faculty requirements** panel shows sample requests as a checklist. Each matching saved Assessment Card checks off its type, subject, and section for the selected term. Sample faculty can have several assessment requests. Faculty account submissions remain planned.

Lint, the Node test, and the production build passed. Playwright passed 49 checks with 29 device-specific skips, including regular Class Schedule regressions. The rebuilt preview was checked at 1440 px and 900 px for keyboard placement, room and faculty views, and withdrawal. Both viewing modes opened at 390 px.
