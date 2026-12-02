import { placementScenario } from "./placement-scenario";
import type { Locator } from "@playwright/test";
import { chooseAcademicTerm, expect, test } from "./workspace-test";
import { buildLoadingCard, createPreviewSubject, facultyLoading, loadedCards, openExternal } from "./external-card-helpers";

const gridName = "Monday to Sunday timetable";
const premade = (dialog: Locator) => dialog.getByRole("region", { name: "Premade cards", exact: true });

test("class cards go to the editor for their venue", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  const builder = page.getByRole("region", { name: "Faculty Loading Cards" });
  const room = builder.getByRole("combobox", { name: "CISC room", exact: true });
  const totalTime = builder.getByRole("combobox", { name: "Total time", exact: true });
  for (const label of ["Card type", "Duration", "Total time", "External status"]) {
    await expect(builder.getByLabel(label, { exact: true })).toHaveCount(0);
  }
  const venue = builder.getByRole("textbox", { name: "Venue", exact: true });
  await expect(venue).toHaveValue("");
  await expect(venue).toHaveAttribute("placeholder", "Internal by Default");
  await expect(venue).not.toHaveAttribute("list");
  await builder.getByRole("button", { name: "Section", exact: true }).click();
  await builder.getByRole("button", { name: "BSIT 1A", exact: true }).dblclick();
  await expect(totalTime).toHaveCount(0);
  await builder.getByRole("textbox", { name: "Faculty", exact: true }).fill("Riley Dizon");
  await builder.getByRole("textbox", { name: "Subject", exact: true }).fill("Physical Education Seminar");
  await expect(room).toHaveCount(0);
  await expect(totalTime.getByRole("option")).toHaveText(["1:00", "1:30", "2:00", "2:30", "3:00"]);
  await venue.fill("  tennis   yard ");
  await builder.getByRole("button", { name: "Build", exact: true }).click();
  await expect(venue).toHaveValue("");

  await builder.getByRole("textbox", { name: "Faculty", exact: true }).fill("Avery Santos");
  await builder.getByRole("textbox", { name: "Subject", exact: true }).fill("Biology Seminar");
  await builder.getByRole("textbox", { name: "Section", exact: true }).fill("BS Biology 1A");
  await expect(room).toBeVisible();
  await expect(venue).toHaveCount(0);
  expect((await room.boundingBox())!.y).toBeCloseTo((await totalTime.boundingBox())!.y, 0);
  await expect(builder.getByRole("button", { name: "Build", exact: true })).toBeDisabled();
  await room.selectOption({ label: "CISC Laboratory 25" });
  await totalTime.selectOption({ label: "2:30" });
  await builder.getByRole("button", { name: "Build", exact: true }).click();
  const biologyCard = loadedCards(page).getByRole("button", { name: /Biology Seminar/ });
  await expect(biologyCard).toContainText("2h 30m");
  await loadedCards(page).getByRole("button", { name: "Edit", exact: true }).click();
  await expect(totalTime).toHaveValue("150");
  await builder.getByRole("button", { name: "Cancel", exact: true }).click();
  await buildLoadingCard(page, {
    subject: "Interface Design", instructor: "Alex Reyes", section: "BSEE 2A",
  });
  await buildLoadingCard(page, {
    subject: "Introduction to Computing", instructor: "Alex Reyes", section: "BSCE 2A", venue: "Educ",
  });

  const dialog = await openExternal(page);
  const sidebar = dialog.getByRole("complementary", { name: "CISC resources" });
  await expect(sidebar.getByRole("button", { name: "Tennis Yard", exact: true })).toHaveCount(0);
  await expect(sidebar.getByRole("button", { name: "Educ", exact: true })).toHaveCount(0);
  await expect(sidebar.getByRole("button", { name: "BSIT 1A", exact: true })).toBeVisible();
  await expect(sidebar.getByRole("button", { name: "Alex Reyes", exact: true })).toBeVisible();
  await expect(sidebar.getByRole("button", { name: "CISC Laboratory 25", exact: true })).toHaveCount(0);
  await expect(sidebar.getByRole("button")).toHaveCount(4);
  await expect(dialog.getByRole("heading", { name: "Custom card" })).toHaveCount(0);
  await sidebar.getByRole("button", { name: "BSIT 1A", exact: true }).click();
  const library = dialog.getByRole("region", { name: "Premade cards" });
  await expect(library.getByRole("button", { name: /Introduction to Computing/ })).toHaveCount(0);
  await library.getByRole("button", { name: /Physical Education Seminar.*Tennis Yard/ }).press("Enter");
  const grid = dialog.getByRole("region", { name: "Monday to Sunday timetable" });
  await grid.press("Enter");
  await expect(grid.getByRole("button", { name: /Physical Education Seminar, Monday.*Tennis Yard.*Confirmed external/ })).toBeVisible();
  await sidebar.getByRole("button", { name: "Alex Reyes", exact: true }).click();
  await expect(library.getByRole("button", { name: /Physical Education/ })).toHaveCount(0);
  await expect(library.getByRole("button", { name: /Interface Design/ })).toHaveCount(0);
  await expect(dialog.getByRole("combobox", { name: "CISC room for placement" })).toHaveCount(0);
  await library.getByRole("button", { name: /Introduction to Computing.*BSCE 2A.*Educ/ }).press("Enter");
  await grid.press("ArrowRight");
  await grid.press("Enter");
  await expect(grid.getByRole("button", { name: /Introduction to Computing.*Tuesday.*Educ.*Confirmed external/ })).toBeVisible();
  await dialog.getByRole("button", { name: "Close External Schedule" }).click();
  await page.getByRole("combobox", { name: "Building floor" }).selectOption("1");
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click();
  const roomEditor = page.getByRole("dialog", { name: "Room schedule editor" });
  await roomEditor.getByRole("region", { name: "Rooms", exact: true }).getByRole("button", { name: "CISC Laboratory 25", exact: true }).click();
  await expect(premade(roomEditor).getByRole("button", { name: /Physical Education/ })).toHaveCount(0);
  await expect(premade(roomEditor).getByRole("button", { name: /Introduction to Computing.*BSCE 2A/ })).toHaveCount(0);
  await expect(premade(roomEditor).getByRole("button", { name: /Interface Design.*BSEE 2A/ })).toBeVisible();
  const filter = premade(roomEditor).getByRole("combobox", { name: "Filter cards", exact: true });
  await filter.selectOption({ label: "Custom Cards" });
  await expect(premade(roomEditor).getByRole("button", { name: /Interface Design.*BSEE 2A/ })).toHaveCount(0);
  await expect(premade(roomEditor).getByRole("button", { name: /Introduction to Computing.*BSIT 1A/ })).toHaveCount(0);
  const roomGrid = roomEditor.getByRole("region", { name: gridName });
  const fixedCard = premade(roomEditor).getByRole("button", { name: /Biology Seminar/ });
  const biologyBooking = roomGrid.getByRole("button", { name: /Biology Seminar/ });
  await fixedCard.press("Enter");
  await roomGrid.press("Enter");
  await expect(biologyBooking).toHaveAccessibleName(/Monday 7:00 AM–9:30 AM/);
  await expect(fixedCard).toBeVisible();
  await expect(biologyBooking).toHaveAttribute("draggable", "true");
  await biologyBooking.dragTo(premade(roomEditor).getByRole("heading", { name: "Premade cards" }));
  await expect(biologyBooking).toHaveCount(0);
  await expect(fixedCard).toHaveAttribute("draggable", "true");
  await roomEditor.getByRole("button", { name: "CISC Laboratory 26", exact: true }).click();
  await expect(premade(roomEditor).getByRole("button", { name: /Biology Seminar/ })).toHaveCount(0);
});

test("an exact typed section becomes a catalog selection and stays selected on edit", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await placementScenario(page);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const builderToggle = page.getByRole("button", { name: "Faculty Loading Cards", exact: true });
  await builderToggle.click();
  const builder = facultyLoading(page);
  await builder.getByRole("button", { name: "Alex Reyes", exact: true }).dblclick();
  await builder.getByRole("button", { name: "Subject", exact: true }).click();
  await builder.getByRole("searchbox", { name: "Search catalog" }).fill("IT 111");
  await builder.getByRole("button", { name: "Introduction to Computing", exact: true }).dblclick();
  const section = builder.getByRole("textbox", { name: "Section", exact: true });
  await section.fill("BSIT 1B");
  await builder.getByRole("button", { name: "Build", exact: true }).click();
  await loadedCards(page).getByRole("button", { name: "Edit", exact: true }).click();
  await expect(builder.getByRole("button", { name: "Remove BSIT 1B" })).toBeVisible();
  await builder.getByRole("button", { name: "Edit", exact: true }).click();
  await builderToggle.click();
  await page.getByRole("button", { name: "Loaded Faculty Cards", exact: true }).click();

  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click();
  const library = premade(page.getByRole("dialog", { name: "Room schedule editor" }));
  await library.getByRole("combobox", { name: "Filter cards", exact: true }).selectOption({ label: "Custom Cards" });
  await expect(library.getByRole("button", { name: /Introduction to Computing.*Alex Reyes.*BSIT 1B/ })).toHaveCount(0);
});


test("the derived sidebar follows card edits, removal, and academic terms", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await placementScenario(page);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const first = { subject: "Introduction to Computing", instructor: "Sam Flores", section: "BSIT 1B" };
  await buildLoadingCard(page, { ...first, venue: "Annex Studio" });
  await buildLoadingCard(page, { ...first, subject: "Partner Workshop", instructor: "Avery Santos", venue: "Annex Studio" });

  const dialog = await openExternal(page);
  const sidebar = dialog.getByRole("complementary", { name: "CISC resources" });
  const sectionEntry = sidebar.getByRole("button", { name: "BSIT 1B", exact: true });
  const facultyEntry = sidebar.getByRole("button", { name: "Sam Flores", exact: true });
  await expect(sidebar.locator('button[aria-description="Section"], button[aria-description="Faculty"]')).toHaveCount(6);
  await sidebar.getByRole("combobox", { name: "Filter by entry type" }).selectOption("faculty");
  await expect(sectionEntry).toHaveCount(0);
  await expect(facultyEntry).toBeVisible();
  await sidebar.getByRole("combobox", { name: "Filter by entry type" }).selectOption("all");
  await sidebar.getByRole("searchbox", { name: "Search entries" }).fill("BSIT 1B");
  await expect(facultyEntry).toHaveCount(0);
  await sectionEntry.click();
  const grid = dialog.getByRole("region", { name: gridName });
  const details = dialog.getByRole("region", { name: "Card details", exact: true });
  await expect(details.getByText("Select a premade card or a block on the schedule.")).toBeVisible();
  const libraryBounds = (await dialog.getByRole("complementary", { name: "External cards", exact: true }).boundingBox())!;
  const detailsBounds = (await details.boundingBox())!;
  expect(detailsBounds.x).toBeCloseTo(libraryBounds.x, 0);
  expect(detailsBounds.y).toBeGreaterThan(libraryBounds.y + libraryBounds.height);
  const ordinary = grid.getByRole("button", { name: /Computer Programming, Tuesday/ });
  await expect(ordinary).toHaveAttribute("draggable", "false");
  await ordinary.click();
  await expect(ordinary).toHaveAccessibleName(/Room editor booking/);
  await expect(dialog.getByRole("region", { name: "Booking details" })).toHaveCount(0);
  await expect(details.getByText("Room editor booking · Read-only")).toBeVisible();
  const actions = details.getByRole("group", { name: "Selected booking actions" });
  await expect(actions).toHaveCount(0);
  const externalClass = grid.getByRole("button", { name: /Introduction to Computing, Wednesday.*Annex Studio/ });
  await premade(dialog).getByRole("button", { name: /Introduction to Computing/ }).press("Enter");
  await grid.press("ArrowRight");
  await grid.press("ArrowRight");
  await grid.press("Enter");
  await expect(externalClass).toBeVisible();
  await sidebar.getByRole("searchbox", { name: "Search entries" }).clear();
  await facultyEntry.click();
  await expect(externalClass).toBeVisible();
  await expect(premade(dialog).getByRole("button", { name: /Introduction to Computing.*scheduled/ })).toHaveAttribute("draggable", "false");
  await expect(premade(dialog).getByRole("button", { name: /Partner Workshop/ })).toHaveCount(0);
  await page.keyboard.press("Escape");

  await chooseAcademicTerm(page, 2026, 2);
  await openExternal(page);
  await expect(sidebar.getByRole("button")).toHaveCount(0);
  await page.keyboard.press("Escape");
  await chooseAcademicTerm(page, 2026, 1);
  await openExternal(page, "BSIT 1B");
  await externalClass.click();
  await expect(dialog.getByRole("region", { name: "Booking details" })).toHaveCount(0);
  await expect(details.getByRole("heading", { name: "Scheduled placements", exact: true })).toBeVisible();
  await expect(details.getByText("Sam Flores", { exact: true })).toBeVisible();
  await details.getByRole("button", { name: /Locate placement in Annex Studio/ }).click();
  await expect(externalClass).toBeFocused();
  await actions.getByRole("button", { name: "Edit card", exact: true }).click();
  const builder = facultyLoading(page);
  await builder.getByRole("button", { name: "Remove Sam Flores", exact: true }).click();
  await builder.getByRole("button", { name: "Faculty", exact: true }).click();
  await builder.getByRole("button", { name: "Morgan Cruz", exact: true }).dblclick();
  await builder.getByRole("button", { name: "Edit", exact: true }).click();
  await openExternal(page, "BSIT 1B");
  await expect(facultyEntry).toHaveCount(0);
  await externalClass.click();
  await expect(premade(dialog).getByRole("button", { name: /Introduction to Computing.*Morgan Cruz/ })).toBeVisible();
  await dialog.getByRole("button", { name: "Unplace booking", exact: true }).click();
  await expect(externalClass).toHaveCount(0);
  await page.keyboard.press("Escape");

  const loaded = loadedCards(page);
  await loaded.getByRole("button", { name: /Introduction to Computing.*Annex Studio/ }).click();
  await loaded.getByRole("button", { name: "Remove", exact: true }).click();
  await openExternal(page, "BSIT 1B");
  await expect(externalClass).toHaveCount(0);
  await expect(premade(dialog).getByRole("button", { name: /Partner Workshop/ })).toBeVisible();
  await page.keyboard.press("Escape");
  await loaded.getByRole("button", { name: /Partner Workshop/ }).click();
  await loaded.getByRole("button", { name: "Remove", exact: true }).click();
  await openExternal(page);
  await expect(sectionEntry).toHaveCount(0);
});

test("the room chooser requires three non-CISC fields and placement enforces CISC coverage", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await placementScenario(page);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const dialog = await openExternal(page);
  await expect(dialog.getByRole("button", { name: "Add an Entry", exact: true })).toHaveCount(0);
  await expect(dialog.getByRole("button", { name: "Delete Entry", exact: true })).toHaveCount(0);
  await expect(premade(dialog).getByRole("button", { name: "Add card", exact: true })).toHaveCount(0);
  await dialog.getByRole("button", { name: "Close External Schedule" }).click();
  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  const builder = facultyLoading(page);
  for (const label of ["Faculty", "Subject", "Section"]) {
    await expect(builder.getByRole("textbox", { name: label, exact: true })).not.toHaveAttribute("list");
  }
  const build = builder.getByRole("button", { name: "Build", exact: true });
  await expect(build).toBeDisabled();
  const faculty = builder.getByRole("textbox", { name: "Faculty", exact: true });
  const section = builder.getByRole("textbox", { name: "Section", exact: true });
  const venue = builder.getByRole("textbox", { name: "Venue", exact: true });
  await faculty.fill("Avery Santos");
  const room = builder.getByRole("combobox", { name: "CISC room", exact: true });
  await expect(room).toHaveCount(0);
  await builder.getByRole("textbox", { name: "Subject", exact: true }).fill("Field Workshop");
  await section.fill("   ");
  await expect(room).toHaveCount(0);
  await expect(build).toBeDisabled();
  await venue.fill("Annex Studio");
  await section.fill("BS Biology 1A");
  await expect(room).toBeVisible();
  await expect(venue).toHaveCount(0);
  await expect(build).toBeDisabled();
  await faculty.fill("  Alex   Reyes  ");
  await expect(room).toHaveCount(0);
  await expect(venue).toHaveValue("");
  await expect(build).toBeDisabled();
  await expect(builder.getByRole("alert")).toContainText("CISC faculty can only teach CISC subjects.");
  const subject = builder.getByRole("textbox", { name: "Subject", exact: true });
  await expect(subject).toBeDisabled();
  await expect(subject).toHaveAttribute("aria-invalid", "true");
  await builder.getByRole("button", { name: "Subject", exact: true }).click();
  const catalog = builder.getByRole("region", { name: "Component catalog" });
  const subjectSlot = builder.getByRole("group", { name: "Subject", exact: true });
  await builder.getByRole("searchbox", { name: "Search catalog" }).fill("IT 111");
  await catalog.getByRole("article", { name: "Introduction to Computing", exact: true }).dragTo(subjectSlot);
  await expect(builder.getByRole("alert")).toHaveText("Choose an active section for this catalog subject.");
  await expect(build).toBeDisabled();
  await builder.getByRole("button", { name: "Remove Introduction to Computing", exact: true }).click();
  await builder.getByRole("button", { name: "Remove Alex Reyes", exact: true }).click();
  await faculty.fill("Avery Santos");
  await subject.fill("Field Workshop");
  await room.selectOption({ label: "CISC Room 3" });
  await build.click();
  await expect(loadedCards(page).getByRole("button", { name: /Field Workshop/ })).toBeVisible();
  await buildLoadingCard(page, { subject: "Introduction to Computing", section: "BSIT 1B", instructor: "Alex Reyes" });

  await openExternal(page);
  await expect(dialog.getByRole("complementary", { name: "CISC resources" }).getByRole("button")).toHaveCount(4);
  await page.keyboard.press("Escape");
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click();
  const roomEditor = page.getByRole("dialog", { name: "Room schedule editor" });
  const grid = roomEditor.getByRole("region", { name: gridName });
  await premade(roomEditor).getByRole("button", { name: /Field Workshop/ }).press("Enter");
  await grid.press("ArrowDown");
  await grid.press("Enter");
  await expect(roomEditor.getByRole("button", { name: /Field Workshop,.*Monday 7:30 AM–8:30 AM/ })).toBeVisible();
});

test("a CISC subject requires a CISC instructor regardless of entry order", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  const builder = facultyLoading(page);
  const faculty = builder.getByRole("textbox", { name: "Faculty", exact: true });
  const subject = builder.getByRole("textbox", { name: "Subject", exact: true });
  const build = builder.getByRole("button", { name: "Build", exact: true });
  await faculty.fill("Avery Santos");
  await subject.fill("  it 95  ");
  await expect(faculty).toBeDisabled();
  await expect(faculty).toHaveAttribute("aria-invalid", "true");
  await expect(builder.getByRole("alert")).toHaveText("CISC subjects require CISC faculty.");
  await expect(build).toBeDisabled();
  await subject.clear();
  await expect(faculty).toBeEnabled();
  await faculty.clear();
  await builder.getByRole("button", { name: "Subject", exact: true }).click();
  await builder.getByRole("button", { name: "Research Methods for IT", exact: true }).dblclick();
  await expect(faculty).toBeDisabled();
  await expect(faculty).toHaveAttribute("placeholder", "Needs CISC faculty");
  await builder.getByRole("button", { name: "Faculty", exact: true }).click();
  await builder.getByRole("button", { name: "Alex Reyes", exact: true }).dblclick();
  await builder.getByRole("button", { name: "Section", exact: true }).click();
  await builder.getByRole("button", { name: "BSIT 3C", exact: true }).dblclick();
  await expect(build).toBeEnabled();
  await build.click();
  await expect(loadedCards(page).getByRole("button", { name: /Research Methods for IT.*Alex Reyes/, pressed: true })).toBeVisible();
});

test("external placements block a new overlap in the room editor", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await placementScenario(page);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await buildLoadingCard(page, { subject: "Partner PE", venue: "Tennis Yard" });
  const external = await openExternal(page, "BSIT 2A");
  await premade(external).getByRole("button", { name: /Partner PE/ }).dragTo(external.locator(".week-column").nth(2), {
    targetPosition: { x: 20, y: 89 },
  });
  const booking = external.getByRole("region", { name: gridName }).getByRole("button", { name: /Partner PE.*Wednesday 9:00 AM–10:00 AM.*Tennis Yard.*Confirmed external/ });
  await expect(booking).toBeVisible();
  await booking.press("Space");
  const scope = page.getByRole("group", { name: "Schedule scope" });
  const internalScope = scope.getByRole("button", { name: "Internal", exact: true });
  const externalScope = scope.getByRole("button", { name: "External", exact: true });
  const externalGrid = external.getByRole("region", { name: gridName });
  await expect(externalGrid).toHaveAttribute("aria-describedby", "week-placement-instructions");
  await internalScope.click();
  await externalScope.click();
  await expect(booking).toBeVisible();
  await expect(externalGrid).not.toHaveAttribute("aria-describedby", "week-placement-instructions");
  await internalScope.click();
  const standard = page.getByRole("dialog", { name: "Room schedule editor" });
  const standardWednesday = standard.getByRole("region", { name: gridName }).locator(".week-column").nth(2);
  await standard.getByRole("button", { name: /Data Structures, Part 1 of 3/ }).dragTo(standardWednesday, { targetPosition: { x: 20, y: 89 } });
  await expect(standard.getByRole("status").filter({ hasText: /Placement blocked.*BSIT 2A.*Partner PE.*Tennis Yard/ })).toBeVisible();
});

test("external placement rejects instructor, room, and section conflicts across the term", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await buildLoadingCard(page, { subject: "Data Structures", instructor: " alex   reyes ", section: "BSCE 2A", venue: "Tennis Yard" });
  await buildLoadingCard(page, { subject: "Room conflict check", venue: "Science Building · Room 204" });
  await buildLoadingCard(page, { subject: "Section conflict check", venue: "Tennis Yard" });
  const external = await openExternal(page, "Alex Reyes");
  const library = premade(external);
  const grid = external.getByRole("region", { name: gridName });
  const cases = [
    { title: "Data Structures", resource: "Alex Reyes", day: 0, y: 67, conflict: /Placement blocked.*instructor Alex Reyes.*BSIT 1A.*Introduction to Computing.*CISC Room 3.*Monday 9:00 AM–11:00 AM/i },
    { title: "Room conflict check", resource: "BSIT 2A", day: 1, y: 265, conflict: /Placement blocked.*venue Science Building.*Room 204.*BSCE 2A.*Computer Fundamentals and Programming.*Tuesday 1:00 PM–4:00 PM/i },
    { title: "Section conflict check", resource: "BSIT 2A", day: 2, y: 155, conflict: /Placement blocked.*section BSIT 2A.*Data Structures and Algorithms.*Jamie Lim.*CISC Room 2.*Wednesday 10:30 AM–12:30 PM/i },
  ];
  for (const { title, resource, day, y, conflict } of cases) {
    await external.getByRole("complementary", { name: "CISC resources" }).getByRole("button", { name: resource, exact: true }).click();
    await library.getByRole("button", { name: new RegExp(title) }).dragTo(grid.locator(".week-column").nth(day), { targetPosition: { x: 20, y } });
    await expect(external.getByRole("status")).toContainText(conflict);
    await expect(grid.getByRole("button", { name: new RegExp(title) })).toHaveCount(0);
  }
  await library.getByRole("button", { name: /Section conflict check/ }).dragTo(grid.locator(".week-column").nth(1), { targetPosition: { x: 20, y: 177 } });
  await expect(grid.getByRole("button", { name: /Section conflict check.*Tuesday 11:00 AM–12:00 PM/ })).toBeVisible();
});

test("external split cards update together and keep unplaced pieces after reopening", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await buildLoadingCard(page, { subject: "Introduction to Computing", instructor: "Alex Reyes", section: "BSCE 2A", venue: "Annex Studio" });
  await createPreviewSubject(page, "Interface Design", "DEMO IT 315", 2);
  const external = await openExternal(page, "Alex Reyes");
  const library = premade(external);
  const grid = external.getByRole("region", { name: gridName });
  await library.getByRole("button", { name: /Introduction to Computing/ }).click();
  await library.getByRole("button", { name: "Split in 2" }).click();
  await expect(library.getByRole("button", { name: /Part 1.*1h 30m/ })).toBeVisible();
  await library.getByRole("button", { name: "Merge" }).click();
  await library.getByRole("button", { name: "Split in 3" }).click();
  for (const [index, day] of [0, 1, 3].entries()) {
    await library.getByRole("button", { name: new RegExp("Part " + (index + 1) + " of 3") }).dragTo(grid.locator(".week-column").nth(day), { targetPosition: { x: 22, y: 1 } });
  }
  const monday = grid.getByRole("button", { name: /Introduction to Computing.*Monday 7:00 AM–8:00 AM.*Annex Studio/ });
  await expect(monday).toBeVisible();
  await expect(library.getByRole("button", { name: "Merge" })).toBeDisabled();
  await monday.click();
  await external.getByRole("button", { name: "Edit card", exact: true }).click();
  const builder = facultyLoading(page);
  const edit = builder.getByRole("button", { name: "Edit", exact: true });
  const venue = builder.getByLabel("Venue", { exact: true });
  await expect(venue).toBeDisabled();
  await expect(venue).toHaveValue("Annex Studio");
  await expect(venue).toBeDisabled();
  await builder.getByRole("button", { name: "Remove Introduction to Computing", exact: true }).click();
  const subject = builder.getByRole("textbox", { name: "Subject", exact: true });
  await expect(subject).toBeDisabled();
  await builder.getByRole("button", { name: "Remove Alex Reyes", exact: true }).click();
  await expect(subject).toBeEnabled();
  await subject.fill("DEMO IT 315");
  await builder.getByRole("button", { name: "Faculty", exact: true }).click();
  await builder.getByRole("button", { name: "Alex Reyes", exact: true }).dblclick();
  await edit.click();
  await openExternal(page, "Alex Reyes");
  const updated = grid.getByRole("button", { name: /Interface Design.*Annex Studio/ });
  await expect(updated).toHaveCount(3);
  await expect(updated.first()).toHaveAccessibleName(/Monday 7:00 AM–8:00 AM/);
  await updated.first().click();
  const placements = external.getByRole("region", { name: "Card details" }).getByRole("list", { name: "Scheduled placements" });
  await expect(placements.getByRole("listitem")).toHaveCount(3);
  await expect(library.getByRole("group", { name: "Interface Design parts" }).getByRole("button")).toHaveCount(3);
  await external.getByRole("button", { name: "Unplace booking" }).click();
  await expect(updated).toHaveCount(2);
  await expect(library.getByText("2 of 3 placed")).toBeVisible();
  await expect(library.getByRole("button", { name: /Part 1 of 3/ })).toHaveAttribute("draggable", "true");
  await updated.first().click();
  await external.getByRole("heading", { name: "Alex Reyes", exact: true }).click();
  await expect(updated.first()).toHaveAttribute("aria-pressed", "false");
  await expect(external.getByRole("group", { name: "Selected booking actions" })).toHaveCount(0);
  await page.keyboard.press("Escape");
  await openExternal(page, "Alex Reyes");
  await library.getByRole("combobox", { name: "Filter cards" }).selectOption("partial");
  await library.getByRole("button", { name: /Part 1 of 3/ }).press("Enter");
  await grid.press("Enter");
  await expect(updated).toHaveCount(3);
  await expect(grid.getByRole("button", { name: /Interface Design.*Confirmed external/ })).toHaveCount(3);
});
