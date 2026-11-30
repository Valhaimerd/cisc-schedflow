# CISC class scheduling coverage

**Active scope** Design the first Class Schedule screens with fictional meetings and click-through states. The CISC building map stays the starting point. Booking, schedule generation, conflict computation, file processing, backend communication, and Supabase are outside this design pass.

## Which classes belong in the CISC workspace

Include a class if there is at least one CISC connection through its **student section, faculty assignment, venue, or managing department**. The location of the class can be anywhere in the approved room and venue directory. A class can have several qualifying connections and still appears as one meeting across its timetables.

| CISC connection | Example | What the CISC scheduler needs to see |
| --- | --- | --- |
| CISC section | BSIT 1A takes PE at the Tennis Yard with a visiting instructor | The PE class belongs in BSIT 1A's complete week. Show the instructor and venue checks beside the proposed time. |
| CISC faculty member | A CISC instructor teaches a class in the Science Building, including a class for a partner section | Show the commitment in that instructor's week and reflect any known teaching load. |
| CISC-controlled room or venue | A partner instructor teaches a partner section in CISC Laboratory 25 | Show the booking in the venue timetable and surface constraints on that room. |
| CISC-managed class | The registrar is responsible for preparing a class while its instructor or venue is still undecided | Keep the class in the **Needs placement** list. Display which details are missing. |

Track the teaching assignment, section affiliation, venue control, and scheduling owner separately. The coverage rule determines which meetings CISC must account for. The scheduling owner or issuer determines which team prepares or confirms the meeting. When CISC prepares a meeting, show it as a CISC draft even if the room or instructor belongs to another department. When an issuer has already confirmed a service-subject meeting, show that one meeting and its priority source in the relevant views. Confirm the school's actual ownership and handoff rules before implementing them.

The registrar builds the room schedules and the off-map class schedules that affect CISC in the same workspace. A single meeting supplies the data for its room or venue, section, and faculty views. In viewing mode, guests can open room and section schedules, and signed-in faculty can open their own timetable. See the [viewing and access design](CLASS-SCHEDULE-VIEWING.md).

If PE is split into activity groups, show each group's meeting under BSIT 1A with its group label. The section view can then explain who attends each slot without treating every group meeting as a full-section class.

## Initial coverage prototype

These screens describe the first prototype. External Schedule now provides the editor entry. The assistant review scenarios remain in the design below.

1. **CISC Coverage** opens from the Class Schedule editor. Show **Needs placement**, **Waiting for confirmation**, and **Scheduled** for the selected semester. Each card shows the subject, the section, the instructor when known, and the venue when known. Show the reason it belongs in coverage, such as **CISC section** or **CISC venue**.
2. **Room / Venue**, **Faculty**, and **Section** are views of the same sample meetings. The venue picker groups CISC building rooms and **Other locations**. The Tennis Yard is searchable by name and opens its timetable from the directory. The design can link an off-map venue to a campus map later.
3. **Placement preview** shows the proposed day and time alongside the three resources it would use. Give each resource its own sample state. Use a text reason for a clash or a missing timetable so a registrar can see which resource needs attention. Existing priority occupations stay visibly fixed during the preview.

| Mock state | What to show |
| --- | --- |
| **Ready to review** | The proposed slot is marked clear for the section, instructor, and venue in the selected sample. Show the meeting in each affected timetable in the reviewed mock screen. |
| **Occupied** | Identify the conflicting resource, meeting, and time. A venue occupied by another department can block a CISC class even when the section and instructor are free. The same principle applies to a faculty or section conflict. |
| **Waiting for confirmation** | Show the specific missing information, such as the Tennis Yard timetable or the visiting instructor's availability. Keep the class visible as a proposed or unplaced item. |

## Walkthrough fixture for PE

The planned placement review uses **Physical Education** for BSIT 1A. Riley Dizon is the sample instructor and **Tennis Yard** is the proposed venue for **Wednesday, 3:00–4:00 PM**. The same meeting appears in the current public sample timetable.

- **Venue occupied.** BPEd 2A already uses the Tennis Yard for Sports Skills. The slot is blocked in the review while the section and instructor remain clear.
- **Waiting for confirmation.** Show an empty venue grid and mark the venue timetable or approval as pending. Keep PE visible in the planning list.
- **Ready to review.** The sample marks the three resources clear. Switch to a reviewed mock showing one PE meeting in **BSIT 1A**, its instructor's timetable, and **Tennis Yard** in Room / Venue.

The times, instructor assignment, and venue permissions in this walkthrough are fictional. They illustrate the screens the registrar needs to review. See the [assistant design](superpowers/specs/2026-11-28-class-scheduler-assistant-design.md) and the [frontend plan](superpowers/plans/2026-11-28-class-scheduler-assistant-frontend.md).

## External Schedule placement rules

The registrar creates class cards in **Faculty Loading Cards** using catalog selections, typed details, or both. A card with a typed off-map venue goes to **External Schedule** through its CISC section or faculty entries. The venue stays on the card and booking. A blank venue defaults to **Internal Schedule**, where room and time can be assigned together. A card with a required CISC room goes to that room’s Internal Schedule. Both editors use the shared term placements to check for conflicts. See the [workspace UI notes](WORKSPACE-UI.md#external-schedule) and the [external faculty loading plan](superpowers/plans/2026-11-28-external-faculty-loading.md).

**Tentative priority overlaps** allow the registrar to place a draft in the standard Schedule Builder. Highlight the overlapping draft block in amber and give it a visible **Tentative overlap** label. Its details identify the affected room, instructor, or section and show the external class and overlapping time. Finalizing the affected placement requires resolving the overlap or confirming that the external meeting has changed.

The sample Applied Mathematics entry remains a fixed partner booking. To see a tentative warning, place a new external class for BSIT 2A at the Tennis Yard on Wednesday from 9:00 to 10:00 AM. A Data Structures draft placed at that time shows the warning. Confirm the external booking to block subsequent overlapping placements and flag the existing draft for review.

The editor prototype accepts timed bookings. A queue for external meetings with unconfirmed times remains a design follow-up.
