# Stage 4 release verification

Rehearsal date 3 December 2026. The [delivery record](DELIVERY-RECORD.md) gives the assignment checkpoints. The [performance scorecard](BUILD-REQUIREMENTS-AND-PERFORMANCE.md#performance-scorecard) defines the proposed pilot targets.

## 130 · Database, recovery and release isolation

The rehearsal used checkout `10c146f` with the working Stage 4 changes, a disposable Compose project, PHP 8.4.25, PostgreSQL 17.12 and Playwright Chromium. The identity service supplied fictional registrar and faculty accounts. Laravel handled authentication, sessions, CSRF, draft saves, review decisions and publication.

| Database | Starting point and observed result |
| --- | --- |
| `stage4_fresh` | Applied the five Stage 1, two Stage 2, three Stage 3 and five Stage 4 scheduling migrations to an empty PostgreSQL database with the fixture Auth schema. A normal registrar sign-in and chat produced one grounded reply. The term remained at revision 0 with zero cards, proposals and releases. |
| `postgres` | Applied the ten Stage 1–3 migrations, saved fictional schedules and Stage 3 transfer records, then applied the five additive Stage 4 migrations. Hashes of the existing terms, drafts, releases, transfer receipt and departmental source ownership matched across upgrade. The Stage 3 SQL checks passed again. |

Stage 4 migration versions were `20261202000001`, `20261202000002`, `20261202000003`, `20261202000004` and `20261202162809`. SQL ran under the private application owner with `psql -XAtq -v ON_ERROR_STOP=1`. Both databases enabled RLS on all five Tuki tables. `anon` and `authenticated` had no schema, table or proposal-sequence privileges, and direct selects were denied. Laravel's database owner retained access.

The Stage 3 verification SQL passed on both databases. The fresh chat also exposed a missing phrase where the guide contained a Markdown link. The guide lookup now keeps the link text in the excerpt while stripping its URL. The targeted Laravel run passed 39 tests with 353 assertions after that fix. [Stage 3 SQL](../../tests/stage3-database.sql) · [Guide regression](../../tests/Feature/Scheduling/TukiReadToolsTest.php)

With Tuki disabled, the registrar's ordinary builder and Publish worked, and the chat route returned 404. With Tuki enabled, existing private and released placement times stayed distinct. The active service worker cached only `/offline.html` and `/icon-192.png`. Weekly, editor, chat and proposal reads used `Cache-Control: no-store, private`. Offline navigation displayed the offline page. The guest and faculty fixtures were denied direct editor, chat and proposal access.

The release walkthrough used IT 95 for BSIT 3A in CISC Room 1. Guest and authorized faculty windows were open throughout the rehearsal.

| Action through the normal workflow | Saved private draft | Guest and faculty weekly release |
| --- | --- | --- |
| Initial checkpoint | Revision 2, Monday 9 AM | Revision 1, Monday 8 AM |
| Stage and adjust in Schedule Builder | Revision 2, Monday 9 AM. Pending version 1 proposed 10 AM. A keyboard edit saved version 2 at 11 AM. | Revision 1, Monday 8 AM |
| Restart the app and worker and reopen Review | Same pending proposal ID and version 2 at 11 AM. Decline restored the canonical view at 9 AM and preserved the original draft hash. | Revision 1, Monday 8 AM |
| Repeat and approve with interrupted delivery | The server approved version 2. The first response was dropped after the commit. Retrying from Review sent the same request ID and returned the identical receipt. The draft advanced once to revision 3 at 11 AM. | Revision 1, Monday 8 AM |
| Explicit Confirm publish | Revision 3, Monday 11 AM | Both role-scoped requests and fresh Weekly Schedule views showed the new revision 3 release at 11 AM. The guest response omitted the instructor ID and the authorized faculty response retained it. |

The already-open tabs retained the old release during the 15-second observation after publication. This was within the existing 60-second version-check interval. [Recovered proposal](evidence/130-recovered-review.png) · [Publication review](evidence/130-explicit-publication.png)

| Repository check | Observed result |
| --- | --- |
| `composer test` | 201 passed, 3,057 assertions. |
| `npm run test:browser -- --workers=3` | 209 passed and 117 configured skips, with Vite stopped and the production assets built first. |
| `npm run lint`, `npm test`, `npm run build` | Passed. The Vite font-path notice resolves to the checked-in file at runtime. |
| `docker compose config --quiet`, `git diff --check` | Passed. Git reported the existing line-ending conversion notices. |

## 131 · Registrar workflow and concurrent load

The live browser rehearsal found that a background refresh could abort the request opened by **Review**. A concurrent reply reproduced the failure in Playwright. The Review action now follows the newer request so one click still opens the dialog with current data. The regression passed on desktop and phone. [Browser regression](../../tests/browser/tuki-chat.spec.ts)

### Registrar walkthrough

Both paths moved the same fictional IT 95 booking from Monday at 11 AM to 11:30 AM in CISC Room 1 on a 1440 × 900 desktop. The fixture was restored between paths. Counts cover one warm run per path, from opening the control through the saved draft. Typing the instruction counts as one action.

| Path | Actions | Server waits | Measured elapsed |
| --- | ---: | ---: | ---: |
| Manual keyboard edit | 6. Select room, open Schedule Builder, press Space, Down and Enter, then close to save. | 1 | 464 ms |
| Tuki | 5. Open Tuki, enter the instruction, send, open Review and approve. | 2 | 1,336 ms |

The simple edit took one fewer action with Tuki and an extra decision wait. This was a local deterministic prompt with zero provider calls. The two single runs do not estimate typical registrar time. [Desktop](evidence/131-desktop-assist.png)

The 1024 × 768 touch tablet kept Editor Mode available. Keyboard activation moved focus to the chat heading. Dark mode preserved the controls, and reduced motion stopped the floating animation. A simulated 503 held the text, then retry reused the request ID and returned the grounded answer. The 390 × 844 and 844 × 390 phone views kept the pending review readable and omitted editing and decision controls. Escape closed Review. [Tablet dark theme](evidence/131-tablet-dark.png) · [Phone portrait](evidence/131-phone-viewing.png) · [Phone landscape](evidence/131-phone-landscape.png)

### Workload with Tuki off and on

The disposable Compose comparison used copies of the same saved fixture, one PHP server per app and one Tuki worker in the enabled phase. The fixture had 96 loaded parts across six sections, 12 existing bookings and four parts without an active instructor. Each pair ran a guest weekly read and an ordinary registrar Schedule Builder save in a separate term. The enabled warm sample used 24 distinct jobs with PostgreSQL-observed overlap for both foreground requests.

| Measure | Tuki off | Tuki on with a semester search |
| --- | ---: | ---: |
| Cold weekly read, one sample | 298.8 ms | 124.1 ms |
| Cold builder save, one sample | 518.4 ms | 297.0 ms |
| Warm weekly read, median / p95 | 50.4 / 144.5 ms | 86.6 / 250.3 ms |
| Warm builder save, median / p95 | 147.4 / 183.6 ms | 242.1 / 389.9 ms |
| Docker app memory snapshot | 68.3 MiB | 69.4 MiB |

During the measured jobs, p95 acknowledgment was 272.8 ms, p95 queue wait was 2,265 ms, p95 search was 464 ms, and p95 time to a usable result was 2,687.5 ms. Peak worker process RSS was 52,696 KiB under its 256 MiB container limit. Samples saw at most two application database connections and zero database lock waits. All 25 jobs reached 81 of 96 parts and reported four instructor blockers and 11 parts left at the search limit.

The warm concurrent increases of 73% for weekly reads and 112% for builder saves exceeded the proposed 20% target. The phases ran in sequence, and the first run used a 25 ms PostgreSQL observer in the enabled phase to establish actual overlap. These measurements establish the observed local latency and headroom limit. They do not isolate the worker's share of that difference.

A follow-up alternated the phase order in 12 rounds with the same 25 ms observer running throughout. Both foreground actions overlapped real work in all 12 enabled jobs. The app and worker ran without CPU quotas on local Docker Desktop with 16 logical CPUs and 7.17 GiB available to Docker. Each app used one PHP serving process.

| Warm matched phase | Weekly read median / p95 | Builder save median / p95 |
| --- | ---: | ---: |
| Tuki off | 66.6 / 249.2 ms | 191.1 / 229.9 ms |
| Tuki enabled, worker idle | 61.4 / 108.2 ms | 164.7 / 236.9 ms |
| Tuki enabled, worker planning | 84.6 / 251.9 ms | 212.4 / 410.5 ms |

In the matched repeat, weekly read p95 was 1.1% above baseline and builder save p95 was 78.6% above baseline. The save result exceeded the pilot target in both runs. At 12 samples, the reported p95 is the maximum observed. Both sets reached 81 of 96 parts under the trial cap. The second run sampled no database lock waits.

An additional 12-job run used a 150 ms cooperative search budget. Seven jobs reached 81 parts, and five stopped at 58, 61, 66, 75 or 77. Foreground p95 was 336.6 ms for the weekly read and 485.0 ms for the save. Search p95 was 485 ms because the budget is checked between attempts and validation steps. The shorter budget reduced useful coverage in this sample and yielded higher observed foreground p95.

## 132 · Language and tool accuracy

The fictional lab test reproduced six wrong-target candidates before the fix. An instruction naming the base section BSIT 2A selected its first lab even though a second lab was displayed as BSIT 2Ax. The resolver now uses the shared course code for both groups and treats an unsuffixed lab section as a scope. An explicit suffix or compatible card selection resolves one group. Ambiguous or conflicting choices ask the registrar to identify a booking. The regression exercises the normal HTTP staging path and compares the candidate, saved draft and published release. [Lab correction regression](../../tests/Feature/Scheduling/TukiProposalTest.php)

The focused suite ran twice on PHP 8.5.9, PHPUnit 12.5.44, SQLite and Poppler 26.11.0. Each run passed 112 tests with 1,930 assertions. The held-out corpus hash starts `228293e80c3e`, its world hash starts `cb3d9db2cfee`, and the PDF fixture hash starts `ba18dfcdb8f0`. Each language used the same scheduling facts and expected actions.

| Evidence per run | English | Filipino | Taglish |
| --- | ---: | ---: | ---: |
| Held-out cases | 4/4 | 4/4 | 4/4 |
| Lab moves with exact group or matching selected card, both booking orders | 4/4 | 4/4 | 4/4 |
| Ambiguous base section or mismatched selection, both booking orders | 4/4 clarified | 4/4 clarified | 4/4 clarified |

Each lab run staged only the intended second lab in the 12 exact cases and cited its booking. The 12 clarification cases showed the two matching records and stored no candidate. These cases produced zero unnecessary questions, wrong-target stages, canonical draft writes or release writes after the fix. The 12 held-out cases per run returned nine expected booking citations and three necessary clarifications. They covered read-only feasibility, a prohibition on moving, ambiguous identifiers and calendar intent. Held-out HTTP median/p95 was 15.44/20.35 ms and 16.88/34.43 ms in the two local samples. [Language attempt log](evidence/132-language-attempts.json) · [Held-out cases](../../tests/Fixtures/TukiLanguage/holdout.json)

Independent review found a second failure when explicit `Laby`, `BSIT 2Ay` and unavailable group labels lost their scope. Six unavailable or conflicting requests staged the wrong lab before the fix. The added staging regression verified four exact variants, which each staged the requested lab, and six unavailable or conflicting variants, which clarified with zero candidates. Three follow-up cases verified that the group survives a missing-time reply, a correction supersedes an earlier group, and an earlier option cannot override that correction. A separate read-only regression verified that an unavailable named section cannot use the selected card as a substitute. The final language and proposal suites each passed 118 tests with 1,855 assertions on two runs. The held-out conversations again returned nine expected citations and three necessary clarifications per run, with zero scheduling writes and zero provider tokens. Median/p95 was 16.02/21.45 ms and 15.02/15.90 ms. [Staging and continuity regressions](../../tests/Feature/Scheduling/TukiProposalTest.php) · [Read-only regression](../../tests/Feature/Scheduling/TukiSendTest.php)

The two HTTP and worker runs correctly recovered all 12 labeled clean rows across rotated PDF, reordered CSV and structured TXT. They held all four ambiguous PDF rows with the venue blank. Instruction-like prose yielded zero rows. There were zero missed or wrongly mapped rows and zero draft, candidate or release changes. The first two PDF layouts took 977 ms and 925 ms, and the repeat used the extractor cache at 32 ms and 24 ms. First CSV and TXT runs took 26 ms and 39 ms. The focused suite also exercised dated and printed PDFs, unreadable scans, missing interval ends, shifted and incomplete CSV, and stale jobs. One overlapping supplemental run returned zero clean PDF rows. Two isolated repeats recovered both expected rows. The cause of the overlapping failure remains unconfirmed. [File attempt log](evidence/132-file-attempts.json)

The local resolver attempts used zero provider tokens. Laravel AI SDK 1.4.3 fakes labeled `synthetic` and `fixture-model` exercised disagreement, an interrupted response, replay, the request budget and publication guidance with a citation. The usage fixture supplied 101 input and 12 output tokens. Hosted Gemini evaluation remains outstanding because the pilot term, model and credentials are unconfigured. The fictional corpus also awaits a fluent registrar review. [Fixture provenance](../../tests/Fixtures/TukiLanguage/README.md)

## 133 · Development readiness

The local evidence supports an isolated fictional functional pilot. A broader rollout on the measured shared container host still needs the semester worker to meet the foreground save target. The hosted Development rehearsal and hosted publication are pending authorization.

| Capability | Verified evidence | Remaining evidence |
| --- | --- | --- |
| Install, upgrade and access | Fresh and Stage 3 upgrade rehearsals on disposable PostgreSQL preserved draft and release data. The private database role, registrar routes and offline cache behaved as expected. Disabled mode retained ordinary scheduling. | Verify the five Stage 4 migrations and normal access on the authorized Development deployment. |
| Candidate, recovery and publication | The registrar adjusted and recovered the same pending version after restart. Decline preserved the starting draft. Approval replay advanced the private revision exactly once. Explicit local Publish alone changed guest and faculty responses. | Repeat the decisions with the hosted registrar session and record the release before and after the authorized publication. |
| Registrar journeys | Live desktop, touch tablet and both phone orientations covered Review, decision availability, keyboard, reduced motion, and recovery after a failed send. | Confirm the same workflow on the Development deployment. |
| File intake | Isolated HTTP and worker runs mapped the clean fixtures and held the ambiguous ones for correction. | Investigate the single overlapping PDF extraction failure and verify concurrent handling before relying on bulk intake. |
| Language and provider | Local English, Filipino and Taglish scenarios exercised target selection, follow-up, clarification, and provider failure with fakes. | Review the fictional prompts with a fluent registrar. Measure correctness, tokens, latency, and repeat behavior on an approved fictional Gemini trial. |
| Semester planning under load | The worker reached 81 of 96 parts within the trial cap. It stayed within the memory budget, and the matched weekly read p95 met the latency target. The matched builder-save p95 increased from 229.9 ms to 410.5 ms, exceeding the 20% target. | Reproduce and address save contention in the intended deployment topology, then repeat the matched workload before broad enablement. |

The read-only Supabase check used Development project `afyeuruallqplomfbhff`. It reported `ACTIVE_HEALTHY` and PostgreSQL `17.11.0.018`, with nine terms, four saved draft records and five releases. No Stage 4 Tuki tables or `planning_request` column were present. AY 2026–2027 Semester 1 had working revision 56 and published working revision 44, published 1 December 2026 at 7:11 AM Asia/Taipei. This is the observed baseline. Choose a designated fictional term for the hosted rehearsal and capture its starting revision and release separately. No hosted migration, deployment, activation, provider call, or publish occurred in this batch.

With the hosted rehearsal authorized, apply the reviewed migrations in order and deploy the application and worker to Development. Record the deployed Git revision and starting release, sign in as the registrar, stage and manually adjust a placement, and verify that guest and faculty schedules keep the starting release through decline and approval. Exercise approval replay and record the final private revision. With separate publication authorization, use **Confirm publish** and reopen Weekly Schedule as guest and faculty to verify the new release.

The local handoff is based on `10c146f761a7cec90adf0d3fbb628aa769e809f3` plus working changes. The 307-file source and test fingerprint covers `app`, `bootstrap`, `config`, `resources`, `routes`, SQL migrations, tests, Compose, the Dockerfile, dependency manifests and lockfiles, and the service worker. Its SHA-256 is `ba3d91b60f15ee6682ee4a2083df53d90c87be3d1cabd94a74c40e9ddd6a2747`.

| Final local check | Observed result |
| --- | --- |
| `composer test` on PHP 8.5.9 | 239 passed, 3,508 assertions, including the final lab-scope regressions. |
| `npm run test:browser -- --workers=3` | 211 passed and 117 configured skips after the final browser changes. |
| `npm run lint`, `npm test`, `npm run build` on Node 24.19.0 | Passed after the final frontend changes. |
| Scoped `pint --test`, `docker compose config --quiet`, `git diff --check` | Passed. |

This is the final numbered Stage 4 assignment. The hosted rehearsal remains an operational checkpoint.

### Local Docker release · 3 December 2026

Rebuilt `cisc-schedflow-app` and refreshed the official Compose service on port 8080 and the standalone Development workspace on port 8116. Both run image `9f8faf93b82d` on PHP 8.4.25 and serve `Explore-D0yi3C-l.js`. Encrypted file sessions and the temporary cache were carried forward and checked by hash. The first standalone replacement hit a name conflict while Docker was removing the old container. The rollback restored its original service and timetable. The retry freed the original name before stopping the previous container and passed the same checks. The prior official image is tagged `cisc-schedflow-app:pre-stage4` for rollback.

Both services returned HTTP 200 for `/up`, the workspace page and the map bundle. The AY 2026–2027 Semester 1 guest Class and Reserved timetable responses matched their pre-update versions byte for byte. In Chromium, a guest selected CISC Room 3 and saw IT53 on Wednesday at 8:30 AM on both ports. The editor endpoint denied guest access. Tuki stayed disabled and its guest route returned 404. The Docker inventory contained only the two application containers. No Supabase migrations or timetable publication were performed for this refresh.

The release rerun passed `npm run lint`, `npm test`, `npm run build`, `composer test` (239 tests and 3,508 assertions), `npm run test:browser -- --workers=3` (211 passed, 117 configured skips), `docker compose config --quiet` and `git diff --cached --check`.

### Supabase Development activation · 3 December 2026

Applied the five checked-in Stage 4 migrations to project `afyeuruallqplomfbhff` in one PostgreSQL transaction using the existing verified-TLS Development connection. The migration ledger contains the original five repository versions. The transaction verified row-level security on the five tables, denied browser-role table and proposal-sequence access, and checked the semester request column. All five existing releases retained the same database digest.

On port 8080, the Docker app now has `SCHEDFLOW_TUKI_ENABLED=true` and the `tuki-worker` service uses the same read-only Supabase CA mount as the app. Docker reports a healthy app and running worker. Laravel read all five Stage 4 tables. The hosted-model configuration is unset, so the pilot uses the local resolver.

All eight guest Class and Reserved timetable responses matched their pre-activation SHA-256 hashes. Guest requests to Tuki returned 401. The unused AY 2027–2028 Midyear term is the fictional rehearsal target. It began at revision 2 with no draft or release, and its guest timetable returned 404. The authenticated registrar rehearsal is pending sign-in.

### Companion release verification · 3 December 2026

For the subsequent companion release, the hosted ledger contains all five Stage 4 migrations and the three-table web runtime migration. The five Tuki tables and three web runtime tables have RLS enabled and deny browser-role reads. Seven earlier legacy scheduler migrations remain outside the hosted ledger, including the migration that drops the old booking tables. A blanket migration push would also select those files. Verify their archive and obtain the legacy retirement decision before applying them. [Legacy archive and scope](../stage1/CODE-AND-DATABASE-AUDIT.md#exact-cleanup-boundary) · [Vercel deployment](../stage3/VERCEL.md)

All 34 migrations replayed on fresh PostgreSQL 17 and on an isolated legacy upgrade fixture. Both passed the repository’s map, legacy-retirement and web runtime SQL assertions. The application passed 279 PHP tests, lint, Node tests, the production build, and 228 browser tests with 118 configured skips.

The Docker apps on ports 8080 and 8116 and their worker use the same FrankenPHP image and shared private upload volume. Both apps and the worker passed role-specific health checks. Port 8080’s file sessions were carried forward. Docker removed the old standalone 8116 container when it stopped, so its previous file sessions and temporary cache were lost. Both local web containers now persist those directories. The shared database retains the drafts and published releases.

Vercel completed the deployment of `666fc2c` to the production alias. The health endpoint and workspace returned 200, Tuki was enabled in web-only mode, and a guest received 401 on the private chat route. All eight public timetable responses on each of the three URLs matched their pre-release digests. The five release records also retained their database digest. A real guide-only Gemini call from the local app returned successfully.

Before replacing an older standalone Docker container, inspect `HostConfig.AutoRemove` and its mounts. For an auto-removing container, copy any unmounted session and cache directories while it is still running, verify the copies, then stop it. Both current local web containers use persistent volumes and have auto-removal disabled.
