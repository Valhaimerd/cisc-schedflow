# Using Tuki on the map

### Open and move the chat

Replace the placeholder gecko with one floating **Tuki** launcher for authenticated registrars in the live scheduling workspace. Start beside the theme control and let the registrar drag it along the map or dock it to an edge. A click or tap opens the conversation. A drag only repositions it. Keep the chat clear of the selected block, builder controls and bottom navigation where the viewport permits.

Give the launcher an accessible name, visible focus and a keyboard move action with arrow keys. Escape cancels a move or closes the open chat and returns focus. Also offer a tap/click docking choice for users who cannot drag. Store only its relative screen position as a UI preference and clamp it on resize. Minimize preserves the conversation and pending review. Use the existing modal focus, outside-click, loading and reduced-motion conventions. Closing a review dialog leaves the proposal pending. Reopening Tuki returns to that proposal.

Guests and faculty have no launcher, chat history, upload access or assistant endpoints. On registrar phones and in View Mode, offer questions and a readable review summary. Direct changes, adjustments and decisions use Editor Mode on the existing supported editing layouts. An expired session requires the same registrar to sign in again before private content is restored. [Workspace access](../CLASS-SCHEDULE-VIEWING.md)

### Ask, suggest, or change

| Registrar’s words | What Tuki should do |
| --- | --- |
| “What does this card do? Why can’t I remove it?” | Explain the selected card, its placement and any linked quiz, with a link or locator to the dependency. Resolve “this” using the selection captured when the message was sent. |
| “Where could I put this BSIT 3A class?” | Show feasible slots, the checks used and the trade-offs. Leave the calendar as it is until asked to place it. |
| “Build these lecture and lab cards” or “Move the class to Tuesday” | Identify the term, actual records and requested scope. If unambiguous, stage the legal changes together and ask whether to keep them. |
| “Delete these cards” | Resolve the exact selection, count, sections and dependencies. Ask which records when ambiguous. Respect placed-card and linked-assessment protections. Unplacing or removing a dependent requires its own explicit scope. |
| “Schedule the semester using the loaded cards” | Use existing cards, show the scope and preserve fixed work. Report how many were placed and why each remaining card is unplaced. When necessary, ask if a partial result is wanted before staging it. |
| “Build a quiz from this class” | Look up the actual section, subject/component, instructor and fully placed source. Validate the date and resources. Explain which prerequisite is missing if it cannot be built. |
| “Read this PDF and put the classes on the timetable” | Extract candidates with page evidence, match existing cards, surface uncertainty and run import review. Accepted rows appear as one pending proposal in the workspace. |
| “Fix the columns in this CSV” | Preview the column mapping, original cells and suggested values. Cleaning or explaining the file alone is read-only for scheduling. Applying accepted rows creates a pending proposal. |

If the same title appears in several sections or the target card changed since selection, ask for the distinguishing section, component or term. For a broad request such as “clean this up”, first describe what would be changed. A text answer, attachment analysis, list of options, or simulation never starts a scheduling proposal by itself.

### A registrar’s review

1. The registrar asks Tuki to place an already built, eligible BSIT 3A class on Monday at 10 AM. Tuki shows **“1 placement ready for review”** and offers **Review**, **Approve**, **Decline**. The block appears in the registrar’s working timetable.
2. The registrar moves that block to 11 AM and closes Schedule Builder. Its ordinary save-on-close records a manual adjustment in this proposal. The chat still answers “What’s in that room after noon?” A request to move another block receives “Approve or decline the pending changes first. I can still help you compare slots.” The blocked instruction is never queued for later execution.
3. **Review** opens the chat’s change history with the pending batch expanded. For this block it shows the original empty slot, Tuki’s proposed 10 AM placement and the registrar’s 11 AM adjustment. Include term, scope, counts, source, before/after values, who changed each item and any unresolved rows. Group lecture/lab parts and dependent records. Allow expansion by section or room for a large batch. Show previously approved and declined batches in order. Their decisions remain in history.
4. **Approve** accepts the precise reviewed version, including 11 AM, into the private draft. **Decline** is the revert action. Its confirmation says how many Tuki changes and registrar adjustments will be discarded. Both choices are available even if the AI provider is offline. A changed review requires a fresh look before deciding.
5. The registrar can now request another change. Declining that next batch preserves the first approved batch. Publication continues through the existing **Publish** control. Closing chat, switching panels, signing out, timing out or starting another chat never counts as approval.

The pending indicator is also visible on the affected builders. If a builder still holds unsaved local changes, finish its ordinary close/save before starting or approving a proposal. Before declining, count and identify any unsaved local edits that will also be discarded. Cancelling that confirmation returns to those edits.

### What a semester review should say

Generate the Review summary in Laravel from the saved baseline, the initial proposal, the current candidate and the list of requested card parts. Lead with changes to existing bookings so the registrar can see who would have to move. Count each requested part once for coverage. A moved booking contributes once to coverage and also appears in the list of disruptions. Identify requested parts already in place, newly placed parts, and outstanding parts with their reasons.

For a fictional request covering 20 parts, including permission to move three existing bookings, the summary could read **“3 existing bookings would move. 18 of 20 requested parts have a slot. Two labs still need instructors.”** In this example the 18 consist of 15 new placements and the three moved bookings. If the registrar manually restores one of those bookings to its original slot, Review now shows two existing bookings moving and still reports 18 scheduled parts. The item history retains Tuki’s proposed move and the registrar’s reversal. Use the existing Review modal for both the summary and the item history.

### Additional capabilities worth prioritizing

| Suggested capability | Registrar benefit | Evidence Tuki should return |
| --- | --- | --- |
| Explain an empty timetable or missing assessment choice | Distinguishes an unpublished edit, wrong week, incomplete source or inactive instructor | Selected term, view/version, source card and missing condition |
| Show the impact of moving one class | Helps choose a slot with fewer disruptions | Affected room, section, faculty, lab group and linked assessment, with alternatives |
| Check readiness before publication | Finds unassigned templates, incomplete labs, duplicate import matches or unresolved external coverage | A short list of issues ranked by consequence, linked to their records |
| Compare possible section timetables | Lets the registrar choose between fewer gaps, fewer room moves or faculty preferences | Side-by-side counts, fixed commitments, and the cards that each option leaves out |
| Explain a departmental revision | Saves manual comparison between two file releases | Changed source rows, newly blocked slots, and the records that would be affected |

These start as questions or previews. The registrar chooses when a suggestion becomes a schedule change.
