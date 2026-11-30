# Workspace Responsiveness Implementation Plan

> **For implementation:** Use `superpowers:executing-plans`. Use `superpowers:subagent-driven-development` if delegation is authorized. Check off each step after verification.

**Status** · Implemented in the local workspace. [Verification record](../../TASKS.md).

**Goal** · Load both timetables together for the selected term, reuse that data across the workspace, and give data-dependent panels and navigation controls clear loading and validation feedback. Add short transitions that make panel changes easier to follow.

**Architecture** · One workspace-owned, in-memory resource per term holds the published timetable. An authenticated workspace also has a separate editor snapshot for that term. Panels render local selections and derived views of these resources. A small version check detects changes from other sessions. Successful writes update or invalidate only the affected resources.

**Stack** · Laravel 13, Vue 3, TypeScript, native dialogs, CSS transitions, PHPUnit and Playwright.

## Baseline

- With a delayed fixture response on the running workspace, one initial Class Schedule load and three Class/Reserved switches sent four weekly timetable requests in order: `schedule`, `exam`, `schedule`, `exam`. Closing and reopening Weekly schedule sent zero additional requests in that run.
- While the first request was pending, selecting CISC Room 2 showed “No sample schedules for this term.” The public watcher in `Explore.vue` clears the entries on each mode change. `ScheduleOverlays.vue` has a class-specific empty branch ahead of its status message.
- The editor API already returns both modes together. Entering Editor Mode fetches that snapshot again and changing terms replaces the only saved draft snapshot in memory. Class Builder, Schedule Builder, card panels, and faculty requirements consume the editor data from the page. Publish review separately reloads on each open.

## Design decisions

### Loading and freshness

| Action | Expected behavior |
| --- | --- |
| First public term visit | Load term controls. Fetch one public snapshot containing both modes as soon as the selected public term is known. |
| First editor term visit | After registrar authorization and entry into Editor Mode, load one editor snapshot containing both modes, catalog, and lock state. |
| Switch schedule, room, venue, section, faculty, exam week, or open a regular panel | Reuse loaded data. Zero schedule requests attributable to the interaction. Preserve valid user selections, including exam week and filters. |
| Switch to a term already visited | Use its own cached snapshot immediately. A new term starts in its own loading state. Never render another term’s rows under the new term’s label. |
| Term stays open elsewhere | Once per 60 seconds while the document is visible, or on focus or visibility return after that interval, check version metadata for the active term. Coalesce simultaneous triggers. Fetch a full snapshot only when its version changes or the workspace has no snapshot for it. Reuse the existing term-list refresh around campus term rollover. |
| Local edit, lock, suspension, finalize, or clear | Take the committed editor snapshot from the response. Cross-term catalog commands invalidate cached later editor terms. Keep the published timetable pinned to its current release. |
| Publish | Use the returned term and release IDs to invalidate that public snapshot once. Refresh it immediately if it is visible, or on the next public view. A failed publish retains the previous release. |
| Reopen Publish | Reuse review only for the same term, session, working revision, and published release. If the version check is due, check before allowing confirmation. The server still validates the reviewed revision and clear operation’s release ID. |

- Keep public and registrar data in memory for the workspace lifetime. Evict private data, pending private responses, and unsaved private buffers on logout, session expiry, or account change. Ignore results from the previous session. The public view uses only publication data even when the registrar is signed in.
- Share in-flight reads by term, resource, and session where applicable. Navigation can leave a request warming its own term cache. A request for A may fill A’s cache and may not change what B displays. Late responses cannot replace a newer revision, known release, or write result.
- Reuse a ready saved snapshot while refreshing. If refresh fails, show “Couldn’t refresh. Showing the last loaded schedule.” with **Retry**. A cold failure shows “Couldn’t load the schedule.” with **Retry**. A successful response with no data can show an empty state. Public terms with no release say “No published schedule for this term.” Use equivalent panel-specific text in the editor.
- Give the term-list bootstrap its own loading and retry states. Keep the map usable while the selected term is being resolved. If the server says a term is no longer public, stop serving its cached public rows and refresh the term list. Treat an authorization failure as a session change, even if a private snapshot is present.
- A hidden tab stops periodic checks. Returning to an unchanged term uses its snapshot while the small check runs. An update from another tab appears on the next successful check or explicit retry. This proposes up to 60 seconds of latency while active and uses no realtime subscription.
- If an update arrives while the registrar has a pending edit, retain the edit and its original revision. Mark it stale and require explicit review before another save. Existing Schedule Builder changes remain staged until the registrar closes and saves the builder.

### Panel states and motion

- Weekly schedule, Faculty Loading Cards, Assessment Card Builder, both built-card lists, Faculty requirements, Schedule Builder, Class Builder, and Publish review keep their frame and heading while preparing. Use a static timetable or card placeholder as appropriate with a short status such as “Loading schedule…” or “Preparing cards…”. Keep panel dismissal and independent navigation usable. Apply the control-specific loading rules below.
- Loaded panels show their contents on the first frame of a reopen. A background refresh uses a quiet status in the header and keeps the content visible. Pending writes remain local to the button, card, or dialog operation. Keep pending cards readable, keep text equivalents for animation, and use one live announcement per operation.
- Reuse the workspace’s green palette and existing control positions. Start with a 160 ms entrance using opacity and up to 6 px of movement on desktops, and a 120 ms exit. Keep the mode toggle immediate. A cached data change needs at most a short content fade and no artificial loading delay. On phones use opacity only. For reduced motion, remove decorative transitions and moving indicators and preserve their status text.
- Preserve native dialog modality, keyboard order, Escape and focus restoration. Keep leaving or hidden panels out of keyboard navigation. Do not remount the map or timetable grid just to animate the mode toggle. Avoid layout-property animations, large animated filters, and animation during dragging, panning, or zooming.

### Top and bottom navigation loading

| Controls | Disable and show loading while |
| --- | --- |
| Top bar Class Schedule, Reserved Schedule, and Weekly schedule | The selected term's timetable has no usable snapshot and is preparing. Both modes become ready together from the shared snapshot. A panel already open, or opened by selecting a map room, can show its own loading state and be dismissed independently. |
| Top bar Faculty Loading Cards or Assessment Card Builder, and Loaded Faculty Cards or Built Assessment Card | Their editor snapshot or module is preparing. Apply the state only to controls available in the current mode and on the current viewport. |
| Bottom bar Faculty requirements, Schedule Builder, Class Builder, Finalize, and Publish | The editor data required by the action is preparing. Once it is ready, apply the existing permission, term, lock, and save guards. Review preparation inside Publish disables its confirmation actions. |
| Bottom bar Academic year and Semester | Term choices are still being fetched and no usable term list exists. Keep both selectors usable while a selected term's timetable loads so the user can change terms again. |
| Account and View Mode / Editor Mode entry | Their own session or access check is pending. Keep an available return to View Mode usable. About SchedFlow, floor selection, Fit Center, and the map remain usable during schedule requests. |

- Keep the controls in place. Dim and lightly blur the affected control face, with a crisp loading indicator and readable group status outside the blur. Use one status announcement per pending group. Keep the indicator static under reduced motion.
- Use native `disabled` on affected buttons and selects and guard their handlers. Mouse, touch, and keyboard activation must have no effect while blocked. A ready state restores eligibility immediately without shifting the controls or stealing focus.
- Apply the full loading treatment only when an action has no usable data or its own operation is pending. A background version check or refresh with a usable snapshot keeps its navigation responsive. On a cold failure, replace the blur and loading indicator with a readable error and an enabled **Retry**. Keep dependent actions disabled until retry succeeds.

### Validation and recovery

| Condition | Expected feedback and behavior |
| --- | --- |
| Required or invalid field | Put the reason next to the field and link it programmatically. On submit, focus the first invalid field or the error summary when it has no field target. Preserve all entered values. |
| Ineligible subject/section, missing required lab, or duplicate card | Use the existing catalog, placement, and eligibility rules. Explain the missing requirement and the action that resolves it. Show the reason beside disabled actions. A rejected class or assessment save leaves the draft intact. |
| Locked or conflicting placement | In Internal and External, identify the affected resource, the conflicting booking, date or weekday, time range and venue when known, and the next corrective action. Preserve the original booking after a rejected move. Keep Section and Faculty read-only. |
| Server `422` | Prefer the existing Laravel field errors where available. Show the server’s domain message near the originating action for locks, conflicts, and multi-card errors. Retain draft state and the last confirmed snapshot. |
| Server `409` | Explain that the term changed. Keep the draft, read the latest saved version once, and let the registrar review or explicitly discard the draft. A failed refresh still leaves the draft available while authorized. Never retry the mutation with a substituted revision. |
| Session expiry or network interruption | On `401`, clear private state and show “Your registrar session expired. Log in to continue.” On a timed-out or interrupted save, check the server before inviting another attempt. If the outcome is still uncertain, say so and keep the draft while authorized. |

Laravel stays authoritative for authorization, expected revisions, locks, assessment eligibility, lab requirements, and transaction integrity. Existing phone viewing limits, preview fixtures, room geometry, off-map schedules, and term isolation all apply. No schema migration, new frontend dependency, or persistence layer is planned. Use the existing Laravel connection. Keep schedule payloads and credentials out of the service worker and browser storage.

## Implementation tasks

### 1. Supply a bundled public read and a small term version response

**Files** · `routes/web.php`, `app/Http/Controllers/Scheduling/PublicScheduleController.php`, `app/Http/Controllers/Scheduling/EditorScheduleController.php`, `tests/Feature/Scheduling/PublicScheduleTest.php`, `tests/Feature/Scheduling/RegistrarAccessTest.php`.

- [ ] Extend the existing `GET /schedules/terms/{term}/weekly` with `mode=all`. Keep the existing `{ termId, releaseId, entries }` response, guest visibility, public projection, and default single-mode behavior. Include dated assessments and recurring classes from one immutable release. A `week` argument remains valid only with `mode=exam` and a Monday.
- [ ] Add `GET /schedules/terms/{term}/versions` returning `{ termId, registrar, publicAvailable, releaseId, editor? }`. For a registrar, `editor` is `{ revision, term }` with the existing term status. For guests, omit it entirely. Unavailable private terms are 404 for guests and have `publicAvailable: false, releaseId: null` for staff. A public term with no release has `publicAvailable: true, releaseId: null`. Keep the existing private, no-store middleware. Read release metadata without decoding bookings or building catalogs.
- [ ] Verify revision coverage for the draft, catalog, teaching dates, and faculty roster. The catalog mutation path and schedule seed already advance revisions. Where a supported writer does not, wire it to advance the affected revision. Carry date-driven term flags in `editor.term` because closure and finalization eligibility can change without a write. For the full editor read, verify the term revision again after assembling the snapshot. Retry the read once if it changed, and return a retryable unavailable response if it changes again. This prevents caching mixed data from a concurrent write.
- [ ] Add tests for mixed modes in one release, existing single-mode and week reads, zero release, changed release ID, current term flags, no-store, guest field exclusion, and private future term access. Assert that the public projection excludes draft-only fields in both modes. Verify the full editor read rejects a continually changing revision.
- [ ] Run `php artisan test tests/Feature/Scheduling/PublicScheduleTest.php tests/Feature/Scheduling/RegistrarAccessTest.php tests/Feature/Scheduling/TermCalendarTest.php`.

### 2. Give the workspace one owner for term reads

**Depends on** · Task 1.

**Files** · Create `resources/js/explore/use-workspace-schedules.ts` and `tests/browser/workspace-loading.spec.ts`. Modify `resources/js/pages/Explore.vue` and `resources/js/explore/schedule-workspace-api.ts`. Adapt the shared live fixture in `tests/browser/stage1-mode-access.spec.ts` to the bundled GET.

- [ ] Add a browser fixture with held responses. Assert one `weekly?mode=all` response on first public visit, zero extra full reads on repeated mode changes and panel reopens, and exactly one authorized editor snapshot for first entry. Start a request for term A, change to B, and resolve A last. Assert that B’s data stays visible and warm A can be revisited with no extra full read.
- [ ] Export `PublishedSchedule = { termId: string; releaseId: string | null; entries: PreviewEntry[] }`, `ScheduleVersions` matching Task 1, and a typed read state covering `idle`, `loading`, `ready`, `refreshing`, and `error`. Require data for ready and refreshing and allow a retained snapshot after refresh failure. Keep the request client responsible for transport.
- [ ] In `useWorkspaceSchedules`, key public and editor records by term ID and key private in-flight work by the current session generation. Expose `publishedState(termId)`, `editorState(termId)`, `ensurePublished(termId)`, `ensureEditor(termId)`, `acceptEditor(draft)`, `invalidatePublished(termId, releaseId)`, `invalidateLaterEditors(term)`, and `resetPrivate()`. Each read shares a promise for its resource. Use version and request-generation checks before applying results. Hook invalidation and write results into the existing page commands. Leave staged edits with the existing builder owner.
- [ ] Replace the public watcher keyed on timetable mode with one keyed on public term identity and visibility of the public workspace. Keep both modes in the snapshot and filter locally. Keep editor re-entry from refetching a warm draft. Route the mode-dependent form state by term and mode so mount changes do not discard valid unsaved input or retain another term’s selection. Existing close-save rules and viewport limits still govern editing.
- [ ] Run `npm run test:browser -- tests/browser/workspace-loading.spec.ts tests/browser/stage1-mode-access.spec.ts` after an asset build.

### 3. Revalidate versions and reuse Publish review

**Depends on** · Tasks 1 and 2.

**Files** · `resources/js/explore/use-workspace-schedules.ts`, `resources/js/pages/Explore.vue`, `resources/js/explore/TermPublishControl.vue`, `tests/browser/workspace-loading.spec.ts`, `tests/browser/stage1-mode-access.spec.ts`.

- [ ] Add browser cases for a same-version check, changes to the public release and editor revision independently, a failed metadata read, a previously cached later term after a catalog edit, and logout with a private response in flight. Use a controlled clock. Check that a pending local draft survives a newer remote revision and cannot silently overwrite it.
- [ ] Expose `revalidate(termId, { force? })` for focus, visibility return, the visible 60-second interval, and explicit retry. Read metadata once for the active term and coalesce triggers. Apply relevant term flags even when revisions are unchanged. Refresh just the active resource when its version changed. A term or session change also disqualifies results from an older metadata check. Test an unavailable term after rollover and an expired private session with a warm snapshot.
- [ ] Consume the full `{ termId, revision, releaseId, created }` publication response already supplied by Laravel. Track the current Publish review by `termId + session generation + revision + releaseId`; cache only an accepted review. Invalidate on a successful write, version change, publication or session change as applicable. On review error, offer retry and keep confirmation disabled until the review is valid. Cover failed and repeated publish.
- [ ] Run `npm run test:browser -- tests/browser/workspace-loading.spec.ts tests/browser/stage1-mode-access.spec.ts` and `php artisan test tests/Feature/Scheduling/PublicationTest.php`.

### 4. Show panel readiness and actionable validation

**Depends on** · Task 2 for readiness and Task 3 for stale-write and review recovery.

**Files** · Create `resources/js/explore/WorkspacePanelStatus.vue`. Modify `resources/js/pages/Explore.vue`, `resources/css/workspace.css`, `resources/js/explore/ScheduleOverlays.vue`, `resources/js/explore/ScheduleEditorDialog.vue`, `resources/js/explore/CardBuilderPanels.vue`, `resources/js/explore/ExamCardBuilder.vue`, `resources/js/explore/ExamPlannerPanels.vue`, `resources/js/explore/ClassBuilderDialog.vue`, `resources/js/explore/TermLockControl.vue`, `resources/js/explore/TermPublishControl.vue`, `resources/js/explore/WorkspaceInfo.vue`, `resources/js/explore/BuilderSavingOverlay.vue`, `resources/js/explore/RoomScheduleEditor.vue`, `resources/js/explore/class-schedule/ExternalScheduleEditor.vue`, and `resources/js/explore/schedule-workspace-api.ts`.

- [ ] Hold the term-list request and then the first snapshot. Exercise Weekly schedule in both modes, room selection, and all data-dependent editor launchers. Verify visible loading and a usable close action, no empty copy until success, and a retry after either read fails. Test that a failed refresh leaves cached rows visible. Use the shared Vue component for preparation, refresh, and read failure messages where those states apply. Explain blocked actions at the launcher when another guard, such as a closed term or active save, prevents opening.
- [ ] Bind the top and bottom navigation states to their term-list, timetable, editor, or session readiness in `Explore.vue`. Pass readiness into the existing term and account controls where they own their buttons. In `tests/browser/workspace-loading.spec.ts`, hold each response independently and assert the affected controls show loading, are disabled, and cannot activate or issue duplicate requests. Verify unrelated controls stay usable, retry works on failure, and a warm or successfully retried snapshot reenables its controls without a loading flash.
- [ ] Carry a read state and a retry action into `ScheduleOverlays`, replacing the independent text-only status. Remove the live Class Schedule branch that prints a prototype empty message while loading. Derive editor panel readiness in `Explore.vue` from the selected editor resource, including Faculty requirements. Gate actions while keeping available context visible. Preserve valid filters, selected exam weeks, and focus when background data changes.
- [ ] Extend `WorkspaceError` to carry Laravel’s optional `Record<string, string[]>` field errors along with status and message. Attach field errors where controls correspond, fall back to a readable summary for domain errors, and reuse the existing conflict formatter and field rules. Keep independent status for reads, writes, and forms. Preserve entered values on `422`, keep the old block after an invalid placement, and route `409` or uncertain writes through the recovery rules above.
- [ ] Use the held-response suite and existing card, move, and reserved tests to exercise invalid pair, required lab, locked and conflicting placement in both scheduling scopes, failed refresh, and duplicate submission. Check field association, focus, one status announcement, recovery without re-entry, and no data from another term.
- [ ] Run `npm run test:browser -- tests/browser/workspace-loading.spec.ts tests/browser/class-builder.spec.ts tests/browser/exam-card-builder.spec.ts tests/browser/reserved-schedule.spec.ts tests/browser/schedule-moves.spec.ts tests/browser/external-schedule.spec.ts`.

### 5. Polish transitions and compare performance

**Depends on** · Task 4.

**Files** · `resources/css/workspace.css`, `resources/css/card-builder.css`, `resources/css/class-builder.css`, the panel owners from Task 4 that need transition hooks, `tests/browser/workspace-loading.spec.ts`, `docs/WORKSPACE-UI.md`, `docs/stage1/LOCAL-WORKSPACE.md`, and `docs/TASKS.md`.

- [ ] Implement the duration, motion, and reduced-motion behavior above using CSS and Vue’s existing transition primitives. Preserve layout and focus for dialogs that reopen quickly. Keep grid and map input responsive. Use existing saving styles where they keep content readable.
- [ ] Review desktop at 1440 × 900, supported touch tablet at 940 × 768, and 390 × 844 phone with portrait and landscape checks. Capture cold, cached, refresh, failure and pending states for panels and both navigation bars. Check fixed control positions, readable loading status, Escape, focus restoration, rapid toggles, keyboard and touch, and reduced motion.
- [ ] Compare the scripted baseline to the new request count. The same initial visit plus three warm mode toggles must produce one full request. Reopening warm panels or changing local filters must add zero. Same-version revalidation must add zero full reads. A new public release or editor revision must cause at most one full read for that changed snapshot. Record request count and payload bytes, plus render timing from repeated warm toggles. Use browser performance marks or a trace to find expensive derivations before changing mount or rendering strategy.
- [ ] Run `npm run lint`, `npm test`, `composer test`, and `npm run build`, then `npm run test:browser` with Vite stopped. Update the workflow and API notes with implemented behavior and record measured results, skipped checks, and any remaining risks in the delivery tracker.

## Review focus

- Task 2 covers an earlier term’s response arriving after the active term changes.
- Task 3 covers logout during a private fetch and a remote write while a local draft is open.
- Task 4 covers loading that looks empty, failed refresh with retained content, and an uncertain save.
- Task 5 covers keyboard, reduced motion, mobile view-only behavior, and zero additional reads during warm interactions.
