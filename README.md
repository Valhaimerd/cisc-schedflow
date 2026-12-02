# CISC SchedFlow

CISC SchedFlow serves a public, interactive map of the two-floor CISC building at Central Mindanao University. The [system plan](docs/PRODUCT.md) explains how the workspace supports weekly class schedules and dated assessments.

- **Live URL** · [SchedFlow workspace](https://cisc-schedflow.vercel.app/explore)
- **Website routes** · [Architecture](docs/ARCHITECTURE.md#website-routes)
- **Team** · SchedFlow, BSIT 4C
- **Adviser/Instructor** · MR. BUNTOD, RINANTE

| Team member | Project role |
| --- | --- |
| Magdaraog, Emmanuel B. | Backend Developer |
| Oinal, Baby Lyn A. | Frontend Developer |

## Map baseline

Explore both floors, highlight rooms, pan, zoom, and fit the building in view. The floor plans are illustrative. See the [delivery backlog](docs/TASKS.md).

## Architecture

Laravel serves the welcome page and building map through Inertia. Both pages use Vue 3 and TypeScript, built with Vite. Supabase provides the database foundation. [Architecture](docs/ARCHITECTURE.md)

## Run locally

### Docker preview

With Docker Desktop running, start the app from the repository root:

```powershell
docker compose up --build --detach --wait
```

Open the [building map](http://127.0.0.1:8080/) or [welcome page](http://127.0.0.1:8080/welcome). The preview uses built assets and listens only on this computer. Run `docker compose stop` to stop it. Set `SCHEDFLOW_PORT` before starting if you need a different port.

The container generates a temporary application key when none is set. The local preview can open the building map without Supabase credentials.

### Local PHP and Node.js

Install PHP 8.4+, Composer 2, Node.js 24, and npm. PHP requires Laravel's standard extensions, including cURL, OpenSSL, mbstring, XML, and fileinfo.

From the repository root in PowerShell, install the dependencies:

```powershell
composer install
npm ci
```

For first-time setup when `.env` is absent:

```powershell
Copy-Item .env.example .env
php artisan key:generate
```

Keep the existing `.env` and application key when restarting. Start Laravel and Vite:

```powershell
composer run dev
```

Open the [building map](http://localhost:8000/) or [welcome page](http://localhost:8000/welcome). Ctrl+C stops both processes. If you need a separate Laravel port, run `php artisan serve --port=8001` and `npm run dev` in separate terminals, then open port 8001. Port 5173 serves Vite assets.

### Supabase foundation

The map renders from checked-in floor plans and room definitions and runs without a Supabase connection. The repository keeps its [Supabase configuration](supabase/config.toml), with reset seeding disabled, and [SQL migration history](supabase/migrations/). The cleanup migration has been rehearsed on isolated PostgreSQL. Review the hosted cleanup against the [revised scheduling scope](docs/PRODUCT.md) before confirming the target, affected data, and backup. See the [database cleanup plan](docs/superpowers/plans/2026-11-27-map-only-workspace.md#4-clean-up-the-retired-supabase-setup).

## Test

With dependencies installed and a local application key configured:

```powershell
npm run lint
npm test
composer test
npm run build
```

Build assets and stop Vite before running browser tests. Install Chromium once:

```powershell
npx playwright install chromium
npm run test:browser
```

Playwright starts its own Laravel preview on port 8100 and tests desktop and mobile layouts. Linux CI hosts that need browser system libraries can use `npx playwright install --with-deps chromium`. See [verification status](docs/DEVELOPMENT-STATUS.md#verification).

## Deployment

Use a PHP 8.4+ host with HTTPS and the document root set to `public/`. Build the release assets and install production PHP packages:

```sh
composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build
```

Set `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, the HTTPS `APP_URL`, and a stable `APP_KEY`. Keep `storage/` and `bootstrap/cache/` writable. Persist file sessions and cache across restarts, or configure shared storage when running multiple instances.

For the Vercel container setup, use the [three-role deployment guide](docs/stage3/VERCEL.md).

The live Vercel container serves the workspace. Use the [production deployment guide](docs/stage3/VERCEL.md) for its database, runtime settings, role checks and on-demand Tuki worker. The local Docker app and worker also support private file intake and whole-semester planning.

## Documentation and D1–D4 PDFs

Start with the [documentation index](docs/README.md).

| Deliverable | Official title | Approved PDF |
| --- | --- | --- |
| D1 | Pending confirmation | Pending |
| D2 | Pending confirmation | Pending |
| D3 | Pending confirmation | Pending |
| D4 | Pending confirmation | Pending |

## License and credits

The [PHP manifest](composer.json) declares MIT. A standalone project license and copyright attribution remain pending confirmation.

- Team SchedFlow and adviser MR. BUNTOD, RINANTE.
- Manrope by the Manrope Project Authors, distributed under the [SIL Open Font License](public/fonts/Manrope-OFL.txt).
- The floor-plan source attribution and permission remain to be confirmed. See the [floor-plan reference](public/floor-plans/README.md).
