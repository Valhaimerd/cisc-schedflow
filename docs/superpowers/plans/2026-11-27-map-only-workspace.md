# Public Map Baseline Implementation Plan

> Local implementation and verification are complete. Hosted Supabase cleanup remains open until its target, scope, and backup are confirmed.

The React paths below describe the original map reset. The welcome page and explorer later moved to Vue. [Current architecture](../../ARCHITECTURE.md)

**Goal** Make `/explore` a public, full-width map with two floors and clickable rooms. Delete the superseded application code that the map and its supporting infrastructure no longer use, and clean up the retired Supabase setup.

**Architecture** Laravel serves the existing Inertia `Explore` page. The React workspace uses the existing room geometry in `lib/rooms.ts` and the two images in `public/floor-plans/`. Floor, selected room, and viewport are local UI state. The page renders independently of Supabase configuration or session state.

**Spec** The first two screenshots show the controls panel and selected-room inspector to remove. The third shows the canvas to keep. The owner confirmed a public map with no sign-in and requested cleanup of obsolete Supabase seeders, rules and roles.

## Map behavior

| Keep | Remove from the active experience |
| --- | --- |
| Ground floor and Second floor images, existing room names, IDs and geometry | Desktop sidebars, mobile filters/drawers and the room inspector or schedule sheet |
| Clickable SVG rooms, visible focus and the existing gold selection treatment | Date picker, search, room list, schedule details and booking-dependent colors or labels |
| Floor switcher in the map heading, pan, wheel or pinch zoom, zoom buttons and Fit building | Sign-in and account tools, registrar booking and publication tools, faculty assignments and administrator setup |

The map fills the workspace on desktop and mobile. Clicking or tapping an outlined room selects it on the canvas. Tab reaches room controls, Enter and Space select, and Escape or switching floors clears the selection. Selecting a room leaves the current camera position intact. Gray areas remain noninteractive. Keep the building title and illustrative-plan label. Use a consistent room fill when a room is unselected so the map does not imply availability.

## Constraints

- Preserve both floor images, room overlays, CSS interaction cues, and stable IDs `g1`–`g5` and `s1`–`s7`. Retain the map's current pan and zoom behavior and fit bounds.
- Preserve the welcome route, visual identity, and motion. Adjust its calls to action and product copy to match the public map. Keep Laravel middleware, PWA behavior, Docker preview, and health route.
- Retire the Laravel routes for scheduling, setup and accounts before applying the database cleanup. Preserve Auth accounts, real bookings, dependent records, and the integrity constraints that protect retained data. Preserve migration history and keep RLS enabled on retained tables.
- Work from the approved workspace state. Capture the current edits before deleting files so the previous implementation is recoverable. Use the existing React/SVG map.
- Keep application source needed by the map, its welcome page, Laravel/Inertia runtime, PWA, Docker preview, and their checks. Delete unreferenced scheduling, account, registrar, faculty, and academic setup code after checking its consumers.
- Release the route and UI changes together so the old workspace cannot fall back to demo schedules after the schedule props are removed.

## Review focus

- The map renders identically for anonymous visitors and visitors with an old session, even when Supabase is configured or unreachable.
- Legacy bookmarks still open the map. Old Laravel action URLs have no active mutation handler.
- Retired feature implementations and their unused imports, styles, configuration, and test fixtures are removed from the application. The remaining code still builds and the map runs.
- Fresh and upgraded databases stop provisioning legacy roles and loading retired seeds. Anonymous and authenticated clients, including accounts that previously held application roles, lose access through retired scheduling tables, views and RPCs.
- Touch, pointer and keyboard users can select each floor's rooms, including the Conference Room and Training Room, with a visible focus/selection state.
- Switching floors or selecting a room does not introduce a schedule panel, steal focus, or block map controls at narrow widths.
- The welcome page and Docker preview lead directly to the active map without showing an obsolete sign-in path or advertising unavailable workflows.

## 1. Specify and implement the public route contract

**Files** `routes/web.php`, `app/Http/Controllers/ExploreController.php`, `tests/Feature/MapBaselineTest.php`.

- [x] Add or update HTTP tests for `GET /explore` with Supabase configured and an existing Supabase session. Assert an Inertia `Explore` response without account, profile, assignments, schedules, or staff props and without outbound requests. Also verify the unconfigured path.
- [x] Test that `/staff` redirects to `/explore`, that old `?signin=1` and `?date=...` bookmarks open the same map, and that retired action URLs return 404. Run the focused tests and observe that the current app still exposes the old contract.
- [x] Make `ExploreController` render the existing Inertia page without resolving the user or querying schedules. Clear old encrypted Inertia page history on map entry using the existing clear-history mechanism. Keep the existing no-store response behavior.
- [x] Retire `/actions/login`, `/actions/logout`, `/actions/account/{profile,password}`, `/actions/bookings/{save,publish}` and `/actions/setup/{operation}` by removing their route registrations. Redirect `/staff` to the public map. Preserve `/`, `/welcome` and `/up`.
- [x] Replace active HTTP assertions that relied on retired endpoints with the new route contract checks. Run `composer test` and confirm the new contract passes.

## 2. Simplify the layout around the existing map

**Files** `resources/js/explore/workspace.tsx`, `resources/css/workspace.css`, `resources/js/app.tsx` if an import becomes unused, and `tests/browser/workspace.spec.ts`.

- [x] Adapt the existing Playwright cases to check that selecting a room only changes the SVG selection state and leaves the canvas full-width. Cover `g5` with click, Enter, and Space, and `s7` after switching floors. Verify Escape clears selection and visible keyboard focus stays on the room.
- [x] Replace the three-pane shell with a full-width map canvas. Put the existing two-floor controls in the map heading and keep the current zoom bar. Remove the room panels, mobile overlays, role-specific header, account/booking/setup imports, and their state, event handlers and status rendering from the workspace.
- [x] Reuse the existing viewBox, room geometry and SVG hit areas. Give each room an accessible name and pressed state. Remove the obsolete keyboard hint about using the room list. Keep zoom, pan, pinch, and Fit building usable with compact on-map controls.
- [x] Remove styles and entry imports made unnecessary by the workspace reset. Build the assets and run the adjusted Playwright suite.

## 3. Delete retired source and align the entry points

**Files** Retired modules under `app/`, `resources/js/explore/`, `resources/js/lib/`, and `lib/`, plus their consumers, tests, build inputs, and documentation.

- [x] Trace remaining references and delete the retired account, booking and setup controllers and their private helpers. Check the service provider and configuration for obsolete Supabase client bindings and application settings.
- [x] Delete the staff wizard, academic setup, account screens, action clients, unused navigation helpers and role-only CSS when their final consumers are gone. Trim scheduling fixtures, booking types and role data from `lib/rooms.ts` while keeping room names, stable IDs, geometry and floor metadata.
- [x] Delete schedule-only frontend/PHP modules and the tests that exercised only those modules. Keep the map contract and interaction checks and cover stable room IDs and geometry in the existing Node test command. Update explicit TypeScript build inputs and remove package dependencies used only by deleted features.
- [x] Keep the welcome layout and Explore links. Remove the sign-in link, update text that advertises active registrar scheduling, and update workspace metadata to describe the building map. Preserve the manifest start URL and health endpoint.
- [x] Update instructions to use `/explore` without the dated demo URL. Update configuration examples for the remaining runtime. Record prior account and scheduling behavior in historical documentation and repair links to deleted files.
- [x] Check the welcome page still opens the map and has no obsolete sign-in CTA. Validate the updated local links.

## 4. Clean up the retired Supabase setup

**Files and evidence** [Supabase configuration](../../../supabase/config.toml), [cleanup migration](../../../supabase/migrations/20261127092000_retire_scheduling_for_map_baseline.sql), [migration history](../../../supabase/migrations/), and [SQL verification](../../../tests/map-baseline-database.sql).

Before the reset, the repository enabled a reset seed hook for the absent `./seed.sql`. A standalone catalog seeder and earlier room and academic migrations inserted seed records. Legacy access used `staff_members` and the `administrator`, `registrar`, and `instructor` assignments in `account_roles`.

- [ ] Inventory the intended hosted Supabase project before applying the cleanup. Check its applied migrations, current scheduler-only roles and grants, seed provenance, foreign keys, and any remaining consumers. Account for the existing MFA and schedule SMS retirement migrations when determining which rules still exist.
- [x] Disable the local seed hook and delete the standalone catalog seeder and staff/administrator bootstrap scripts once their consumers and documentation references are updated. Check that a clean replay cannot retain obsolete seed rows after all migrations run.
- [x] Create a forward migration for confirmed scheduler-only cleanup. Revoke obsolete grants and drop unused policies, views, RPCs, and helpers in dependency order. Keep constraint triggers used by retained data. The preceding SMS retirement migration already removed the schedule notice trigger. Review public or authenticated access through `published_schedule`, `save_class_booking`, and `provision_instructor` as part of that inventory. Clear the confirmed legacy app-role assignments and preserve Supabase-managed roles, Auth identities, and unrelated privileges.
- [x] Remove only seed records with verified provenance and no retained references. Review room and catalog rows that are referenced by historical bookings or offerings, and preserve those dependencies. The map continues to use the checked-in room IDs and floor plans.
- [x] Test the forward migration on an isolated fresh database and an upgraded fixture database with historical bookings. Verify that retained records and constraints survive, retired access is denied under anonymous and previously privileged sessions, and no seed or role bootstrap runs. Replace obsolete active SQL checks with cleanup verification and preserve the historical evidence.
- [ ] Before applying any hosted cleanup, confirm the target project and exact objects and rows to remove. Take a backup of the affected data and grants and verify recovery. Apply the reviewed migration after the map-only application is running on that target.

## 5. Verify and refresh the Docker preview

- [x] Run `npm run lint`, `npm test`, `composer test` and `npm run build`. Run `npm run test:browser` with Vite stopped.
- [x] Verify desktop and narrow mobile layouts, both floors, visible room selection, keyboard access, and zoom/pan/Fit building. Confirm neither sidebar nor schedule status appears.
- [x] Record database cleanup and access-test results separately from Docker preview checks. Update the setup and role documentation with the confirmed migration and seeding behavior.
- [x] Rebuild using `docker compose up --build --detach --wait`. Verify the container is healthy and open the [running map preview](http://127.0.0.1:8080/explore).
