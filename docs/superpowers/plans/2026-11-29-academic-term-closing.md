# Academic term closing implementation plan

## Calendar and access

- Use campus month boundaries for First semester in August through December, Second semester in January through May, and Midyear in June and July. The last month stays open through its last day.
- Offer the previous and current academic years in View Mode and the adjacent future year in Editor Mode. View Mode lists terms through the current term. Editor Mode lists every term in its available years. Keep published and editor sample fixtures tied to First semester of AY 2026–2027.
- Regression checks cover the View Mode cutoff, Midyear, and the change from December to January.

## Closing and editing

- Show a term lock next to the term selectors in Editor Mode. During the selected term's final month, allow early closure after showing the date and receiving explicit confirmation. Once closed, the selected term is read-only across card builders and timetable editors.
- Keep the reversible schedule pause for open terms. Use the shared term state to disable controls and guard writes, including after the month changes. Early closures stay in page memory in this frontend preview.
- Regression checks cover eligibility, confirmation and cancellation, read-only controls, independent terms, and the exact date cutoff. Verify the term controls on desktop and supported tablets and update the workspace guide and delivery tracker.
