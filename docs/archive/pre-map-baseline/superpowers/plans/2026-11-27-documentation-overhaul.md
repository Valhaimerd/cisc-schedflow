> **Historical plan.** See the [active map-baseline plan](../../../../superpowers/plans/2026-11-27-map-only-workspace.md).

# Documentation Overhaul Implementation Plan

> Execute the overhaul with Superpowers Executing Plans and Living Docs. This plan covers repository documentation and its supporting diagram assets.

**Goal** Make it easy to run, understand, maintain, and submit CISC SchedFlow. Give each topic one current reference and preserve older decisions and verification as dated records.

**Architecture** Keep the root README as the setup and submission entry point. Add a documentation index and retain existing filenames for current guides where they still fit. Use `docs/archive/2026-11/` for superseded material and keep one active backlog and one requirements traceability reference.

**Spec** The requested Markdown overhaul covers the root README, `AGENTS.md`, `docs/`, and the floor-plan README. Application features, configuration, database migrations, and deployment are outside this pass.

## Audit findings

- The working tree contains 21 tracked Markdown files, including 18 under `docs/`. The README, architecture, and Laravel conversion notes repeat setup, deployment, runtime context, and verification. The proposal, product brief, delivery plan, task list, and PDF checklist overlap on remaining scope.
- Published behavior and proposed features are mixed. The project serves the welcome at `/` and the workspace at `/explore`, renders two floors, reads daily schedules, and supports the provisional catalog and account-backed allocations. The weekly display, file exchange, exam workflows, and several original proposal requirements are pending. Creating dated bookings in a weekly series is already supported.
- The account guide describes Node code generation although `SmsController.php` uses PHP. The task list still names removed SMS source and test paths. The decisions log includes the old workspace-at-root route, and the status page calls older results current. The live script now reads both `.env` and `.env.local`.
- The README reports 25 PHP tests and ten browser checks, while the conversion notes report 22 and six. Those are recorded claims from different contexts. Use dated command output from the checkout to establish any fresh verification baseline. Track mocked, demo, database, and deployed checks separately.
- Of 143 relative Markdown links checked, two are broken. The README references missing `docs/images/architecture.png` and `docs/images/architecture.svg`. All ten local Markdown heading fragments in the audit resolved.
- The original proposal PDF and the approved D1–D4 deliverables are absent from this checkout. The audit's cited commit `e181bc5` is unavailable in local Git history. Its page references and gap analysis can be preserved with their provenance marked. The README's submission placeholders remain open until approved material is supplied.

## Constraints

- Use the current working tree as the baseline, including existing edits. Preserve documented product decisions, open requirements, and dated evidence through each move.
- Supabase hosts PostgreSQL and provides Auth. Explain demo and connected modes, server-side user JWTs, RLS, and the migration boundary without adding a separate database setup requirement.
- Preserve the README's submission sections, including its architecture image, demo accounts, deployment, D1–D4, and credits. Keep unverified items pending. Record only sanitized examples and approved demo account information.
- Use `Implemented`, `Partial`, `Planned`, or `Needs decision` for feature status. Record verification independently with a date, command or scenario, and environment.

## File-by-file disposition

| Existing file | Proposed action |
| --- | --- |
| `README.md` | Keep as the entry point for local setup, testing, deployment, and submission. Preserve the required sections, link to focused guides, and restore the architecture image and editable source. |
| `AGENTS.md` | Keep the current skill routing and project instructions. Update navigation links after moving the Laravel notes. |
| `docs/ARCHITECTURE.md` | Keep as the current runtime and internal HTTP contract reference. Pull in the Laravel routes, action responses, session/CSRF boundaries, and relevant backend details before archiving the migration notes. |
| `docs/PRODUCT.md` | Keep as the product scope reference. Distinguish shipped workflows, planned features, and department decisions. Carry over the confirmed weekly timetable and map-first interaction requirements from the proposal. |
| `docs/DECISIONS.md` | Keep the dated decisions and rationale. Mark the older root-route decision superseded and tie the current routes and role model to source-backed references. |
| `docs/DEVELOPMENT-STATUS.md` | Rewrite for current implementation and dated evidence. Preserve the original body as a snapshot at `docs/archive/2026-11/DEVELOPMENT-STATUS.md`. |
| `docs/ACADEMIC-SETUP.md` | Keep the administrator and registrar runbook, first-account bootstrap, and academic RPC details. Move generic runtime notes to architecture. |
| `docs/ACCOUNT-SETTINGS.md` | Keep account, TOTP, and SMS workflows and contracts. Update PHP implementation details and preserve older browser and live MFA evidence with dates in the archived status snapshot. |
| `docs/SCHEDULE-DATA.md` | Keep as the field, role, and allocation reference. Separate the implemented data rules from future timetable, subgroup, and exchange requirements. |
| `docs/SUBJECT-CATALOG.md` | Keep the provisional source transcription and its verification checklist. Preserve the 113 entries, 38 lab links, source spellings and credits, and inactive unresolved values. |
| `docs/IMPORT-EXPORT.md` | Keep as the planned exchange specification. Own the CSV format, review and authorization behavior, file limits, PDF acceptance, and unresolved provider decisions. Link backlog entries here. |
| `docs/TASKS.md` | Keep as the single active backlog. Consolidate milestone order and remaining acceptance checks. Retain old task IDs where useful for cross-references. |
| `public/floor-plans/README.md` | Keep beside the source assets. Update the description for the working two-floor map, preserve stable IDs and provenance, and identify unverified boundaries and capacities. |
| `docs/CLASS-SCHED-PROPOSAL.md` | Move to `docs/archive/2026-11/CLASS-SCHED-PROPOSAL.md` after moving still-valid requirements into Product and Tasks. |
| `docs/PLAN.md` | Move to `docs/archive/2026-11/PLAN.md` after folding actionable milestones and dependencies into Tasks. |
| `docs/LARAVEL-MIGRATION.md` | Move to `docs/archive/2026-11/LARAVEL-MIGRATION.md` after transferring current setup and environment details to README and the current action contract to Architecture. |
| `docs/PDF-IMPLEMENTATION-AUDIT.md` | Move to `docs/archive/2026-11/PDF-IMPLEMENTATION-AUDIT.md` after preserving page references, baseline evidence, and gap identifiers in the traceability reference. |
| `docs/PDF-IMPLEMENTATION-CHECKLIST.md` | Move to `docs/archive/2026-11/PDF-IMPLEMENTATION-CHECKLIST.md` after mapping relevant acceptance criteria to Tasks and preserving the original criteria in traceability. |
| `docs/superpowers/plans/2026-11-12-curriculum-allocations.md` | Move to `docs/archive/2026-11/superpowers/plans/` with its implementation ledger. |
| `docs/superpowers/plans/2026-11-12-map-workspace-redesign.md` | Move to `docs/archive/2026-11/superpowers/plans/` with the verification record. |
| `docs/superpowers/specs/2026-11-12-map-workspace-design.md` | Move to `docs/archive/2026-11/superpowers/specs/` with its approved design. Link to it from Architecture for design rationale. |

Add `docs/README.md` as the navigation index and `docs/REQUIREMENTS-TRACEABILITY.md` as the mapping from the PDF audit's G1–G13 to status, evidence, and active tasks. Keep the dated plans and their paired links together under the archive.

## Review focus

- A new contributor can start demo mode, open the seeded schedule date, and find the correct environment variables for a hosted Supabase target.
- A maintainer can tell which URL each route serves, which data a role can see, and where to look for the action and SMS contracts.
- A registrar can distinguish daily display, weekly batch creation, and the future weekly timetable, and can find the rules for courses, labs, and deactivated instructors.
- A reviewer can trace each original PDF gap to its page references, current evidence, remaining acceptance criteria, and a backlog item or open scope decision.
- A reader can follow links and assets from the root README, current guides, and archived documents after moves.

## 1. Establish the current baseline

- [x] Record the working-tree state and retain any unrelated edits. Check routes and app behavior against `routes/web.php`, controllers, React pages, `lib/`, and the service worker.
- [x] Verify the environment variable names and default modes against `.env.example` and `config/`. Verify commands and test entry points against `composer.json`, `package.json`, `playwright.config.ts`, and `tests/`.
- [x] Cross-check roles, class constraints, room migrations, and bootstrap instructions against `supabase/migrations/`, `supabase/admin/`, and the SQL suites. Record any target-specific claim for which only historical evidence exists.
- [x] Collect old headings, links, and source references before rewriting. Use that inventory to check target paths after moves.

## 2. Rebuild the entry points and architecture

- [x] Make the root README own the first-run, test, and PHP deployment commands. Separate first-time `.env` setup from restart steps, document the demo date, and explain hosted Supabase versus the optional local Supabase CLI stack.
- [x] Restore the missing architecture SVG and PNG under `docs/images/` from an approved asset if available, or generate them from the confirmed application boundaries. Check the image and its alt text on the README.
- [x] Move current endpoints, session handling, authorization and response behavior into Architecture, using route and controller sources. Label the internal browser actions and the planned external API distinctly.
- [x] Create the docs index and update README and `AGENTS.md` navigation to the new current entry points. Keep the existing skill routing intact.

## 3. Rewrite the current domain guides

- [x] Clarify who can provision accounts, assign instructors, and publish. Keep operational instructions in Academic Setup and field/role rules in Schedule Data. Retain distinct handling for legacy bookings and teaching versus activity records.
- [x] Update Account Settings for PHP OTP generation, session-bound verification, server-only secrets, and the separate schedule-notice toggle. Retain steps and limits verified by source. Move past live MFA evidence to the dated archive with a link.
- [x] Keep the subject transcription and office/floor notes intact where they still apply. Verify the catalog summary against the typed data, and document the Conference Room's provisional capacity and target migration requirement.
- [x] Review Import/Export for current role and data terminology. Preserve the proposed format and mark questions that require actual files, department rules, or acceptance criteria.

## 4. Consolidate scope, roadmap, and evidence

- [x] Move lasting product rules and open decisions into Product and Decisions. Give the planned weekly view one detailed home. In Tasks, group concrete milestones and remaining acceptance checks without repeating the import format or listing shipped work as pending.
- [x] Map G1–G13 into Requirements Traceability with the audit's PDF page references, baseline status, current source evidence, and links to corresponding tasks or decisions. Carry every unique acceptance requirement forward directly or by linking the matching archived section.
- [x] Keep the original proposed scope and working release scope visible. Track whether OCR, automated assignment, approval/versioning, RAG, the external API, and audit logging are required for the evaluated release as an open decision until confirmed.
- [x] Write the current status with dated evidence. Run applicable non-live checks if publishing a fresh baseline. Record unverified deployment, live Supabase/MFA/SMS, physical-device checks, and submission artifacts explicitly.

## 5. Archive superseded material and reconcile links

- [x] Compare each proposed archive move against the active replacements. Move the listed originals only after their current requirements and procedures are accessible from the active docs. Retain original dates and scope, and add a short historical note with the current reference.
- [x] Preserve the original development-status record and any dated evidence moved out of active guides. Replace obsolete code links with accurate historical labels and, where useful, current equivalents.
- [x] Repair links in active and archived Markdown. Check references outside the docs folder, including README, `AGENTS.md`, and the floor-plan guide. Update link targets and fragments together.

## 6. Verify the overhaul

- [x] Check all local Markdown links, heading fragments, and image references. Inspect the rendered README and the active docs index. Run `git diff --check` and verify that source code and database migrations are outside the documentation diff.
- [x] Cross-check every active command and route against the current repo. Smoke-test demo startup and the documented public navigation when dependencies are available. If adding updated pass counts, run lint, Node tests, Laravel tests, Vite build, and browser checks as applicable and cite the exact output and date.
- [x] Verify every pre-overhaul Markdown path has a current page, an archived destination, or both. Check the G1–G13 mapping for missing acceptance criteria. Keep missing official PDFs, the production URL, demo accounts, and other unverified submission details visibly pending.

## Execution record · 27 November 2026

- Used the existing working tree as approved so pre-existing edits carried forward. The overhaul touched documentation and its diagram assets.
- Moved eight superseded files and preserved the development-status snapshot. Added current navigation, one backlog, and a G1–G13 traceability reference.
- The checkout received a separate password-only sign-in change during execution. Current documentation follows the updated application and forward access-policy migration. The previous PHP OTP, MFA configuration and evidence were retained in the archive. Live policy rollout is tracked separately.
- Created and inspected the replacement SVG and PNG because the original diagram assets were missing. Inspected rendered README and index previews.
- The local runs passed lint, seven Node tests, 22 Laravel tests with 124 assertions, the build, and eight Chromium browser checks. The browser suite launched a demo Laravel server and exercised the documented public navigation.
- The original PDF, D1–D4 deliverables and other unverified submission inputs remain pending. The release checklist tracks live access, SMS delivery and deployment.
