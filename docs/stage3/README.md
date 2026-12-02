# Stage 3 · Import / Export

The registrar should be able to correct a room in a spreadsheet and see precisely what will change before saving. A guest looking at BSIT 3C should be able to print that timetable without choosing the section again. These two journeys define the scope of Stage 3.

| Read in order | Use it for |
| --- | --- |
| [Workspace and permissions](WORKSPACE.md) | Center panel, role matrix, print layout, import review and accessible controls |
| [Files and data contracts](FILE-CONTRACTS.md) | Sheet ownership, matching, partial selections, calendar semantics and retry behavior |
| [Tools and deployment](TOOLS-AND-DEPLOYMENT.md) | Developer plugins, application dependencies, private PostgreSQL and the official Docker container |
| [Implementation plan](IMPLEMENTATION-PLAN.md) | Ordered work packages with file locations, dependencies and pass conditions |
| [Verification and evidence](VERIFICATION.md) | Repeatable tests, visual review, environment checks and outstanding limitations |

The [Stage 1 rules](../stage1/FUNCTIONAL-SPEC.md) govern cards, placements and publication. The [Stage 2 rules](../stage2/FUNCTIONAL-SPEC.md) govern published faculty views. A departmental timetable used as evidence has its own [intake contract](../CLASS-SCHEDULE-INTAKE.md). Only the verification record describes what has actually been exercised.

## Print the timetable already on screen

1. In Weekly Schedule, choose the room, venue or section and, for Reserved Schedule, the week. A signed-in faculty member can also choose a faculty timetable in the transfer panel.
2. Open **Import / Export** in the bottom navigation. Confirm the resource and publication date in the preview.
3. Select **Print timetable**. Choose a printer or **Save as PDF** in the browser's print dialog. If the semester has no release yet, the panel shows that status.

Read the weekday across the top and the time down the left. Each block spans the full meeting. Section and room appear on separate lines. A number inside a short block or parallel lab group points to its full details below the grid. A Reserved Schedule page labels each weekday with its actual date.

## Import one change as registrar

1. On an editing-size screen, select the academic year and semester. Close any open builder with unsaved changes. Open **Import / Export** and select **Import**.
2. Use **Download template** for a new dataset. To update existing records, first export their editable sheets from the current draft. Keep their IDs. For one CSV, choose its dataset in the panel.
3. Drop or choose the file and select **Review changes**. Expand a row to compare its existing and proposed values. Approve intended updates, correct a reference or skip an independent row. If another registrar changes the draft, review the file again.
4. Select **Apply to draft**. Confirm the applied, unchanged and skipped counts. Open the relevant builder to check the resulting cards or placements.
5. When the draft is ready for public use, open **Publish**, review the timetable changes and confirm. A later correction follows the same sequence.
