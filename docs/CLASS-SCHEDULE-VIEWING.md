# Class Schedule viewing and access

**Active scope** The weekly timetable overlay opens as Guest on the CISC map. Sign-in, personal faculty timetables, faculty submissions, publication, permissions, and backend communication remain deferred.

## Who sees what

| Viewer | Timetable views | What the view shows |
| --- | --- | --- |
| Guest or student | **Room / Venue** and **Section** | Browse approved class timetables directly. Choose a section such as BSIT 1A to see its whole week, including classes outside the CISC map. Students use the guest view. |
| Signed-in faculty | **Room / Venue**, **Section**, and **My schedule** | See their own assigned class meetings within CISC coverage, including off-map classes and schedules available for future semesters and academic years. The personal view identifies the instructor from their account. |
| Registrar | **Editor mode** for building schedules and viewing mode for review | Prepare meetings in CISC rooms and at external venues when they affect CISC. Review the same class from its venue, faculty, and section timetables. |

Public views show the approved subject, section or group, day, time, and venue. Instructor names can appear on individual public class entries if approved for display. **My schedule** is the personal faculty timetable, with access tied to the signed-in identity in the future implementation. Drafts, priority source files, student identifiers, and rosters stay in restricted workflows.

## Weekly overlay with Editor mode off

The floating overlay shows the recurring Monday–Sunday class timetable for the selected term. Its heading names the active floor, room, venue, or section. The timetable view switch and selector sit below it. The academic year and semester controls stay at the bottom right, and switching views preserves the active term.

- **Room / Venue.** Choose a room or external venue with bookings to see its weekly timetable. Selecting a CISC room on the map opens **Weekly schedule** and highlights the room. Choose **Tennis Yard** to see off-site PE and select the booking for location details.
- **Section.** Use **Find a section** to choose a program section such as **BSIT 1A**. Show all approved weekly meetings for that section across rooms and venues, independent of the map's current floor. BS Biology bookings are available through **Room / Venue**, and the weekly section picker omits BS Biology. Include a concise venue label on each block and use the details overlay for its full location. When a class is split by activity group, display the group label so students can identify the relevant slot.
- **My schedule (planned).** The signed-in faculty view will add this choice to the weekly overlay. Open the active instructor's weekly assignments and show the instructor's name as context. Faculty can select future academic years and semesters to see their own assignments when available, even before exam requests open for the term. Retain the public views as alternate choices. When that session ends, return to a guest timetable and clear the personal selection.

Keep the viewer read-only. On narrow screens, reuse the existing one-overlay-at-a-time behavior. Use a visible empty state such as **No published classes for BSIT 1A** so an empty timetable identifies its selected scope.

## Faculty requirements and exam requests

This workflow is planned for signed-in faculty and the registrar. The preview uses sample data for both **Faculty requirements** panels. [Workspace UI notes](WORKSPACE-UI.md#editor-preview)

- **Class scheduling requirements.** Faculty can submit scheduling requirements for a selected term while the registrar is planning it. Class Schedule shows each faculty member’s subject and unit targets, preferred subjects and sections, and assigned load in the registrar’s **Faculty requirements** panel.
- **Exam scheduling requests.** Faculty can request an assessment for a subject and section they are scheduled to teach in the selected term. Reserved Schedule shows requests in the registrar’s **Faculty requirements** panel, grouped by faculty with the assessment type, subject, section, and duration. A new request shows **Requested**. A linked assessment card changes it to **Card built**. The registrar places that card on a specific date and time.
- **When requests open.** Use the Philippine campus date and the selected academic year. Requests open on the first day of the term’s starting month and remain available while the term is active. First semester starts in August. Second semester starts in January and Midyear in June of the following calendar year. Before the opening date or without a matching scheduled assignment, faculty cannot submit an exam request. For example, eligible faculty can request an exam for Second semester of AY 2026–2027 starting January 1, 2027. They can view that timetable earlier as soon as their assignments are available. [Term controls](WORKSPACE-UI.md#map-and-viewing-mode) · [Reserved Schedule](WORKSPACE-UI.md#reserved-schedule)

## One meeting built by the registrar

The registrar creates or records the class once, with the subject, term, section or group, instructor, venue, and time. Each valid placement is visible immediately in Weekly schedule and in the applicable room, section, and faculty timetables in Schedule Builder. These fictional schedules use page memory and reload to the seed. See the [CISC coverage rule](CLASS-SCHEDULE-COVERAGE.md) for which classes belong in the workspace.

## Click-through acceptance

1. Open the map as a guest. Switch the weekly overlay from **Room / Venue** to **Section**, pick **BSIT 1A**, and see the sample PATH-Fit I meeting at the Tennis Yard on Wednesday from 3:00 to 5:00 PM.
2. Select the class to see its location. Switch to **Room / Venue** and choose **Tennis Yard** to see the same booking.

The recurring sample classes belong to First semester, AY 2026–2027. See the [frontend plan](superpowers/plans/2026-11-28-class-scheduler-assistant-frontend.md).
