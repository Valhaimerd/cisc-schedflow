# Reserved Schedule exam planner

**Status** · Earlier prototype design. Official external time intake is deferred. The [workspace UI notes](../../WORKSPACE-UI.md#reserved-schedule) describe the current builder.

## Registrar workflow

**Exam Card Builder** is the authoring panel. The registrar assembles the exam type and duration, subject and section, venue, and optional proctor. They can use catalog values or type partner details. Keep the drag-and-drop tray and **Add** buttons so the same flow works with a keyboard.

**Exam Card Plans** is the selected term's list of exam cards. The existing **Needs placement** and **Scheduled** groups distinguish cards with and without a booking. **Needs proctor** is independent of placement. The search and filters use the exam card's subject, section, venue, and proctor. Selecting **Place on grid** opens the existing dated room editor with the correct premade card selected. Selecting **Locate** opens the saved week and focuses the booking.

| Registrar has | Action | Result |
| --- | --- | --- |
| An exam to schedule | Save the card with its chosen venue. Open **Place on grid**, choose the week, and drop the card. | The same card moves from **Needs placement** to **Scheduled**. |
| A partner exam with an official date and start | Use **Record confirmed external time** in the builder. | Saving writes the card and its dated booking together. The booking is marked **Confirmed external**. |
| An official date and start with the venue pending | Record the time with **Venue to confirm**. | The booking counts for the section and assigned people. It occupies a room once a venue is known. **Locate** opens the section timetable until then. |

The map remains the room entry point. Use the existing dated editor for room or venue, section, and faculty timetables. In exam mode the faculty timetable includes both teaching and proctoring assignments. Resource choices come from the selected term's exam cards and bookings. Each resource appears once, including when several cards affect it. The section and faculty views are for reviewing commitments. Placement happens in the room or venue timetable.

## Coverage and conflicts

- Include exams connected to a CISC section, catalog subject, or mapped venue. A CISC instructor or proctor assigned off site also qualifies. A partner subject and section in **CISC Laboratory 25** qualify through the room alone. A venue outside CISC with no CISC connection is outside coverage.
- Keep the current preview rule that a CISC room offers CISC faculty as proctors. At an off-site venue, select a known proctor or type a name. Each card represents one timed sitting. An exam that takes place again on a different date has a separate card.
- Compare actual calendar dates, then check overlapping room, section, instructor, and proctor commitments. Include instructor-to-proctor overlaps across rooms. Consecutive sittings can meet at the same boundary. Show the conflicting booking's date, time, and venue in feedback.
- A newly recorded official partner exam can overlap an existing CISC draft. Accept the official booking and highlight the draft for registrar review. A conflicting confirmed partner booking or proctor assignment requires resolution before saving. Any later attempt to place a draft against the official time is blocked.
- Unplacing a movable exam returns it to **Needs placement** with its details intact. A confirmed partner booking stays fixed during drag and swap. Changing its official details happens through **Exam Card Builder** and rechecks the proposed booking. Withdrawing its confirmed time keeps the card available to reschedule. The term lock blocks mutations and still allows browsing and Locate.

## Review examples

1. Record **Applied Mathematics** for **BSIT 2B** at **Science Building · Room 204**, Wednesday, December 2, 2026, from 9:00 to 11:00 AM. The same booking appears by venue, section, and any assigned proctor. It blocks an overlapping BSIT 2B sitting that Wednesday. December 9 at the same time remains available.
2. Record a partner **BS Biology 1A** exam at **CISC Laboratory 25** with partner subject details. It appears in the mapped room's dated timetable and occupies the room even without a CISC instructor or section.
3. Place an **Information Systems** exam without a proctor. It shows **Needs proctor** in **Scheduled**. Assigning a faculty member who already has a teaching or proctoring commitment that overlaps on the same date leaves the previous assignment in place.

## Preview boundary

Use Vue, TypeScript, fixtures, and in-memory term state. Apply the card-to-timetable pattern from [External scheduling from Faculty Loading Cards](../plans/2026-11-28-external-faculty-loading.md). Regular-class availability during exam periods remains a school policy decision. The preview checks exam commitments and leaves class and exam timetables separate. Project deadlines, accounts, publication, file intake, AI, and backend persistence are deferred.
