# Development status

The welcome page and full-viewport public map now use Vue 3 with Inertia. Former staff links redirect to the map. Room selection highlights the SVG overlay. The current editor demonstrates cross-department classes with fictional, in-memory schedules. The frontend Schedule assistant is planned. [Workspace notes](WORKSPACE-UI.md) · [Class Schedule delivery tracker](TASKS.md)

## Verification

These results describe the map-only baseline. Record assistant verification in the [active delivery tracker](TASKS.md) as frontend work is completed.

- **Local application.** Lint, room geometry, Laravel route tests, and the production build passed. The 10 Playwright checks covered both floors, room selection, keyboard focus, mouse and touch gestures, welcome navigation, and the offline reconnect page.
- **Docker preview.** The rebuilt image serves the welcome page and map on port 8080. The container health endpoint passed.
- **Isolated database.** Fresh replay and upgrade checks passed on PostgreSQL 17 with Supabase role and Auth fixtures. The checks verified browser access removal, seed cleanup, preservation of historical data, and the retained room and overlap constraints. [SQL verification](../tests/map-baseline-database.sql)
- **Hosted Supabase.** The cleanup migration awaits target confirmation, review of affected data, and a verified backup. [Cleanup plan](superpowers/plans/2026-11-27-map-only-workspace.md#4-clean-up-the-retired-supabase-setup)

Earlier results describe the previous scheduling workspace. [Pre-reset verification record](archive/pre-map-baseline/DEVELOPMENT-STATUS.md#verification)
