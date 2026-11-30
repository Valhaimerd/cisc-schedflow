# Architecture

Laravel serves both Vue 3 pages through Inertia. The [frontend entry point](../resources/js/app.ts) loads each page on demand. Vite builds the frontend and Docker can run the Laravel preview. See [local setup](../README.md#run-locally).

This page records the current map and prototype. The [Class Schedule assistant design](superpowers/specs/2026-11-28-class-scheduler-assistant-design.md) is deferred. The [production design](superpowers/specs/2026-11-28-class-scheduler-design.md) describes future staff access and persistent scheduling.

## Website routes

| Route | Baseline purpose |
| --- | --- |
| `/`, `/explore` | [Public building map](../resources/js/pages/Explore.vue) with both floors and clickable rooms. |
| `/welcome` | [Welcome page](../resources/js/pages/Welcome.vue) with an Explore link. |
| `/welcome.html` | Redirects to `/welcome`. |
| `/staff` | Redirects former staff links to the public map. |
| `/up` | Laravel health endpoint used by the Docker preview. |

The explorer uses the Laravel web middleware and sends a no-store response. Former account, booking, and academic setup actions were removed. [Implementation plan](superpowers/plans/2026-11-27-map-only-workspace.md)

## Map, motion and offline behavior

The workspace draws SVG room overlays across the full viewport. The top toolbar contains the timetable selector, Editor mode, and the floor dropdown beside Fit Center. Fit Center resets map pan and zoom. In viewing mode, the left overlay shows a dated Monday–Sunday sample timetable for the current floor or selected room. Choosing a class or reservation opens its room, instructor, and student section details on the right. Both overlays sit above the map and share the available space one at a time on small screens. [Room definitions](../lib/rooms.ts) and [floor-plan images](../public/floor-plans/README.md)

Editor mode requires a wide viewport. Phones use the public map and schedule views. In Editor mode, selecting a map room opens a Monday–Sunday timetable with professor and section filters, a premade card library, room search, and card details. Card changes and timetable placements use page memory per term. The public timetable uses its sample entries. [Workspace UI notes](WORKSPACE-UI.md)

Vite bundles the welcome page’s pinned GSAP, ScrollTrigger, and Lenis versions. Vue loads the motion code after mounting the page and cleans up its animations and listeners on unmount. Reduced-motion settings keep native scrolling, and the PWA serves a static reconnect page when navigation fails offline. [Welcome motion](../resources/js/welcome/useWelcomeMotion.ts)

## Supabase

Supabase provides the project's hosted PostgreSQL and Auth foundation. The public map makes no calls to Supabase. Reset seeding is disabled, and the standalone catalog and role bootstrap scripts were removed. [Supabase configuration](../supabase/config.toml)

The forward migration removes the scheduler's browser-facing policies, grants, views, RPCs, and app-role assignments. It removes unchanged seed rows when they are unreferenced and preserves historical bookings, Auth users, edited data, and integrity constraints. Hosted application of the migration remains pending. [Cleanup migration](../supabase/migrations/20261127092000_retire_scheduling_for_map_baseline.sql)
