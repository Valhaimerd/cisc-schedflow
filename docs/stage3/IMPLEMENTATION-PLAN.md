# Stage 3 implementation and maintenance plan

The transfer panel connects two existing workflows. A guest prints the approved timetable they are viewing. A registrar compares files with a saved term, applies the selected changes to the private draft and uses Publish for public release. Use this sequence when extending or rehearsing the implementation. Recorded results are in [verification and evidence](VERIFICATION.md).

## 1. Establish roles and runtime

**Inputs.** The selected academic term, visible resource, published release, saved draft revision, authenticated role and supported editing viewport. Record an example before changing the interface. Use a department-provided redacted file when working on a new source layout.

**Implementation.** Inspect the existing [publication](../../app/Scheduling/PublishTerm.php), [faculty release](../../app/Scheduling/FacultyRelease.php), [editor writes](../../app/Scheduling/TermWrites.php) and [map workspace](../../resources/js/pages/Explore.vue). Install the pinned PHP file libraries in the [Dockerfile](../../Dockerfile) using the runtime PHP base. Keep Chromium and Poppler on the test side.

**Pass condition.** Composer's no-development platform check passes on container PHP. The web user can read and produce an actual workbook. The guest baseline has a published room or section that can be compared after deployment. [Runtime procedure](TOOLS-AND-DEPLOYMENT.md)

## 2. Read one timetable version and print it

**Depends on step 1.** Add the read route in [web routes](../../routes/web.php). [TransferTimetable](../../app/Scheduling/TransferTimetable.php) resolves scope, role, view and version inside the server. [TransferTimetableController](../../app/Http/Controllers/Scheduling/TransferTimetableController.php) validates parameters and selects a writer. The existing release checkpoint includes the term calendar on new publications. Guest data never needs the underlying cards or identities.

**Interface.** Mount [TransferPanel](../../resources/js/explore/TransferPanel.vue) in the Faculty requirements center slot. Pass selection from the weekly view. [Timetable controls](../../resources/js/explore/TransferTimetable.vue) read the permitted options and preview; [print layout](../../resources/js/explore/TransferPrint.vue) paginates by resource, schedule and assessment week. A registrar can combine schedules and select more than one resource.

**Place a booking on paper.** Use the weekly view's Monday–Sunday order and 7 AM–7 PM half-hour slots. For a recurring class, use its scheduled weekday. For an assessment, derive the weekday and week from its calendar date and check that date against the selected version's semester boundaries. Merge only the slots before the booking's end. Give overlapping lab groups separate subcolumns within their day. Use numbered details below the grid for bookings whose text would distort the time scale. [Print grid](../../resources/js/explore/print-timetable.ts)

**Verify.** Run the transfer cases in [PublicationTest](../../tests/Feature/Scheduling/PublicationTest.php). Request another scope, role and stale version directly. Check unauthorized requests, empty released rooms, unreleased terms, faculty teaching/proctor duplication and publish-time calendar bounds. Print a selected section by keyboard. Inspect text and pagination in the resulting PDF.

Compare the last edge of a 9:30–11:30 class with the first edge of an 11:30 booking. Check an assessment whose stored weekday disagrees with its actual date in a week spanning two months. Compare the printed day with the weekly view, Excel, CSV and ICS. Include a guest print of a published meeting with faculty fields omitted. [Browser regressions](../../tests/browser/transfer-panel.spec.ts)

## 3. Write and read actual files

**Depends on step 1.** Define the seven sheets, their stable IDs, metadata and template instructions in [TransferData](../../app/Scheduling/TransferData.php). [TransferFiles](../../app/Scheduling/TransferFiles.php) owns tabular parsing, literal output, limits and temporary downloads. [TransferCalendar](../../app/Scheduling/TransferCalendar.php) owns calendar events, IDs, bounded weekly recurrence, dates and unsupported-event diagnostics. Keep file formats independent of database writes.

**Interface.** [Editable export](../../resources/js/explore/TransferDataExport.vue) requests row counts, makes the revision visible to the download code and limits CSV to one selected table. A registrar exporting the timetable for a particular section uses the timetable resource picker. A registrar exporting the underlying editable records selects sheets.

**Verify.** Run [TransferFilesTest](../../tests/Unit/TransferFilesTest.php). Reopen the byte streams. Check an empty workbook template, a literal formula-like value, a multiline CSV field, campus time, stable placement identity, a holiday exception and an unsupported override. Re-upload the exported files through the HTTP review route in step 6.

## 4. Compare a proposed import

**Depends on steps 2 and 3.** Add the private [review receipts](../../supabase/migrations/20261201140049_stage3_transfer_batches.sql), [departmental scope table](../../supabase/migrations/20261201140052_stage3_transfer_sources.sql) and [receipt reference index](../../supabase/migrations/20261201140143_stage3_transfer_source_receipt_index.sql). Apply locally before Development. Use [database assertions](../../tests/stage3-database.sql) to check the receipt constraints and denied browser grants.

**Implementation.** [TransferDataRows](../../app/Scheduling/TransferDataRows.php) classifies updates and preserves source coordinates. [TransferDataImport](../../app/Scheduling/TransferDataImport.php) exercises proposed changes inside a savepoint. Review rolls that savepoint back. [TransferDataChanges](../../app/Scheduling/TransferDataChanges.php) resolves the program, section, faculty, room, class part or assessment source. [TransferDataSource](../../app/Scheduling/TransferDataSource.php) compares a complete departmental file only within its declared scope and version.

**Interface.** [TransferImport](../../resources/js/explore/TransferImport.vue) holds the file, chosen rows, header mappings, corrections and explicit approvals. Expand issues inline, keep the selection when switching tabs and provide a downloadable issue list. Re-review a correction before Apply.

**Verify.** Review the same subject across two sections, a conflicted room, a removed parent row and an older departmental release. Confirm review leaves live schedule rows untouched. Confirm a complete handoff that omits a class with a dependent assessment identifies the blocked withdrawal. [Import tests](../../tests/Feature/Scheduling/TransferDataTest.php)

## 5. Apply a selection and publish separately

**Depends on step 4.** [TransferDataController](../../app/Http/Controllers/Scheduling/TransferDataController.php) binds the receipt to the registrar, session, term and expected revision. Re-run the selected rows under the existing [term write lock](../../app/Scheduling/TermWrites.php). Reuse [Class Builder writes](../../app/Scheduling/ClassSetupWrites.php) and [schedule rules](../../app/Scheduling/DraftRules.php). Commit draft state and receipt together. A normal file omission leaves the existing record in place.

**Order.** Apply programs and sections, subjects, class cards, class placements, assessment cards and dated placements. This lets a newly placed class provide the eligible source for a quiz in the same workbook. Catalog changes that take effect across later terms retain the editor's revision behavior.

**Verify.** An exact retry returns the first receipt. A different retry or stale revision returns 409. A selected dependent with an unchecked parent cannot partially commit the batch. Publish a fixture, correct it, check the guest's old time and then explicitly publish the correction. Verify a linked quiz survives. [HTTP contracts](FILE-CONTRACTS.md#http-contract)

## 6. Rehearse and deploy

**Depends on steps 1–5.** Run lint, Node tests, Laravel tests, the Vite build and Playwright. Compare any broad-suite failures against an isolated pre-panel frontend. Inspect desktop and phone screenshots, and extract text from the actual printed PDF.

Run the [disposable Docker rehearsal](../../tests/rehearsal/stage3.mjs) through real HTTP and PostgreSQL. After database verification, apply any pending reviewed migrations to the authorized Supabase Development project. Rebuild the official Compose service and verify a real guest print at port 8080. Compare the shared draft/release counts with their pre-deployment values.

**Departmental acceptance.** Obtain a redacted painted-grid workbook and confirm its legend, terms, venue ownership and correction convention before adding a layout-specific reader. Use the supplied print example to confirm preferred paper size, margins and density. Record these decisions beside the verified examples. [Evidence](VERIFICATION.md)
