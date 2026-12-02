# Workspace Theme and Floor Plan Implementation Plan

> **For implementation** · Use `superpowers:executing-plans`. Use delegation when authorized. Check off each step after verification.

**Status** · Implemented and verified locally with the revised charcoal palette.

**Goal** · Add a persistent Light and Dark switch and give both floor plans crisp outlines and translucent interiors inspired by the login preview.

**Architecture** · Set the theme once at the document root and resolve shared semantic CSS colors from that preference. Render theme-colored floor linework independently from the existing interactive room overlays.

**Stack** · Laravel Blade, Vue 3, TypeScript, CSS, the existing PNG floor references, and Playwright.

**Design** · [SchedFlow theme and floor plan design](../specs/2026-11-30-workspace-theme-and-map-design.md)

## Global constraints

- One icon-only switch in the bottom-left cluster immediately after **About SchedFlow**. It is available to guests and registrars at every supported viewing width.
- Persist appearance locally using the key `schedflow.theme` with values `light` and `dark`. An unset or invalid value follows the device preference.
- Keep both floor coordinate spaces at 1,536 × 1,024. Preserve the source PNGs, the room definitions in `lib/rooms.ts`, accessible room controls, and scheduler behavior.
- Keep the change within presentation and local preference. It requires no schedule API, authentication, database, or runtime dependency changes.

## Review focus

- Loading before Vue mounts can show the wrong theme on reload. Task 1 verifies the saved theme on the initial document.
- Adding the button may crowd the footer or hide a term control. Tasks 1 and 4 exercise narrow portrait, landscape, and tablet layouts.
- A mask can misalign doors or obscure room affordances. Task 2 checks both floors, visible stairs, and existing interaction and zoom behavior.
- Dark form controls and nested surfaces may inherit a light fill or unreadable text. Task 3 checks native controls, dialogs, statuses, and the Welcome and offline views.
- Changing theme during an open schedule or dirty editor can accidentally reset context. Tasks 2 and 4 verify a theme switch leaves the active context intact and sends no scheduling writes or extra reads.

## Task 1 · Shared theme and footer control

**Files** · Add `resources/css/theme.css`, `resources/js/theme.ts`, and `resources/js/explore/WorkspaceThemeToggle.vue`. Modify `resources/css/globals.css`, `resources/views/app.blade.php`, `resources/js/explore/WorkspaceInfo.vue`, `resources/js/explore/WorkspaceNavIcon.vue`, and `resources/css/workspace.css`. Add `tests/browser/workspace-theme.spec.ts`.

**Interface** · `Theme = "light" | "dark"`, `currentTheme(): Theme`, and `setTheme(theme: Theme): void` in `theme.ts`. Use `html[data-theme]` for an explicit choice. Use root `color-scheme` and the system media query for an unset choice. Components consume `--app-canvas`, `--app-surface`, `--app-raised`, `--app-text`, `--app-line`, and `--app-focus`.

- [x] Add a browser test that starts with system Dark and expects **Switch to light mode**. Flip the simulated device setting before any manual choice to confirm the icon follows it. Restore system Dark, activate the switch, and check the root preference, icon, and retained focus. Reload and navigate to Welcome then return to confirm Light persists against the device setting. Exercise denied storage and native keyboard activation. Verify the button follows **About SchedFlow** and the term selector remains reachable on a narrow phone.
- [x] Build assets and run `npm run test:browser -- tests/browser/workspace-theme.spec.ts -g "theme preference"`. Confirm the new assertions fail on the current workspace.
- [x] Read the saved value in Blade’s head before the app renders. Apply the matching `color-scheme` and update the existing `theme-color` meta value for the effective mode. Keep device-following behavior until an explicit choice. Let `setTheme` set the root attribute before attempting storage so a write failure still changes the visible theme. Reuse the existing footer button style and SVG icon component.
- [x] Rebuild and rerun the focused test. Verify the matching canvas color is already applied before Vue mounts when a preference was saved.

## Task 2 · Transparent linework on both floors

**Files** · Add `public/floor-plans/ground-floor-walls.png`, `public/floor-plans/second-floor-walls.png`, and `resources/js/explore/FloorPlanArt.vue`. Modify `resources/js/pages/Explore.vue`, `resources/js/explore/WorkspaceInfo.vue`, `resources/css/workspace.css`, and `public/floor-plans/README.md`. Extend `tests/browser/workspace-theme.spec.ts`. Use the existing viewport and room checks in `tests/browser/workspace.spec.ts`.

**Interface** · `FloorPlanArt.vue` takes `{ floor: 0 | 1 }` and emits no events. It renders a decorative SVG group inside the caller’s existing viewport. Its layers use the original image for a faint interior wash and a full-size wall mask tinted with `--map-wall`. Shared role colors include `--map-room-fill`, `--map-room-stroke`, and `--map-room-selected-stroke`.

- [x] Add a browser test covering the outline treatment on Ground and Second floor in both themes. Check the selected room keeps its accessible name, pressed state, open Weekly schedule, and map view box when the preference switches. Click and keyboard-select rooms on both floors, then click bare canvas to clear the selection.
- [x] Build and run the map-focused assertions in `workspace-theme.spec.ts`. Confirm the artwork and room-color assertions fail before the change.
- [x] Derive each mask from the checked-in image at its original size and alignment. Use the source alpha multiplied by an inverse-luminance ramp between 0.12 and 0.55 as the starting mask. Check the perimeter, door gaps, classroom walls, and stair treads against the original. Adjust mask thresholds only where rendered lines require it and record the final derivation in the floor plan notes. Keep the wash secondary and let the dots show through room and corridor interiors.
- [x] Render the decoration behind the existing SVG rooms and use a unique mask ID per instance. Keep the artwork pointer-transparent. Use distinct tokens for default, hover, selected, and keyboard focus states. Reuse the ground-floor artwork in the login brand panel with mint linework on forest green in Light and off-white linework on charcoal in Dark. Keep the gold accent in both themes. Rebuild and verify the map assertions and screenshots at fitted and zoomed views.

## Task 3 · Apply the palette across the app

**Files** · Modify `resources/css/theme.css`, `resources/css/workspace.css`, `resources/css/workspace-motion.css`, `resources/css/card-builder.css`, `resources/css/class-builder.css`, `resources/css/faculty-requirements.css`, `resources/css/schedule-overlays.css`, `resources/css/schedule-week-grid.css`, `resources/css/room-editor.css`, `resources/css/external-schedule.css`, `resources/css/premade-card-library.css`, and `resources/css/welcome.css`. Audit component-scoped styles in `resources/js/explore/WorkspaceInfo.vue`, `TermPublishControl.vue`, `TermLockControl.vue`, `WorkspacePanelStatus.vue`, `BuilderSavingOverlay.vue`, `ScheduleEditorDialog.vue`, `ScheduleScopeSwitch.vue`, `AssessmentWeekControls.vue`, `ClassProgramPicker.vue`, and `CardDetailsPreview.vue`. Update `public/offline.html` and `public/sw.js`. Extend `tests/browser/workspace-theme.spec.ts`.

- [x] Add a browser test for the Dark palette in the map, Weekly schedule, login form, Class Builder, schedule editor, Publish review, and Welcome. Use existing preview and registrar request fixtures for views that require them. Inspect panel/field colors and the timetable’s internal and external status colors. Exercise the offline reconnect page with a saved Dark preference using the existing service worker test flow.
- [x] Run the theme test on a built workspace before applying the full palette. Confirm a targeted assertion detects a light-only surface.
- [x] Replace visible hard-coded surface, text, outline, focus, status, and backdrop colors with semantic tokens. Check the inline and scoped styles, the Teleported catalog previews, and modal backdrops as well as panels. Preserve internal and external colors and keep the loading, removal, and saving states legible. Keep Welcome’s existing typography and motion. Give the offline fallback its own inline palette and a matching preference read so it works with the precached document. Bump the existing shell cache version when deploying the new fallback.
- [x] Rebuild and run the theme and offline checks. Review both themes using real entries, an empty week, invalid input, a loading panel, a blocked publish, and both internal and external booking colors.

## Task 4 · Final responsive and interaction pass

**Files** · Extend `tests/browser/workspace-theme.spec.ts`. Update `docs/WORKSPACE-UI.md` and `docs/TASKS.md` after verification.

- [x] Confirm the footer fits at desktop 1440 × 900, tablet 940 × 768, phone 390 × 844, and narrow phone 320 px. Check phone landscape, safe-area padding, keyboard focus, and view-only access. Verify high-contrast room labels, strokes, and focus rings in both themes and keep existing reduced-motion behavior.
- [x] With a scoped Weekly schedule open and then with a partially filled inline class or assessment card builder, switch themes using the footer. Confirm selections and form values persist. Compare network counts for the switch and confirm it issues no schedule fetch or write. Open the Schedule Builder and Class Builder modals after switching to confirm their controls match and their saved data is present.
- [x] Run `npm run lint`, `npm test`, and `npm run build`. With Vite stopped, run `npm run test:browser -- tests/browser/workspace-theme.spec.ts tests/browser/workspace.spec.ts tests/browser/workspace-motion.spec.ts tests/browser/class-schedule-viewing.spec.ts tests/browser/reserved-schedule.spec.ts tests/browser/stage1-mode-access.spec.ts`. Review screenshots for both floors and document observed results and any device limits.

## Verification

- The focused theme and Dark Publish review run passed 10 Chromium checks. Two editor checks were skipped on the phone profile. Screenshots covered both floors, Light and Dark, the desktop login, the 940 × 768 schedule editor, the phone workspace, and Welcome.
- The wider Chromium run passed 67 checks and skipped 43 by device. The 12 failures all reproduced on the pre-theme commit `1395d37` in the same workspace tests, including schedule fixtures and focus when narrowing an editor.
- Build, lint, the map geometry test, and all 17 PHP tests passed. The local Docker app returned HTTP 200 for the revised theme bundle and both floor masks.
