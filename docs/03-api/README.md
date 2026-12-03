# SchedFlow API reference

Open `/api/docs` on the running application to browse the supported operations and their example payloads. The UI loads Swagger UI 5.36.0 and the specification from the same origin. All example identifiers and accounts are fictional.

- [OpenAPI 3.0.3 specification](openapi.yaml)
- [Printable API reference for D1 Appendix B](ITSD85_Final_BSIT4C_SchedFlow_APIReference.pdf)
- [Course export at the alternate required path](../api/openapi.yaml)

## Read a public schedule

Use `GET /api/v1/terms` to find a visible term ID, then `GET /api/v1/terms/{term}/weekly?mode=schedule&page=1&limit=20` for its published meetings. Each versioned collection returns `data` and `meta`. Supply `q` to search, or a documented field such as `-start` to sort in descending order. An unpublished timetable returns an empty collection and a null release ID when the term is public.

## Edit the private draft

1. Send `GET /api/v1/auth/session` and retain the session cookie and returned `csrfToken`. Use `Accept: application/json` throughout.
2. Send `POST /api/v1/auth/login` as JSON with `email` and `password`. Include the cookie and `X-CSRF-TOKEN`. Keep the new session cookie and token returned after sign-in.
3. Use `GET /api/v1/terms/{term}/cards` or `/placements` to read the current revision. The query requires registrar access. POST creates a resource with a client-supplied ID, PUT replaces the selected item and DELETE removes it. Each write checks the session, CSRF token, revision, term status, locks and scheduling rules.
4. For POST or PUT, send `{"expectedRevision":8,"data":{…}}` with a valid object from the reference. DELETE accepts `{"expectedRevision":8}` and returns the next revision in `X-Schedule-Revision`. Use the revision returned by the previous write. Resolve a 409 by refreshing the draft and reviewing the changes.
5. Review the private draft in the registrar workspace before publishing. End the session with `DELETE /api/v1/auth/session` and the current CSRF header.

The placement resource uses zero-based weekday and meeting-part numbers. Monday is day 0. Start times use local decimal hours, and card parts specify duration in minutes. Laravel derives the end time. Academic dates describe the local semester calendar.

## Monitor and reproduce

The scheduled worker calls `POST /internal/tuki/{task}` for `work` or `prune`. This service-to-service endpoint verifies a fresh signature, timestamp and nonce. The signing key stays on the worker and API hosts. The final D3 page documents the caller and response statuses.

`GET /api/health` checks the configured database and returns HTTP 200 when the check succeeds or 503 when it fails. The response includes the running build version. Set `APP_VERSION` to the deployed commit SHA. The Vercel commit SHA is the fallback, followed by `development` for an unversioned local run.

Scheduling HTTP request records go to standard error with method, route template and status. Successful requests use the info level, client errors use warning and server errors use error. `SCHEDFLOW_REQUEST_LOG_LEVEL` controls the minimum level. Routes carry placeholders so the log retains neither resource identifiers nor user input.

After editing `docs/03-api/openapi.yaml`, run `npm ci`, install Playwright Chromium with `npx playwright install chromium` and run `node scripts/export-api-reference.mjs`. The exporter produces the PDF and synchronizes the alternate submission path required by sections 6.5 and 10.3 of the course guidelines. The canonical file uses the JSON-compatible form of YAML. Run `php vendor/bin/phpunit --filter SchedulingApiTest` to verify the route inventory, session checks, CRUD and health contract.

The bundled viewer comes from the published `swagger-ui-dist@5.36.0` package. Its licenses are included in `public/vendor/swagger-ui`. [Swagger UI installation](https://swagger.io/docs/open-source-tools/swagger-ui/usage/installation/) · [OpenAPI 3.0.3](https://spec.openapis.org/oas/v3.0.3.html)
