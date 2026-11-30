> **Historical record.** This page describes the earlier workspace. See the [active map-baseline tasks](../../TASKS.md).

# Product scope

CISC SchedFlow is a classroom scheduler for one academic building. A shared two-floor map lets visitors find published schedules and lets authorized staff manage bookings in the same workspace. See [development status](DEVELOPMENT-STATUS.md) for evidence and [requirements traceability](REQUIREMENTS-TRACEABILITY.md) for the original proposal scope.

## Implemented workflows

- **Public map.** Select either floor and a room by pointer or keyboard, search rooms and subjects, navigate dates, and inspect published schedules. A failed data load shows unknown availability.
- **Registrar scheduling.** Use the in-workspace wizard to choose approved catalog components, an eligible instructor, a room, and meeting times. Save drafts, publish, unpublish, or edit a dated occurrence. Published room and instructor conflicts and normal capacity are checked. A bounded weekly series is supported and expands into independent dated bookings.
- **Academic setup.** Administrators manage terms and sections, and link confirmed Supabase Auth accounts to instructor profiles. Instructors view their own assignments and public schedules. The screenshot-derived catalog is provisional. See [schedule data](SCHEDULE-DATA.md).
- **Accounts.** Email/password sign-in and personal settings are implemented. Verify connected-target sign-in before release. See [account settings](ACCOUNT-SETTINGS.md).
- **PWA foundation.** Manifest, icons, and a static offline fallback are available. Device installation and update checks remain open.

## Planned weekly room timetable

Make a room's full Monday–Sunday timetable the default selection view. Use Asia/Manila week boundaries. Show Previous week, This week, Next week, and an explicit date range. Keep the map visible on desktop and preserve the selected room and canvas state across week navigation and editing.

Show days and dates across the grid and times vertically. Include weekends and meetings outside the initial visible hours. Class blocks prioritize class code, subject, and start/end time. Details retain the course, year, units, instructor, and lecture/lab distinction. Activities retain their title. Offer authorized draft selection, a keyboard-accessible agenda, and a mobile week summary with day navigation. Selecting a free slot can prefill the booking room, date, and start time.

Use weekly totals and explicit unknown or error states on the map. Show instant availability through an optional time check that leaves the full week visible. An empty schedule does not establish permission to use a room. Full-week display reads existing dated bookings, including series occurrences.

## Other planned work

- **Redesigned MFA.** Reintroduce multi-factor sign-in in a future update. The replacement design and release timing are open.
- **Room and exam rules.** Verify room data and add inventory, usage restrictions, exam capacities, and section or subgroup rules as agreed.
- **File exchange.** Add reviewed CSV and PDF workflows over the map with stable room IDs, explicit errors, draft saving, and authorized export scopes. The [file exchange specification](IMPORT-EXPORT.md) owns the proposed columns and review rules.
- **Original proposal gaps.** OCR and AI interpretation, automated room assignment, approval and versions, policy retrieval, a versioned external API, institutional settings, and audit logging require an agreed delivery baseline. See [traceability](REQUIREMENTS-TRACEABILITY.md#proposal-gaps).

## Open department decisions

- Confirm the authoritative room geometry, room capacities and equipment, permitted uses, examination rules, teaching groups, and who may approve or override scheduling decisions.
- Confirm the official BSIT curriculum version, lab applicability, elective and track mappings, NSTP alternatives, and `add101`.
- Confirm representative text and scanned schedules, policy documents, report branding, processing acceptance targets, and the release deadline.
- Confirm PWA offline requirements and the original proposal features required for evaluation.
