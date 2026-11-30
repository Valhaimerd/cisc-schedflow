> **Historical record.** This page describes the earlier workspace. See the [active map-baseline tasks](../../TASKS.md).

# Active backlog

This page owns remaining delivery work. Use [Product](PRODUCT.md) for expected behavior, [Development Status](DEVELOPMENT-STATUS.md) for evidence, and [Requirements Traceability](REQUIREMENTS-TRACEABILITY.md) for the original proposal requirements.

## 1. Confirm the release baseline

- [ ] Record the evaluated feature set and any approved departures from the original proposal. Confirm equivalence of the current stack where the proposal names specific technologies.
- [ ] Collect authoritative room drawings, capacities, equipment data, scheduling policies, official curriculum, representative PDF/CSV samples, and approved report branding.
- [ ] Confirm class and exam rules, section and lab subgroups, room overrides, approval responsibility, and acceptance measures. See [proposal gaps](REQUIREMENTS-TRACEABILITY.md#proposal-gaps).

## 2. Verify room data and complete scheduling rules

- [ ] Verify both floors, stable room IDs, geometry and data provenance. Confirm the Conference Room capacity and verify the room-name and Conference Room migrations on the intended target.
- [ ] Model room inventory, permitted uses, accessibility/equipment, maintenance, operating hours, and archive behavior. Keep existing bookings tied to stable room IDs.
- [ ] Specify exam capacity, setup buffers, section or group overlap, and any exceptions before implementing. Reuse atomic validation across writes and provide distinct explanations for failed constraints.
- [ ] Confirm the provisional catalog, elective and track mappings, NSTP options, and `add101`. Verify instructor-only sign-in, role removal, and reassignment of future meetings after deactivation.

Acceptance covers role boundaries, concurrent overlapping writes, back-to-back bookings, room restrictions, reviewed curriculum data, and preservation of historical assignments. [Room reference](../../../public/floor-plans/README.md) · [Academic setup](ACADEMIC-SETUP.md)

## 3. Deliver the weekly workspace

- [ ] Load and display each full Asia/Manila week with complete pagination, an agenda alternative, mobile day navigation, and role-aware drafts.
- [ ] Preserve room selection and canvas state. Keep optional interval checks distinct from week totals and retain explicit loading, unknown, and error states.
- [ ] Verify Monday/Sunday and month/year boundaries, off-hours data, overlapping drafts, keyboard access, mobile layouts, and room/week persistence.

See the [weekly timetable requirements](PRODUCT.md#planned-weekly-room-timetable). The current daily view and weekly occurrence creation are already implemented.

## 4. Build schedule exchange

- [ ] Deliver the staff CSV template and authorized, complete exports. Use deterministic pagination and verify quoting, Unicode, leading-zero codes, and spreadsheet-safe text.
- [ ] Add bounded CSV upload, column and room mapping, correction, and atomic/idempotent draft saving with private source provenance.
- [ ] Produce a readable PDF timetable and date-range report using the same authorized data scope. Inspect every rendered fixture page.
- [ ] Add supported PDF extraction and page-linked correction through the shared review flow. Confirm text/scanned/mixed samples and OCR requirements before advertising compatibility.
- [ ] Decide whether to add assisted extraction or mapping. Keep deterministic validation and manual review in every path.

Verify large exports, draft privacy, failed and duplicate imports, no partial work or automatic publication, and layout accessibility. The [exchange specification](IMPORT-EXPORT.md) owns the format and acceptance scenarios.

## 5. Scope and deliver the remaining proposal modules

- [ ] Resolve separate approval roles, requests, lifecycle, versions, institutional settings, and audit requirements before finalizing data and permission models.
- [ ] Use confirmed room, exam and cohort constraints to assess automated assignment. Require review and revalidation before publication.
- [ ] Define external API clients and scopes alongside implemented modules. Add policy retrieval and cited inquiries only after approved policies and access rules are available.
- [ ] Define retention, recovery, stakeholder acceptance, and the acceptance cases for each selected module.

Maintain task links and requirement-level criteria in [Requirements Traceability](REQUIREMENTS-TRACEABILITY.md#proposal-gaps).

## Release verification and submission

- [ ] Verify the authorized Supabase target, role-based sign-in, schedule conflicts, and the [account access transition](ACCOUNT-SETTINGS.md#connected-project-rollout) on the intended release environment.
- [ ] Verify keyboard and physical-device usage, pinch, PWA installation/update, and real-data accuracy.
- [ ] Verify PHP hosting, HTTPS, production settings, backup/restore readiness, and the live URL. The [local Docker preview](../../../README.md#docker-preview) is available for demonstrations.
- [ ] Prepare sample-only registrar and instructor accounts. Obtain the approved D1–D4 PDFs, confirmed license and credits, and approved building assets.
- [ ] Record dated checks and known limitations in [Development Status](DEVELOPMENT-STATUS.md) and link confirmed submission material from the [README](../../../README.md).

## Earlier milestone references

| Earlier tasks | Current home |
| --- | --- |
| 1–4a and 17 | Implemented map, schedule and workspace evidence in [Development Status](DEVELOPMENT-STATUS.md). Remaining checks are in sections 2 and 3 above. |
| 5–7 | PWA and release acceptance in [release verification](#release-verification-and-submission). |
| 8–12 | [Schedule exchange](#4-build-schedule-exchange). |
| 13 | [Weekly workspace](#3-deliver-the-weekly-workspace). |
| 14–16 | [Academic setup](ACADEMIC-SETUP.md) and remaining verification in [room data and rules](#2-verify-room-data-and-complete-scheduling-rules). |
