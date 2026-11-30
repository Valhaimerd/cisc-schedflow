> **Historical record.** This page describes the earlier workspace. See the [active map-baseline tasks](../../TASKS.md).

# Academic schedule data

The current model links a versioned curriculum to academic terms, sections, subject offerings, components, instructors, and dated bookings. See [Academic Setup](ACADEMIC-SETUP.md) for operating steps and the RPC contract. See the [subject catalog](SUBJECT-CATALOG.md) for the provisional curriculum source.

## Class fields

| Field | Current meaning |
| --- | --- |
| `class_code` | Text code for the offering. Leading zeros survive. Repeated dates and lecture/lab meetings can share the same code. |
| `course` | Degree program from the resolved curriculum and section. The provisional catalog uses BSIT. |
| `subject_code` | Code of the selected approved component, such as `ITCC41` for lecture or `ITCC41A` for lab. |
| `subject_name` | Catalog-derived component name. Registrars select a component and the server derives its metadata. |
| `units` | Component credits. A lab row carries zero additional credits. Parent credits count once per offering. |
| `year_level` | Year of the section, validated against catalog placement where specified. |
| Component and parent | A lab has its own component code and an explicit parent subject link. Lecture and lab may use different rooms, times, and instructors. |
| `instructor_code` | Institutional code for a unique profile linked to a confirmed Auth account. Assignability requires an eligible active instructor. |
| Room, time, size | Stable room ID, explicit same-day start/end in Asia/Manila, and student headcount. Academic units are independent of meeting duration and workload. |

For example, BSIT year 1 offering `00123` for Computer Programming 1 can have a three-credit lecture and a zero-additional-credit lab. The components share the offering. The registrar sets each room, instructor, and meeting time.

## Roles and instructor accounts

| Role | Current access |
| --- | --- |
| Public visitor | Reads permitted published schedule fields. |
| Instructor | Reads their own allocations, including permitted drafts, and published schedules. |
| Registrar | Selects existing approved components and eligible instructors. Creates, edits, publishes, or unpublishes schedules. |
| Administrator | Configures academic terms and sections, and links or activates/deactivates instructor profiles for confirmed Auth accounts. Role grants and curriculum changes use trusted administration. |

Role combinations are explicit. Scheduling requires the registrar role. Instructor linking and catalog maintenance are outside registrar authority, and UI controls reflect server and database permissions.

Deactivation preserves the instructor profile and past assignments. Pending invitations, banned Auth accounts, and inactive profiles are ineligible for new allocations. Review future affected meetings with a registrar. Automated reassignment and editing of contact or consent data remain open.

## Offering identity and booking constraints

Section, curriculum, parent subject, and class code identify an offering. The section fixes the term. Explicit lab-parent links join lecture and lab to the correct offering. Course, title, credits, year, and placement derive from reviewed references. Unresolved electives, NSTP alternatives, `add101`, and track placements remain inactive where approval is missing.

Published room and class-instructor overlaps are rejected, including across rooms and different components. Adjacent intervals are allowed. Class meetings must fit within the term and room capacity. A weekly series saves up to 150 dated occurrences atomically, and edits address one occurrence. See [scheduling architecture](ARCHITECTURE.md#scheduling-and-visibility).

Legacy records retain their original titles and instructor references. They need explicit mapping to an approved offering and eligible account before class republishing. Department activities use a title, participant count, room, and times without academic fields.

The public projection includes approved academic display values on published records. Private contact details, consent, Auth identifiers, and drafts stay behind their role boundaries.

## Planned extensions

- **Weekly timetable and agenda.** Use class code and subject as the compact heading. Details show course, year, credits, component, instructor, and time. Refer to the [weekly timetable requirements](PRODUCT.md#planned-weekly-room-timetable).
- **Section and room-use rules.** Confirm lab subgroups, cross-year attendance, room suitability, exam capacity, and exceptions before adding enforcement.
- **CSV and PDF.** Use existing approved component and instructor identifiers, retain leading zeros, and validate provided titles and credits against the catalog. Draft staging may surface unresolved items for review. Completed allocations require resolved eligible records. Reports count subject credits once per offering. See the [exchange format](IMPORT-EXPORT.md#csv-version-1).
