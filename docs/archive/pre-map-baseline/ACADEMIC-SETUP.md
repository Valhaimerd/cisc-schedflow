> **Historical record.** This page describes the earlier workspace. See the [active map-baseline tasks](../../TASKS.md).

# Academic setup and allocation contracts

Academic setup requires a connected Supabase project with the reviewed [SQL migrations](../../../supabase/migrations/) applied. Check migration history on the target before setup. For installation steps, see the [README](../../../README.md#run-locally). The [provisional catalog transcription](SUBJECT-CATALOG.md) has a typed reference (`lib/curriculum.ts`) and repeatable seed (`supabase/catalog-seed.sql`) that preserves existing definitions.

## Administrator setup

1. Sign in with an account holding the administrator role and open **Academic setup** in `/explore`.
2. Create the department's actual academic term: name, semester, first date and last date. No term dates are inferred from the current calendar.
3. Create its actual class sections, specifying year level and an optional single track per section. A track selection does not activate unresolved elective mappings.
4. Create/invite and confirm instructor accounts through Supabase Authentication administrator access. In **Instructor accounts**, enter the existing account email, institutional instructor code and display name, then select Active. Pending, banned and inactive accounts cannot receive new allocations.
5. To deactivate an existing profile, submit the same email/code/name with Active unchecked. Past meetings remain readable; registrars must review future affected meetings. Banned accounts can still be deactivated. Profiles are never deleted by this operation.

Use the guarded administrator bootstrap (`supabase/admin/provision-initial-administrator.sql`) for the approved initial account on the confirmed target. The bootstrap is separate from migrations and grants administrator and registrar roles to its intended account. The academic migration mapped old staff memberships to registrar. Grant additional roles explicitly through trusted administration.

Administrator privileges alone do not allow scheduling. Combined roles must be assigned explicitly. Registrars cannot link instructor accounts, insert profiles, change catalog definitions or grant roles. Instructors can sign in and view their own private allocations plus published schedules, with no schedule mutation controls.

## Registrar workflow

Use **New booking** in the explorer. The Class step selects term, section, class code, approved subject, lecture/main or linked lab, and an active instructor account. Course, title, credits and placement derive from the selection. Class codes are text and retain leading zeros. Lecture and lab use the same section, parent subject and class code to resolve one offering; their instructors and rooms can differ.

Choose explicit dates/times, room and draft/publication state in the remaining steps. Weekly series expand into at most 150 dated meetings. All dates must fit within the academic term, and any published room or instructor conflict rejects the complete batch. Back-to-back intervals are allowed. Editing changes one occurrence. Saving selects its room and floor on the map.

Labs carry zero additional credits; the parent's credits count once per offering, regardless of meetings. No workload totals or meeting durations are inferred from units. Lab room suitability and subgroup rules still require department confirmation. Department activities are explicitly separate: a title, room and dated times, without invented subject metadata or instructor allocations.

Legacy bookings remain visible with their existing titles. They are not matched automatically to subjects or accounts. They can be unpublished, but editing/republishing as a class requires explicit mapping through the wizard. Existing published history stays readable.

## Database / RPC contract

`save_class_booking` is an authenticated, registrar-only RPC. Arguments:

| Argument | Meaning |
| --- | --- |
| `p_id` | Existing booking UUID for single-occurrence editing, otherwise null |
| `p_section` | Existing section UUID, which resolves term/curriculum/year/track |
| `p_parent`, `p_component` | Exact catalog codes; lab must link explicitly to this parent |
| `p_class_code` | Text offering code, 1–40 trimmed characters |
| `p_instructor` | Active profile UUID linked to a confirmed, unbanned instructor account |
| `p_room`, `p_size`, `p_published` | Room ID, positive class headcount and publication boolean |
| `p_slots` | JSON array of 1–150 `{ "start": "2031-01-06T09:00:00+08:00", "end": "2031-01-06T10:00:00+08:00" }` values |

Returns the number of saved meetings. Offering resolution and every meeting save share the same transaction. The offering identity is section + curriculum + parent subject + class code; the section already fixes the term. A failed request leaves no new offering or partial meeting rows. Posted title/units/year cannot overwrite canonical metadata, including through direct REST writes.

`provision_instructor(p_email, p_code, p_name, p_active)` is an authenticated administrator-only RPC. It returns the profile UUID and links an existing Auth account, preserving profile identity on later changes. It never creates an Auth user or converts a legacy name into an account by guessing.

The [internal action contract](ARCHITECTURE.md#internal-action-contract) defines response handling. Validation errors identify invalid selections, term bounds or account eligibility. PostgreSQL `23P01` maps to a room or instructor conflict. A failed batch reports that no classes were saved. Unexpected errors use a generic retry message.

The existing six columns in `published_schedule` are preserved. Appended public fields are `kind`, `class_code`, `course`, `units`, `subject_code`, `subject_name`, and `year_level`. Drafts, account UUIDs, phone numbers and consent data are excluded. Base booking reads stay private: registrars see all permitted rows; instructors see their own assignments. Legacy API clients creating free-text classes must migrate to the new class contract or the explicit activity path.

## Verification and remaining scope

Run relevant [project checks](../../../README.md#test). The psql wrapper (`tests/database.sql`) runs the academic suite in a rolled-back transaction on a migrated test target. It uses temporary synthetic fixtures. See [verification](DEVELOPMENT-STATUS.md#verification) for the opt-in live concurrency test.

The curriculum is provisional. Elective placeholders, add101, NSTP alternatives and track placements remain inactive until reviewed. CSV/PDF import/export, the full Monday–Sunday timetable, series-wide editing and instructor-only browser acceptance remain separate tasks.
