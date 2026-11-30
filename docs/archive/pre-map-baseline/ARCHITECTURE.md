> **Historical record.** This page describes the earlier workspace. See the [active map-baseline tasks](../../TASKS.md).

# Architecture

[Earlier architecture diagram](../../images/architecture.png) · [Editable SVG](../../images/architecture.svg)

CISC SchedFlow uses a React and Inertia workspace served by Laravel. Supabase provides Authentication and hosted PostgreSQL. Laravel talks to Supabase Auth and the PostgREST Data API over HTTPS. Local demo mode runs without configured Supabase. See [setup and deployment](../../../README.md).

## Application boundaries

| Layer | Responsibility | Source |
| --- | --- | --- |
| Browser | React pages, map and dialogs. Forms post to same-origin Laravel actions. | Workspace (`resources/js/explore/workspace.tsx`), action client (`resources/js/lib/actions.ts`) |
| Laravel | Routes, validation, CSRF, encrypted server-side sessions and Inertia responses. Vite builds frontend assets. | [Routes](../../../routes/web.php), [HTTP code](../../../app/Http/) |
| Supabase | Account identity, published views, role-aware reads, RPCs and booking constraints. Laravel supplies the publishable key and the user's JWT for signed-in calls. | Supabase client (`app/Services/SupabaseClient.php`), [migrations](../../../supabase/migrations/) |

The browser gets a Laravel session cookie. Supabase access and refresh tokens stay in the encrypted server session. Session locks protect token rotation. Laravel validates the Supabase user and role before authorizing private workflows. Logout invalidates the session and clears Inertia history. PostgreSQL policies and role-checked RPCs remain the data access boundary. See the [account rollout notes](ACCOUNT-SETTINGS.md#connected-project-rollout) for databases that still enforce the old MFA policies.

## Website routes

| Route | Behavior |
| --- | --- |
| `/` | Static welcome page. |
| `/explore` | Map, selected day's schedules, sign-in, and authorized workspace tools. |
| `/welcome` | Redirects to `/`. |
| `/staff` | Redirects to `/explore?signin=1`. |

## Scheduling and visibility

The [explorer controller](../../../app/Http/Controllers/ExploreController.php) paginates the selected Asia/Manila day. The public `published_schedule` view excludes drafts and private contact or account identifiers. Registrars can load authorized scheduling rows, while instructors can read their own allocations plus public schedules. Read failures show unknown availability.

Classes use the `save_class_booking` RPC to resolve one offering and save all occurrences atomically. Activities are saved in one multi-row Data API request. A failed batch leaves no partial bookings. Weekly creation expands to at most 150 independent, same-day occurrences, and an edit changes one occurrence. Published room and instructor overlaps, capacity, and class eligibility are enforced by the database. Adjacent intervals are allowed. See [schedule data](SCHEDULE-DATA.md) and [academic RPC details](ACADEMIC-SETUP.md#database--rpc-contract).

The [SMS retirement migration](../../../supabase/migrations/20261127091000_retire_schedule_sms.sql) removes the notice trigger. Existing notice records are accessible through database administration.

## Internal action contract

These routes take form data with a same-origin Laravel session, `Accept: application/json`, and `X-CSRF-TOKEN`. Action responses include `{ ok, message }`. Session rotation returns a new CSRF token. The frontend handles expired CSRF, throttling and transport failures and reloads authorized props after applicable successful mutations.

| POST route | Operation |
| --- | --- |
| `/actions/login`, `/actions/logout` | Supabase sign-in and Laravel session sign-out. |
| `/actions/bookings/save`, `/actions/bookings/publish` | Registrar booking writes and publication toggle. |
| `/actions/setup/term`, `/actions/setup/section`, `/actions/setup/instructor` | Administrator term, section, and instructor-profile operations. |
| `/actions/account/profile`, `/actions/account/password` | Personal settings. |

A versioned external integration API is [planned](REQUIREMENTS-TRACEABILITY.md#proposal-gaps).

## Map, motion and offline behavior

The React workspace uses stable room IDs and SVG overlays on two illustrative floor images. It supports pointer and keyboard selection, room-list navigation, pan, zoom, and Fit building. The welcome page runs separately with pinned GSAP, ScrollTrigger and Lenis scripts and reduced-motion fallbacks. See [floor-plan references](../../../public/floor-plans/README.md) and the [archived workspace design](../2026-11/superpowers/specs/2026-11-12-map-workspace-design.md).

The service worker fetches navigations from the network and serves a static offline page if a fetch fails. The install cache contains the offline page and an icon. Private schedule data and writes stay out of the cache. Physical-device installation and update behavior remain to be verified.
