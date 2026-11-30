# CISC SchedFlow system plan

SchedFlow helps the CISC registrar at Central Mindanao University plan classes and assessments from the building map. Other departments release schedules for service subjects such as Mathematics, Philosophy, and History first. The registrar uses those commitments to see when rooms, sections, and instructors are occupied before scheduling CISC classes. Priority timetables currently arrive as PDFs and Excel files, including color-coded grids.

## Who uses it

| User | Main use |
| --- | --- |
| Registrar | Review faculty submissions in **Faculty requirements**, build cards, place bookings, and review the resulting timetables. Production publication and term finalization are part of the registrar workflow. |
| Faculty | Submit class scheduling requirements, view their own assigned timetables in current and future terms, and request exam scheduling for their assigned classes once the term starts. This workflow is planned. |
| Students and guests | Browse weekly timetables by **Room / Venue** or **Section**. Students use guest access. |

Accounts are for faculty and registrar staff. The map and weekly viewer support phones. Editing is designed for desktops and supported wide-screen tablets. [Viewing and access](CLASS-SCHEDULE-VIEWING.md) · [Workspace UI notes](WORKSPACE-UI.md)

### Planned Supabase staff accounts

These email addresses are the planned Supabase Auth sign-in identifiers for staff. The frontend preview uses guest access and displays an availability notice for staff sign-in.

| Role | Email |
| --- | --- |
| Registrar | `registrar1@cisc.schedflow` |
| Faculty | `faculty1@cisc.schedflow` |
| Faculty | `faculty2@cisc.schedflow` |
| Faculty | `faculty3@cisc.schedflow` |
| Faculty | `faculty4@cisc.schedflow` |
| Faculty | `faculty5@cisc.schedflow` |
| Faculty | `faculty6@cisc.schedflow` |

## CISC coverage

Include commitments involving a CISC section, CISC faculty member, CISC-controlled venue, or CISC-managed offering. A BSIT 1A PE class at the Tennis Yard belongs in the section's week. A partner class using a CISC lab also matters because it occupies a room the registrar schedules. Record each booking once and use it in the relevant venue, section, and faculty timetables. [Coverage rules and PE walkthrough](CLASS-SCHEDULE-COVERAGE.md)

## Scheduling workflows

- **Class Schedule.** Create a card in **Faculty Loading Cards** from the subject, section, and instructor. Subjects with labs can have separate group cards and instructors. Place the cards in **Schedule Builder**. A class placement repeats on the same weekday and time throughout the term. The registrar can review faculty load and inspect the room, section, and faculty timetables. [Class Schedule workspace](WORKSPACE-UI.md#editor-preview)
- **Reserved Schedule.** Create an assessment card for a subject and section, choose its duration, and assign a proctor when known. Place it on a specific date and time. The dated timetable checks commitments for the room or venue, section, instructor, and proctor. [Reserved Schedule workspace](WORKSPACE-UI.md#reserved-schedule)
- **Internal and External.** Place CISC room bookings in **Internal**. Use **External** when the card carries an off-site venue. Both views use the same term placements to check conflicts within the active schedule type. **Locate** opens the selected booking in its editor. [External scheduling workflow](WORKSPACE-UI.md#external-schedule)
- **Term review.** Use the academic year and term controls to review First semester, Second semester, or Midyear. The preview makes closed terms read-only and offers a confirmation to finalize early during the closing month. [Term controls](WORKSPACE-UI.md#map-and-viewing-mode)

### Planned faculty submissions

Faculty submit class scheduling requirements for a term, such as subject and unit targets and preferred subjects and sections. The registrar sees these in **Faculty requirements** in Class Schedule. Once the campus date reaches the term’s starting month and the faculty member has a scheduled teaching assignment for the subject and section, they can submit an exam scheduling request. The registrar sees these requests in **Faculty requirements** in Reserved Schedule and builds and places the assessment cards. Faculty can preview their assigned schedules for future semesters and academic years as soon as those schedules are available. [Faculty requirements and exam requests](CLASS-SCHEDULE-VIEWING.md#faculty-requirements-and-exam-requests)

## Prototype boundaries

The map, weekly viewer, Class Schedule editor, and Reserved Schedule editor are available in the frontend preview. They share fictional data for First semester, AY 2026–2027. Edits and early finalization use page memory. Reloading restores the sample data. [Current workspace](WORKSPACE-UI.md)

Production sign-in, faculty submissions, persistence, publishing, official file intake, and the Schedule assistant remain planned. In production, the guest view should show approved timetables. Drafts and source documents belong in the restricted staff workflow. [Production design](superpowers/specs/2026-11-28-class-scheduler-design.md)

## Proposed delivery sequence

1. **Review the design with the registrar.** Walk through BSIT 1A PE at the Tennis Yard, a class blocked by an external commitment, and a dated assessment with a proctor clash. Confirm which decisions the system should enforce and which need registrar review. [Delivery tracker](TASKS.md) · [Pilot record](CLASS-SCHEDULE-PILOT.md)
2. **Build verified access and saved term schedules.** Add sign-in for the [planned Supabase staff accounts](#planned-supabase-staff-accounts). Enforce role permissions and server-side placement and finalization checks. Save cards and bookings and expose approved schedules through the public viewer. [Deferred production implementation plan](superpowers/plans/2026-11-28-class-scheduler-implementation.md)
3. **Pilot Class Schedule with official data.** Start with one term and one priority-timetable issuer. Verify official commitments, review clashes, and rehearse publishing and correcting a CISC schedule. Confirm how to treat periods with missing source coverage. [Priority intake contract](CLASS-SCHEDULE-INTAKE.md) · [Pilot record](CLASS-SCHEDULE-PILOT.md)
4. **Extend the live workflow.** Bring dated assessments into production after confirming exam-week policy. Add PDF and Excel adapters after reviewing representative samples. Keep suggested cards and placements subject to registrar review. [Reserved Schedule preview](WORKSPACE-UI.md#reserved-schedule) · [Schedule assistant design](superpowers/specs/2026-11-28-class-scheduler-assistant-design.md)

## Decisions to confirm with the school

- Who provisions faculty and registrar accounts, who may publish or correct schedules, and which details guests may see.
- The official academic calendar, including term close dates, holidays, and how regular classes are handled during assessment weeks.
- Which departments issue priority schedules, how revisions are verified, and which redacted PDF and Excel samples can be used to validate intake.
- Which term, issuer, and workflows are in the first live pilot, and what evidence the registrar needs to approve rollout.
