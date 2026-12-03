# ITSD 85 deployment verification

These observations come from local Docker and application checks on 3 December 2026. The fixture uses synthetic records. See the [commands and deployment instructions](COURSE-DEPLOYMENT.md).

| Check | Observed result |
| --- | --- |
| Clean course startup | PostgreSQL, API, worker, frontend and proxy passed their health checks. The migration and seed services exited successfully. Only the proxy exposed a host port. |
| Authentication and data | Both documented accounts signed in through Laravel. The registrar received the registrar session. The faculty account mapped to `teacher-b`. Seed data includes the private draft and a published release. |
| Deployed API | A second clean Compose project served the map, manifest, Swagger UI, its JavaScript/CSS and the complete OpenAPI document over the proxy. Chromium rendered all 53 documented operations, including the signed internal worker. Health returned HTTP 200, `status=ok`, `database=connected` and the supplied local build marker. Guest and faculty accounts could not read the registrar's cards. |
| Tuki PDF and TXT | Uploaded each original fixture into a separate registrar chat through HTTP. The real worker finished both jobs. Each review had one ready card and two ready placements. Reading the draft and published release before and after both uploads returned identical snapshots. |
| Database recovery after upgrade | Replayed all 19 scheduling migrations, including the three later Tuki storage and worker migrations, over the existing 16-migration fixture. Restored a custom-format backup to a separate empty database. All 21 application, migration and identity tables had identical row counts and sorted row digests. The sample contained nine terms, one draft, one release and one faculty account. Archive SHA-256 was `3153cde2e990a68cb9304c432ee038aa7b6f7be6faddb88f710f171eca85c19d`. Future backups have different hashes. |
| Mobile offline retry | Chromium with the mobile project opened the map, navigated to Welcome, loaded the offline fallback and returned online. Three consecutive isolated runs passed in 5.8, 4.2 and 3.2 seconds. |
| Full browser suite | The final desktop and mobile Playwright run passed all 228 executed cases, with 118 project-specific skips. |
| Backend coverage | PHP 8.4.28, PHPUnit 12.5.44 and PCOV 1.0.12 ran the merged application in an isolated Linux container. All 290 tests passed with 4,444 assertions in 2 min 33.695 s. PHPUnit measured 6,235 of 6,766 executable application lines, or **92.15%**. The 60% CI check passed on the same Clover XML. [Compressed machine-readable report](evidence/backend-clover.xml.gz) |
| PostgreSQL regression | The committed Stage 3 database assertions ran against PostgreSQL 17 in the course stack and rolled back successfully. |
| Retained backup | A second restore also matched all 21 tables. The archive copied to private local storage had SHA-256 `33e70ac8a2c73595ddb923990363b898db20941b4c7022d0358de48602f48025` both in the container and on the host. |
| CI configuration | actionlint 1.7.7 accepted the workflow, including the main-only deployment and separate Vercel check. The custom runner label is `deploy`. |
| Hosted release controls | The repository runner inventory returned zero registered self-hosted runners. Main reported `protected: false`. A dedicated machine and branch-rule access remain administrative steps. A passing local check does not attest to a remote deployment. |

The restore checked a whole synthetic SQL database. Tuki originals and secret volumes are separate recovery inputs. The shared Vercel/Supabase production data was outside this rehearsal.
