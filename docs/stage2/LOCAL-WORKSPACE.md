# Stage 2 local workspace

Apply the [faculty workspace migration](../../supabase/migrations/20261201100000_stage2_faculty_workspace.sql) after the Stage 1 release checkpoint, followed by the [assessment request dates migration](../../supabase/migrations/20261201101500_stage2_assessment_request_dates.sql). Provision the intended account bindings before enabling `SCHEDFLOW_FACULTY_ENABLED=true` alongside `SCHEDFLOW_SCHEDULING_ENABLED=true`. For Compose, use the ignored `.env.docker` and rebuild with `docker compose up --build --detach --wait app`. The standard Development map runs at `http://127.0.0.1:8080`. [Stage 1 setup](../stage1/LOCAL-WORKSPACE.md)

## Development accounts

The six confirmed Development accounts from `faculty1@cisc.schedflow` through `faculty6@cisc.schedflow` map in order to Alex Reyes, Jamie Lim, Morgan Cruz, Riley Dizon, Sam Flores, and Taylor Aquino. This alphabetical mapping is for the Development roster. Keep passwords in local credentials. A new term needs its approved active roster memberships before faculty can save preferences or requests for it.

Configure each binding in the private `scheduling.faculty_accounts` table using the confirmed Supabase Auth UUID, normalized email, and stable roster ID. Sign-in checks the verified Auth UUID against the binding. Disable access by removing the binding or disabling the feature. New releases freeze faculty-role identities with the approved meetings. Development releases 14 and 17 had their verified instructor identities added from the matching release checkpoints. Older releases without verified identities still support their room and section views.

## Scheduling endpoints

Requests use the shared Laravel session. Writes require the CSRF token. Responses remain private and non-cacheable. Existing weekly and session routes retain their current shapes for guests and registrars, with additive role and planning fields. Future timetable visibility is evaluated for the signed-in audience.

| Endpoint | Purpose |
| --- | --- |
| `POST /schedules/session` | Verify the registrar or a bound faculty account and return role information and a new CSRF token. |
| `GET /schedules/terms` | Return visible timetable terms and any additional advance-planning terms available to the faculty account. |
| `GET /schedules/terms/{term}/weekly?mode=all` | Return approved meetings. Faculty receive instructor and proctor identities when recorded in the release. |
| `GET /schedules/terms/{term}/faculty-requirements` | Return the member’s own preferences, sources, and requests, or the registrar’s overview for the term. Faculty request status is `requested` until the linked assessment appears in the term’s approved release, then it is `published`. Each registrar request includes `placed` for its linked assessment and `alreadyBuilt` for an existing linked or matching assessment. |
| `POST /schedules/terms/{term}/commands` with action `build-assessment-request` | Create and link one assessment using the term’s `expectedRevision` and input fields `requestId` and `expectedRequestRevision`. Return the updated editor draft. Stale revisions return 409. Duplicate or ineligible requests return 422. |
| `PUT …/faculty-requirements/preferences` | Save ranges and catalog choices with the expected preference revision. |
| `PUT …/faculty-requirements/planning` | Set advance teaching-preference planning as a registrar. The workspace does not expose this control. |
| `POST …/faculty-requirements/requests` | Submit a request from an eligible teaching assignment. Optional `preferredStartDate` and `preferredEndDate` use `YYYY-MM-DD` within the term. A start alone requests one day. |
| `PUT` or `DELETE …/faculty-requirements/requests/{id}` | Edit or withdraw an owned, unlinked request with its expected revision. An edit can send both dates as `null` to choose any date. Omitted date fields preserve the saved preference. |
| `PUT …/faculty-requirements/requests/{id}/card` | Link a matching assessment card as registrar with its expected request revision. |

The server returns `401` when staff authorization is missing, `404` for hidden terms or unavailable owned records, `409` for stale revisions or conflicting links, and `422` for invalid targets, choices, or assessment eligibility. [Verification scenarios](FUNCTIONAL-SPEC.md#implementation-sequence-and-acceptance-scenarios)

## Verification

- An isolated PostgreSQL 17 instance accepted the Stage 1 scheduling migrations followed by Stage 2. The faculty tables have row-level security and grant no direct reads to the authenticated browser role.
- The scheduling feature tests cover account binding, role separation, the future-term publication gate, private preferences and stale revisions, separate lab loads, assessment eligibility, and registrar linking.
- The Development account for Alex Reyes shows the class and quiz from release 17. The current working draft has different assignments, so the assessment request list offers no sources for that account. A populated test fixture exercises the request form without changing the Development draft or published timetable.
