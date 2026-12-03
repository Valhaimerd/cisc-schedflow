# CISC SchedFlow

An interactive map and scheduling workspace for the College of Information Sciences and Computing at Central Mindanao University. [Live workspace](https://cisc-schedflow.vercel.app/explore) · [API docs on the course stack](http://127.0.0.1:8185/api/docs) · [API specification](docs/03-api/openapi.yaml)

**Team SchedFlow · BSIT 4C** — Emmanuel B. Magdaraog, backend developer, and Baby Lyn A. Oinal, frontend developer. Subject instructor: Mr. Rinante M. Buntod.

## Features (by role)

| Role | What you can do |
| --- | --- |
| Student or guest | Select a room on either floor or search by venue or section. Read published classes and dated assessments on desktop or phone. |
| Faculty | Sign in to see your own published teaching timetable, submit teaching preferences and request assessments for eligible assigned classes. |
| Registrar | Build class cards, place bookings, review conflicts and faculty submissions, then publish a private term draft. Ask Tuki for scheduling help or stage supported timetable files for review. |

## Architecture

![A browser connects to Laravel. Laravel reads and writes PostgreSQL, verifies staff identity, and hands private intake jobs to a worker.](docs/diagrams/components.svg)

The workspace separates editable drafts from published releases. Laravel authorizes changes and keeps live schedules and source files on the application side. The optional Gemini integration uses approved non-sensitive inputs. [System architecture](docs/ARCHITECTURE.md) · [Tuki](docs/stage4/README.md)

## Tech stack

Laravel 13, PHP 8.4+, Vue 3, Inertia 3, TypeScript and Vite. PostgreSQL stores scheduling data. Supabase Auth verifies hosted staff credentials. The local course stack includes PostgreSQL, fictional staff identities and a private intake worker. [Composer manifest](composer.json) · [Frontend manifest](package.json)

## Run locally

With Git and Docker Desktop running:

```sh
git clone https://github.com/Valhaimerd/cisc-schedflow.git
cd cisc-schedflow
docker compose -f compose.course.yaml up -d --build --wait
```

Open the [course workspace](http://127.0.0.1:8185/explore). Stop it with `docker compose -f compose.course.yaml stop`. For a map-only preview use `docker compose up --build --detach --wait` and open [port 8080](http://127.0.0.1:8080/).

For PHP development, run `composer install` and `npm ci`. On first setup, copy `.env.example` to `.env` (`Copy-Item .env.example .env` in PowerShell), run `php artisan key:generate`, then `composer run dev`. [Local scheduling configuration](docs/stage1/LOCAL-WORKSPACE.md)

## Test

```sh
npm run lint
npm test
composer test
npm run build
npx playwright install chromium
npm run test:browser
```

Stop Vite before browser tests. Playwright starts its own Laravel server on 8100. Set `SCHEDFLOW_BROWSER_PORT` to use a different free port. [Verification records and submission checks](docs/COURSE-SUBMISSION.md)

## Deployment

The public workspace runs on Vercel with PostgreSQL and Supabase Auth. The Vercel guide covers its on-demand Tuki worker. The coursework Compose stack runs the frontend, API, database and worker together and includes a reproducible backup/restore exercise. GitHub Actions defines frontend and backend checks. [Vercel deployment guide](docs/stage3/VERCEL.md) · [Course deployment and recovery](docs/01-system-documentation/COURSE-DEPLOYMENT.md) · [Public verification status](docs/COURSE-SUBMISSION.md)

## Demo accounts

These fictional credentials belong to the local course stack at `127.0.0.1:8185`.

| Role | Username | Password |
| --- | --- | --- |
| Guest | Open the map | No account needed |
| Registrar | `registrar1@cisc.schedflow` | `Course-Registrar-85` |
| Faculty | `faculty1@cisc.schedflow` | `Course-Faculty-85` |

## Documentation

| Deliverable | Document |
| --- | --- |
| D1 | [System documentation (PDF)](docs/01-system-documentation/ITSD85_Final_BSIT4C_SchedFlow_SystemDocumentation.pdf) |
| D2 | [Illustrated user manual (PDF)](docs/02-user-manual/ITSD85_Final_BSIT4C_SchedFlow_UserManual.pdf) |
| D3 | [API reference (PDF)](docs/03-api/ITSD85_Final_BSIT4C_SchedFlow_APIReference.pdf) · [OpenAPI YAML](docs/03-api/openapi.yaml) |
| D4 | [Research paper (PDF)](docs/04-paper/ITSD85_Final_BSIT4C_SchedFlow_Paper.pdf) |
| Defense | [Slides (PDF)](docs/presentation/ITSD85_Final_BSIT4C_SchedFlow_Slides.pdf) · [Panel scoresheet for printing](docs/presentation/Panel-Scoresheet-For-Printing.pdf) · [Evaluation materials](docs/evaluation/README.md) |

[Documentation index](docs/README.md)

## License and credits

The PHP manifest declares MIT. The team still needs to confirm a standalone project license and the floor-plan source permissions. [Floor-plan credits](public/floor-plans/README.md) · [Manrope font license](public/fonts/Manrope-OFL.txt) · [Swagger UI distribution](public/vendor/)
