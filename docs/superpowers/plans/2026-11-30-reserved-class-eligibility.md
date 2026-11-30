# Reserved Schedule eligibility implementation plan

**Goal** Build the Reserved Schedule catalog and assessment fixtures from class cards with active instructors and completed placements in the same term.

- [x] Derive eligible section and subject pairs in `resources/js/explore/assessment-catalog.ts`. Join saved class cards to their placements. Collapse repeat placements, sections sharing a subject, and lab groups sharing a component in the appropriate catalog. Verify these cases in `tests/browser/prototype-term-data.spec.ts`.
- [x] Use those pairs for both catalog directions and typed input in `resources/js/explore/ExamCardBuilder.vue`. Recheck eligibility on save in `resources/js/pages/Explore.vue` and on new or moved placements in the two schedule editors. Existing assessment records stay available for review or removal when their source class loses eligibility. Verify term switching, mismatches, duplicates, and placement transitions in `tests/browser/exam-card-builder.spec.ts`.
- [x] Replace the live legacy assessment fixtures in `resources/js/pages/Explore.vue` with cards built from eligible class pairs. Put example assessments in CISC rooms and outside CISC through the existing placement functions. Validate all slots against recurring classes in `tests/browser/prototype-term-data.spec.ts`. Verify both schedule views and the public timetable in Playwright.
