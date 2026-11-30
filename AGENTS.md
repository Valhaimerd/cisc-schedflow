# CISC SchedFlow

Laravel 13 and PHP 8.4+ serve the welcome page and public building map. Both pages use Vue 3, Inertia 3, TypeScript and Vite. The map uses checked-in floor plans and room geometry. Supabase is retained as the database foundation. Use Composer for PHP and npm for frontend dependencies. Check the manifests and lockfiles for versions. Deploy to a PHP-capable host with `public/` as its document root. See the [README](README.md) for setup and deployment and the [documentation index](docs/README.md) for project references.

## Active class scheduler instructions

- Start with [CISC scheduling coverage](docs/CLASS-SCHEDULE-COVERAGE.md), [viewing and access](docs/CLASS-SCHEDULE-VIEWING.md), the [external faculty loading plan](docs/superpowers/plans/2026-11-28-external-faculty-loading.md), and the [delivery tracker](docs/TASKS.md).
- Keep the map as the workspace. Include classes connected to a CISC section, faculty member, venue, or managing department. Use BSIT 1A PE at the off-map Tennis Yard to review the section, faculty, and venue views.
- Keep Room / Venue and Section open to guests. Keep Faculty in Schedule Builder. The guest weekly overlay uses the same term placements as the editor.
- Phones are viewing-only in portrait and landscape for Class Schedule and Reserved Schedule. Design all registrar editing workflows, including External Schedule and the card builders, for desktops and supported wide-screen tablets. See [workspace UI notes](docs/WORKSPACE-UI.md#editor-preview) for the viewport rules.
- Keep the frontend preview in Vue, TypeScript, fictional seed data, and transient UI state. Class Schedule and Reserved Schedule use the shared First-semester AY 2026–2027 fixture, scoped by term. Off-map class cards and bookings supply the CISC section and faculty entries in External Schedule. Internal cards go to the room editor. Keep the [planned Schedule assistant](docs/superpowers/specs/2026-11-28-class-scheduler-assistant-design.md) in the documentation.
- Defer production scheduling, file processing, AI calls, backend communication, persistence, and Supabase. The [production plan](docs/superpowers/plans/2026-11-28-class-scheduler-implementation.md) is a deferred reference. Record reviewed screens and design feedback in the delivery tracker.

## Working defaults

- Apply `caveman` principles to chat and keep answers concise and technically complete. Use normal prose in code comments and documentation.
- Apply `ponytail` principles to development. Trace the existing flow, reuse project code and native features, and make the smallest correct change. Preserve accessibility, authorization and error handling. Load the full Caveman or Ponytail skill when requested or when the task benefits from it.
- Use the request as the plan for small, clear work. Read only the skills that match the task. Use subagents when requested or when the user has explicitly authorized parallel work that saves meaningful time.

## Skill selection

At the start of each task, match the requested work to the triggers below. Open the matching installed skill instructions when a trigger applies, even when the user describes the work without naming a skill. Use skills the user names within the scope of the request. Recheck the triggers if the scope changes.

Start with the primary workflow and apply every triggered specialist that adds a distinct check or deliverable. Read its instructions and any required references before the relevant work. Carry its checks through implementation and verification. Reuse the findings where skills overlap. Use one copy of a skill and one interactive browser workflow. When a skill is unavailable, follow the project guidance and consult its official reference where available.

## Project skills

| When to use | Skill | What it helps with |
| --- | --- | --- |
| A version-specific API, configuration, migration, or library behavior needs checking | `find-docs` | Uses Context7 to verify Laravel, PHP, Inertia, Vite, Supabase, and other dependency APIs. Start with the installed versions in the manifests and lockfiles and use official docs for gaps. |
| A browser-facing route, authorization rule, request, response, error, or Supabase RPC changes | `api-contract-keeper` | Reviews caller-visible contracts and compatibility, including serialization, validation, authentication, and error responses. |
| A refactor changes dependencies, responsibilities, coupling, or module boundaries | `architecture-guardian` | Traces dependencies and identifies structural changes across controllers, services, client code, or the database. |
| Create, modify, or review Vue components, composables, or reactive state | `vue-best-practices` | Guides Vue 3 composition and TypeScript. Use `<script setup lang="ts">` for single-file components and reuse existing controls and styles. |
| Design or substantially reshape a workspace screen, dialog, form, or scheduling flow | `frontend-design` | Guides layout, hierarchy, typography, and interaction choices for the workspace. |
| Substantially redesign the public welcome page | `design-taste-frontend` | Guides landing-page structure, typography, visual assets, and browser review. |
| Build cinematic scroll storytelling or high-fidelity motion on the welcome page | `premium-web-ui` | Researches reference sites and develops original motion and interaction principles. Choose one primary design skill for each design task. |
| Implement or review a meaningful user-facing interaction | `ui-quality-loop` | Checks responsive layouts, keyboard and touch interactions, accessibility, and relevant loading, empty, and error states. |
| Explore a live site or exercise an interactive flow in a browser | `agent-browser`, with `playwright` as the CLI fallback | Navigates and inspects pages and exercises user flows. Use the repository's Playwright suite for regression coverage. |
| Update project documentation or change documented behavior, setup, configuration, or contracts | `living-docs` | Checks the implementation and source records, updates the relevant references, and labels planned behavior and historical results. |
| Inspect a proposal or curriculum PDF or verify a rendered report | `pdf:pdf` | Extracts text, checks tables against rendered pages, and verifies PDF layout. |
| Assess broad readiness or verify a release | `quality-gate` | Runs the relevant repository formatting, lint, analysis, type, test, build, and runtime checks and reports results. |
| Configure Codex behavior or diagnose skill discovery or instruction precedence | `openai-docs` | Verifies Codex configuration and behavior against the relevant official documentation. |

For version-sensitive visits, props, and forms, use the [Inertia 3 documentation](https://inertiajs.com/docs/v3/getting-started). When updating the subject catalogs, use the source records to distinguish documented credits and lab codes from values approved for the SchedFlow catalog.

### UI design workflow

- For a new screen or a substantial visual redesign, read and apply the primary design skill before editing. Use `frontend-design` for workspace UI and choose the relevant welcome-page skill from the table above when working on the welcome page. Pair it with `vue-best-practices` for implementation and `ui-quality-loop` for the rendered review.
- Inspect the current UI, SchedFlow assets, and shared controls. Choose a visual direction for the screen’s purpose and audience, then carry it through layout, typography, spacing, contrast, and interaction states. When the user says a design feels generic, revisit the composition and hierarchy as well as its styling.
- Use a connected Figma MCP for supplied Figma work, if available. Use the repository’s browser workflow to review implemented UI, and use ImageGen when the design needs original raster artwork. Favor the existing SchedFlow brand and assets where they fit.
- Inspect rendered screenshots at the relevant desktop, tablet, and phone sizes. Exercise keyboard focus, close or cancel behavior, and applicable loading and error states. Correct visible issues before reporting completion.

### Workspace responsiveness workflow

- For repeated requests, slow panels, or misleading loading states, apply `superpowers:systematic-debugging`, `architecture-guardian`, and the browser workflow. Trace what initiates each request, capture a baseline with delayed responses, and decide where data and request ownership belong. Use `superpowers:writing-plans` for changes across layers and `api-contract-keeper` when endpoints or error contracts change.
- For panel loading, validation, and motion, apply `frontend-design`, `vue-best-practices`, and `ui-quality-loop`. Design and exercise cold, ready, empty, refreshing, error, and saving states as applicable. Use the motion skills below when their triggers apply. Profile animation or rendering jank in the browser and verify reduced motion, focus restoration, and desktop, tablet, and phone layouts.
- Use `superpowers:test-driven-development` for specific regressions. Compare before and after request counts, test slow and out-of-order responses, and verify session and term isolation before claiming an improvement. Record the measured results and any coverage limits in the delivery tracker.

### Motion skills

| When to use | Skill | What it helps with |
| --- | --- | --- |
| Add or change GSAP animation inside a Vue component | `gsap-frameworks` | Scopes selectors, sets up animations at the right point in the component lifecycle, and cleans up on unmount. |
| Adjust GSAP tweens, easing, stagger, or reduced-motion behavior | `gsap-core` | Chooses the tween API, motion settings, and responsive conditions. |
| Add or change scroll-linked animation, pinning, or scrubbing | `gsap-scrolltrigger` | Configures triggers, pinning, refresh behavior, and scroll progress. |
| Coordinate animation order, overlap, or playback | `gsap-timeline` | Sequences animations and controls timeline positions and playback. |
| Investigate animation jank, dropped frames, or expensive updates | `gsap-performance` | Identifies layout thrashing and guides batching and transform-based motion. |

The welcome page uses pinned GSAP, ScrollTrigger, and Lenis dependencies from the Vite build. Preserve native scrolling and reduced-motion fallbacks, and keep map pan and zoom direct.

## Upstream skills for specific work

Use an installed copy when available. The links provide upstream references for the work.

| When to use | What it helps with | Upstream skill |
| --- | --- | --- |
| Implement or review Laravel HTTP or service code | Controllers, middleware, validation, sessions, and outbound HTTP. | Laravel Boost [`laravel-best-practices`](https://github.com/laravel/boost/blob/main/.ai/laravel/skill/laravel-best-practices/SKILL.md) |
| Add Laravel coverage for endpoint behavior, authorization, or failure paths | Designs PHPUnit feature tests using the repository's existing fakes and test setup. | Laravel Boost [`testing-best-practices`](https://github.com/laravel/boost/blob/main/.ai/laravel/skill/testing-best-practices/SKILL.blade.php) |
| Change or review Supabase Auth, RLS, grants, or exposed data | Reviews auth sessions, policies, grants, and data exposed through views or RPCs. | Supabase [`supabase`](https://github.com/supabase/agent-skills/blob/main/skills/supabase/SKILL.md) |
| Change PostgreSQL schema, indexes, constraints, queries, or locking | Evaluates plans and database behavior and guides relevant SQL policy and constraint tests. | Supabase [`supabase-postgres-best-practices`](https://github.com/supabase/agent-skills/blob/main/skills/supabase-postgres-best-practices/SKILL.md) |
| Audit keyboard, focus, touch, or gesture access on the map | Checks keyboard access, focus behavior, touch targets, and gesture alternatives. | Vercel Labs [`web-design-guidelines`](https://github.com/vercel-labs/agent-skills/blob/main/skills/web-design-guidelines/SKILL.md) |
| The user requests a motion critique | Reviews timing, interruption, and reduced-motion behavior. | Emil Kowalski [`review-animations`](https://github.com/emilkowalski/skills/blob/main/skills/review-animations/SKILL.md) |
| Investigate browser errors, failed requests, computed styles, or rendering performance | Uses Chrome DevTools MCP diagnostics when available. | Chrome DevTools [`chrome-devtools`](https://github.com/ChromeDevTools/chrome-devtools-mcp/blob/main/skills/chrome-devtools/SKILL.md) |

## Superpowers workflows

| When to use | Skill | What it helps with |
| --- | --- | --- |
| Select the workflow at the start of the task | `superpowers:using-superpowers` | Identifies applicable skills and the right level of process for the request. |
| New behavior has open design decisions | `superpowers:brainstorming` | Clarifies the intended outcome, constraints, and design choices before implementation. Use light brainstorming for clear, small requests. |
| A complex change needs an implementation plan | `superpowers:writing-plans` | Breaks the work into steps with file targets, dependencies, and verification. |
| A bug, failing check, or unexpected behavior needs investigation | `superpowers:systematic-debugging` | Reproduces the symptom and traces it to the failing layer before editing. |
| A change needs new regression coverage | `superpowers:test-driven-development` | Demonstrates the failure and verifies the fix in the relevant Laravel, Node, SQL, or browser suite. |
| Feature work needs isolation | `superpowers:using-git-worktrees` | Creates or verifies an isolated worktree and checks its baseline. |
| Implement an approved plan directly in this chat | `superpowers:executing-plans` | Executes the approved steps and verifies the results at checkpoints. |
| Independent investigations would benefit from parallel work and delegation is authorized | `superpowers:dispatching-parallel-agents` | Splits independent investigations and reconciles the results. |
| An approved implementation plan has independent tasks and delegation is authorized | `superpowers:subagent-driven-development` | Assigns implementation tasks and checks their results against the plan. |
| Review a major change or prepare it for merge | `superpowers:requesting-code-review` | Checks a change against its requirements and surfaces issues that affect readiness. |
| Act on code review feedback | `superpowers:receiving-code-review` | Validates the feedback against the code before applying it. |
| Report a fix, completed work, or passing checks | `superpowers:verification-before-completion` | Runs the relevant checks and bases the completion claim on their output. |
| Integrate a verified branch when integration is in scope | `superpowers:finishing-a-development-branch` | Guides integration and post-integration checks. |

### Examples

- A registrar drag-and-drop change uses `vue-best-practices` and `ui-quality-loop`. Verify the affected interaction on supported editing viewports.
- A failed scheduling regression starts with `superpowers:systematic-debugging`. Add the specialist for the layer where the failure occurs.
- A curriculum update uses `pdf:pdf` when the evidence is a PDF and `living-docs` when changing the catalog.

## Project boundaries

- `routes/web.php` and `app/Http/` own routes and request handling. Vue and CSS live under `resources/`. Preserve the public map, checked-in geometry and welcome page unless the task changes them.
- Preserve RLS, CSRF checks and encrypted session handling. Keep private data and writes out of the service worker cache. Keep database schema and policy changes in reviewed `supabase/migrations/` files and apply them separately from Laravel migrations.
- For Supabase operations, confirm the authorized project and environment. Prefer the Supabase MCP when available, with the project CLI or documented workflow as a fallback. Routine development credential configuration is authorized. Keep secrets in local or service settings and out of Git, logs and responses.

## Verification

- Start local development with `composer run dev`. For application changes run the relevant checks from `npm run lint`, `npm test`, `composer test` and `npm run build`. Run all four for cross-stack changes and release checks.
- For browser-facing changes, build assets and run `npm run test:browser` with Vite stopped. The suite starts an isolated Laravel server. Verify editing on supported wide viewports. Phone checks cover viewing workflows and confirm editor mode is unavailable in portrait and landscape. Verify relevant keyboard, map, reduced-motion or offline behavior for changes that affect it.
- For cleanup migration changes, run the [map baseline SQL checks](tests/map-baseline-database.sql) on an isolated fresh and upgrade database. Record hosted Supabase and deployment verification separately.
