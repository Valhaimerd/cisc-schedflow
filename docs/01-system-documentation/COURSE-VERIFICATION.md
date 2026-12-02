# ITSD 85 deployment verification

These observations come from local Docker and application checks on 3 December 2026. The fixture uses synthetic records. See the [commands and deployment instructions](COURSE-DEPLOYMENT.md).

| Check | Observed result |
| --- | --- |
| Clean course startup | PostgreSQL, API, worker, frontend and proxy passed their health checks. The migration and seed services exited successfully. Only the proxy exposed a host port. |
| Authentication and data | Both documented accounts signed in through Laravel. The registrar received the registrar session. The faculty account mapped to `teacher-b`. Seed data includes the private draft and a published release. |
| Database recovery | A PostgreSQL custom-format backup from the running fixture restored inside a separate, newly created database. All 21 application, migration and identity tables had identical row counts and sorted row digests. The sample contained nine terms, one draft, one release, one faculty account and 16 migration records. The verified archive SHA-256 was `7f2d7dea3bff183e4a3b25a34d34c57f61108dbf71cfc310d9cd5525327bb2d3`. Future backups have different hashes. |
| Mobile offline retry | Chromium with the mobile project opened the map, navigated to Welcome, loaded the offline fallback and returned online. Three consecutive isolated runs passed in 5.8, 4.2 and 3.2 seconds. |
| PostgreSQL regression | The committed Stage 3 database assertions ran against PostgreSQL 17 in the course stack and rolled back successfully. |
| Retained backup | A second restore also matched all 21 tables. The archive copied to private local storage had SHA-256 `33e70ac8a2c73595ddb923990363b898db20941b4c7022d0358de48602f48025` both in the container and on the host. |
| CI configuration | actionlint 1.7.7 accepted the workflow, including the main-only deployment and separate Vercel check. The custom runner label is `deploy`. |
| Hosted release controls | The repository runner inventory returned zero registered self-hosted runners. Main reported `protected: false`. A dedicated machine and branch-rule access remain administrative steps. A passing local check does not attest to a remote deployment. |

The restore checked a whole synthetic SQL database. Tuki originals and secret volumes are separate recovery inputs. The shared Vercel/Supabase production data was outside this rehearsal.
