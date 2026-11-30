# Lab card builder implementation plan

Extend the Class Schedule preview so a single build can create a lecture and separately placeable labs. Keep curriculum and teaching durations in the sample catalog.

- Add explicit subject assignments to sample sections and filter the builder in both directions. Validate compatibility again when assigning a field or saving the card.
- Give the lecture and each lab its own instructor drop target. Start with two labs and allow one to three. Use the base section name for the first lab and the `x` and `y` suffixes for the next two. Keep a button alternative for keyboard users.
- Save the lecture and lab cards as a group and show each meeting as a separate card in Built cards and Premade cards. Name the lab cards with `Lab`, `Labx`, and `Laby`. Keep each lab whole. Include all lab groups in the base section timetable and use group membership when checking conflicts.
- Verify curriculum filters, drag targets, lab limits, saving and editing the group, and placement behavior in Playwright. Record the fixture assumptions with the workspace notes.
