# Dated Reserved Schedule placement

## Card routing

`ExamCardBuilder.vue` and `exam-card-rules.ts` route assessments by venue. An assessment with a blank venue or a recognized CISC room uses the internal placement path. The room editor assigns a mapped room when the card is placed. Typing an off-map venue routes an assessment for any section to External Schedule. A CISC room can host a partner section with an optional CISC proctor.

## Timetables

Update `Explore.vue` to share the selected assessment week and term placements between the two editors. The room editor shows the Premade cards, Rooms, and Card details panes. Reuse the Class Schedule External Schedule layout in assessment mode with a directory derived from the sections on off-map assessment cards. Show dated headings and week navigation in both assessment editors. Preserve recurring Class Schedule behavior.

Use the shared conflict checks when dropping, moving, or swapping dated external assessments. Check the venue, section, instructor, and proctor on the actual date. Preserve the ability to return an assessment to its library and enforce the shared schedule lock.

## Verification

Use Playwright on desktop to build an internal card and place it in a mapped room selected after creation. Verify off-site assessments for CISC and partner sections appear under their sections and can be placed at the saved venue. Verify the dated collision checks across both editors, the shared lock, and the existing class scheduling workflows. Record current behavior in the workspace notes and delivery tracker.
