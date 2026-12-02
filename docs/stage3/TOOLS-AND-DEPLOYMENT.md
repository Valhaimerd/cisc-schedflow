# Stage 3 tools and deployment

## What runs where

| Tool | Role in SchedFlow | Where it belongs |
| --- | --- | --- |
| OpenSpout | Stream the rows of tabular XLSX files and create multi-sheet templates. Explicitly type textual cells. Choose this path for large tables with predictable columns. | Composer dependency in the final PHP image. PHP ZIP, DOM and XMLReader must be available there. [Upstream project](https://github.com/openspout/openspout) |
| PHP CSV functions | Read quoted fields and embedded commas or line breaks. Write one dataset per CSV and preserve numeric-looking identifiers as text where the format permits. | Already in PHP. Readers and writers must agree on delimiter, enclosure, escape handling and encoding. [PHP CSV documentation](https://www.php.net/manual/en/function.fgetcsv.php) |
| sabre/vobject | Read and write iCalendar properties, event IDs, dates and supported recurrence. SchedFlow imposes its own term, resource, recurrence and event-count limits. | Composer dependency in PHP. Cache no school calendars in the browser service worker. [Calendar documentation](https://sabre.io/vobject/icalendar/) |
| Browser print CSS | Print the permitted timetable or use Save as PDF with a landscape page, headings and labeled weeks. | User's browser. The registrar's PHP container does not need a Chromium binary for interactive print. [Printing styles](https://developer.mozilla.org/en-US/docs/Web/CSS/CSS_media_queries/Printing) |
| Playwright / Chromium and Poppler | Exercise the rendered workflow, capture screenshots, produce a PDF under print media and inspect its page layout and extracted text. | Development and CI. Store fictional examples in the evidence folder. [Playwright PDF API](https://playwright.dev/docs/api/class-page#page-pdf) |
| Supabase plugin and PostgreSQL tools | Inspect the authorized Development schema, apply the reviewed migration, verify grants and compare release and draft counts. | Developer account. Application traffic continues through Laravel and the existing database connection. [Supabase RLS](https://supabase.com/docs/guides/database/postgres/row-level-security) |

The plugin directory search found the enabled Supabase integration and connected Google Drive capabilities. Google Drive or Sheets can help inspect a school-provided worksheet when permission is given. The deployed application accepts local files directly. It does not require an external spreadsheet account. Context7 and upstream documentation were used to compare readers. PhpSpreadsheet can read selected sheets and inspect formatted cells, making it a candidate for a future verified painted-grid adapter. Introduce that adapter after comparing extracted blocks to the registrar's redacted sample. [PhpSpreadsheet reader documentation](https://phpspreadsheet.readthedocs.io/en/latest/topics/reading-files/)

## Docker build and smoke check

1. Build Vue, TypeScript and the Vite manifests in the existing Node assets stage.
2. Install PostgreSQL and ZIP extensions in the PHP runtime base. Use that same base to install the locked Composer packages and run `composer check-platform-reqs --no-dev`. A successful host install on Windows PHP 8.5 cannot establish that the PHP 8.4 container can read a workbook.
3. Copy the built PHP dependencies and Vite assets into the final image. Run as `www-data`. PHP needs a writable temporary directory for uploaded files and workbook processing. Coordinate the PHP upload/post limits with the application's compressed-file, expanded-file and row limits.
4. From the repository root, run `docker compose up --build --detach --wait app`, then `docker compose ps`. The local override supplies the Development environment and CA. Preserve the named Compose project and its port binding. [Dockerfile](../../Dockerfile) · [Compose service](../../compose.yaml) · [Multi-stage build guide](https://docs.docker.com/build/building/multi-stage/)
5. Visit `http://127.0.0.1:8080/explore` as a guest. Verify the panel, visible room, draft access denial and actual print output. At the registrar boundary, exercise the same dependencies inside the runtime with a synthetic file. Distinguish verified application routes from tool-only file tests.

## Database rollout and recovery

OpenSpout 5.15.4 and sabre/vobject 4.6.1 are pinned in the [Composer lockfile](../../composer.lock). The file reader accepts up to 10 MiB for tabular CSV or XLSX and 2 MiB for ICS. Tabular limits include 5,000 data rows, 96 columns, 100,000 cells, 24 worksheets and a 32 MiB expanded workbook. A file exceeding a limit returns a validation response. Split by dataset or exact coverage and preserve the same stable IDs when handing off the next file. These are parser bounds. The measured timings in the rehearsal concern a small seven-sheet workbook. [File reader](../../app/Scheduling/TransferFiles.php) · [Calendar adapter](../../app/Scheduling/TransferCalendar.php)

Review the SQL migration in Git first. Rehearse it on a disposable database with the existing scheduling schema. Confirm the table owner, RLS, denied browser grants, expiry index, receipt uniqueness and transaction rollback. Record the schema state on either side of the rehearsal. Use the Supabase integration for the explicitly approved Development project. Verify the application can access the new table via its existing server connection.

The raw upload uses PHP's temporary file storage. A normalized review expires after 30 minutes. Apply clears its staged data on success and preserves a receipt of the accepted changes. A subsequent review prunes expired pending records. The existing deployment runs one PHP application service. The job does not require a separate file-processing container, object storage bucket or browser-facing database role.

If a build fails, keep the last healthy service available and correct the image before recreating it. An application rollback can leave the private additive table in place. If an import is rejected, fix the recorded issues and re-review the batch. A registrar reviewing a correction to their draft still uses the ordinary publication workflow. Consult [Stage 1 release handling](../stage1/DATA-AND-RELEASE.md) before any change to published data.
