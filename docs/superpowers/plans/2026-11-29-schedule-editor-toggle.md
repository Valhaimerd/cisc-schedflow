# Internal and External Schedule Toggle Implementation Plan

> For agentic workers, use `superpowers:executing-plans` when implementation is requested. Use delegation only when authorized under `AGENTS.md`. Track progress with the checkboxes.

**Goal** — Open the room editor first and switch to External Schedule from the top of the same dialog in Class Schedule and Reserved Schedule.

**Architecture** — `Explore.vue` owns the selected term, schedule type, cards, placements, and lock. A single native dialog owns the Internal / External choice, the close lifecycle, and the last room and external entry selected during that opening. The existing editors supply the dialog contents and keep their respective placement rules.

**Tech stack** — Vue 3, TypeScript, native dialog, existing workspace CSS, and Playwright.

## Interaction

The footer now uses a single **Schedule Builder** button. See the [current workspace guide](../../WORKSPACE-UI.md#editor-preview). The checklist below records the original implementation.

- Keep the **Internal Schedule** and **External Schedule** footer shortcuts as direct entry points to their respective views. Use **Internal** as the default when opening from the map. Start at the selected room or the first room on the current floor when no room has been selected.
- Put two adjacent buttons labeled **Internal** and **External** at the top of the dialog. Use a named **Schedule scope** group and `aria-pressed` on the active button. Keep the buttons and close control in place when switching. Keep keyboard focus on the button used to switch.
- Internal shows the CISC room timetable and room picker. External shows the existing directory and off-site card library. Restore the last room or external entry when switching back during the same opening. If the external entry has disappeared, show the existing entry-selection state.
- Keep the academic year, semester, Class Schedule or Reserved Schedule selection, and term lock across the switch. Reserved Schedule shares its selected exam week between scopes. Scope switching remains available when the timetable is locked or read-only.
- Cancel active placement, drag, and move interactions when switching scopes. Closing uses the existing Escape, close button, and backdrop behavior and restores focus to the map room or footer button that opened the dialog.
- Keep editors on desktop and supported wide-screen tablets. Phones continue to use the viewing experience.

## Implementation sequence

### 1. Share the dialog and navigation

- [x] Extend `tests/browser/class-schedule-viewing.spec.ts` to check that each footer shortcut opens its view and that map clicks open Internal. Switch Internal → External → Internal, confirm the same dialog stays open, and check focus on the scope buttons and the launch control.
- [x] Add `resources/js/explore/ScheduleEditorDialog.vue`. Move native `showModal()`, close, and backdrop pointer handling to this component. Render the shared scope buttons and one active editor body. Keep the accessible dialog name `Room schedule editor` in Internal and `External Schedule` in External so assistive technology identifies the active workspace.
- [x] Make `RoomScheduleEditor.vue` and `class-schedule/ExternalScheduleEditor.vue` render inside the shared dialog. The existing layout classes stay on each body to preserve its scoped styles. Retain the single room title, date controls, and timetable navigation where applicable.
- [x] In `resources/js/pages/Explore.vue`, route the map clicks and both footer buttons into the shared shell with their starting view. Keep one stored launch element for focus restoration. Remove the obsolete second modal state and adapt `openFacultyCardBuilder` to close the shell when opening an external class card for editing.

### 2. Preserve scheduling context and verify both editors

- [x] Give the shell a room ID and an external entry key consisting of its `kind` and `id`. Bind these to the active editor body. Resolve the external key from its current directory so an edited or removed entry falls back to choosing an entry. Mount only the active body so temporary selection and drag state clears on scope changes.
- [x] Pass the page’s selected-term cards, placements, exam week, lock, and closed-term state to the active body. Keep the existing placement handlers, conflict checks, and card routing in their current owners.
- [x] Extend the browser cases for `reserved-schedule.spec.ts` and `external-schedule.spec.ts`. Check the retained room and external entry, the same dated week across both scopes, lock behavior, existing placements and conflicts, and a switch while a card is picked up. Verify the empty external directory and empty exam-week state using existing fixtures.
- [x] Check the shared toolbar at 1440 px and 900 px, including keyboard focus and the close control. Update `docs/WORKSPACE-UI.md` and verify lint, the production build, and the full Playwright suite.
