import type { Page } from "@playwright/test";
import { expect, test } from "./workspace-test";
import { buildExamCard, openAssessmentVenue } from "./exam-builder-workflow";
import { openExternal } from "./external-card-helpers";

async function openReservedEditor(page: Page) {
  await page.goto("/explore");
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await page.getByRole("switch", { name: "Editor mode" }).click();
}

test("assessment editors share a week only within the selected academic term", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await openReservedEditor(page);
  const internal = page.getByRole("button", { name: "Schedule Builder", exact: true });
  const room = page.getByRole("dialog", { name: "Room schedule editor" });
  const week = room.getByLabel("Exam week", { exact: true });
  const next = room.getByRole("button", { name: "Next exam week" });
  const close = room.getByRole("button", { name: "Close editor" });
  async function expectWeekCentered(dialog: typeof room) {
    const header = (await dialog.locator(".editor-calendar header").boundingBox())!;
    const navigation = (await dialog.getByRole("group", { name: "Exam week navigation" }).boundingBox())!;
    const lock = (await dialog.getByRole("group", { name: "Schedule editing locks" }).boundingBox())!;
    expect(navigation.x + navigation.width / 2).toBeCloseTo(header.x + header.width / 2, 0);
    expect(navigation.y + navigation.height / 2).toBeCloseTo(lock.y + lock.height / 2, 0);
    expect(navigation.x + navigation.width).toBeLessThan(lock.x);
  }
  await internal.click();
  await expectWeekCentered(room);
  await expect(room.getByText("Class suspensions", { exact: true })).toHaveCount(0);
  await next.click();
  await expect(week).toHaveValue("2026-12-07");
  await close.click();

  const year = page.getByRole("combobox", { name: "Academic year" });
  const semester = page.getByRole("combobox", { name: "Semester", exact: true });
  await semester.selectOption("2");
  await internal.click();
  await expect(week).toHaveValue("2027-03-08");
  await expect(week).toHaveAttribute("min", "2027-01-01");
  await expect(week).toHaveAttribute("max", "2027-05-31");
  const grid = room.getByRole("region", { name: "Monday to Sunday timetable" });
  await expect(grid).toBeVisible();
  await expect(grid.getByText("7:00 AM", { exact: true })).toBeVisible();
  await expect(grid.locator("time").first()).toHaveAttribute("datetime", "2027-03-08");
  await expect(grid.getByRole("button")).toHaveCount(0);
  const scope = page.getByRole("group", { name: "Schedule scope" });
  const external = page.getByRole("dialog", { name: "External Schedule" });
  const externalWeek = external.getByLabel("Exam week", { exact: true });
  await scope.getByRole("button", { name: "External", exact: true }).click();
  await expect(externalWeek).toHaveValue("2027-03-08");
  await expectWeekCentered(external);
  await expect(external.getByRole("region", { name: "Monday to Sunday timetable" })).toBeVisible();
  await expect(external.getByText("Class suspensions", { exact: true })).toHaveCount(0);
  await externalWeek.fill("2027-08-01");
  await expect(externalWeek).toHaveValue("2027-03-08");
  await scope.getByRole("button", { name: "Internal", exact: true }).click();
  await week.fill("2027-02-10");
  await expect(week).toHaveValue("2027-02-08");
  await expect(grid.locator("time").first()).toHaveAttribute("datetime", "2027-02-08");
  await close.click();

  const closeExternal = external.getByRole("button", { name: "Close External Schedule" });
  await openExternal(page);
  await expect(externalWeek).toHaveValue("2027-02-08");
  await closeExternal.click();
  await year.selectOption("2027");
  await openExternal(page);
  await expect(externalWeek).toHaveValue("2028-03-06");
  await closeExternal.click();
  await semester.selectOption("1");
  await internal.click();
  await expect(week).toHaveValue("2027-09-27");
  await close.click();

  await year.selectOption("2026");
  await internal.click();
  await expect(week).toHaveValue("2026-12-07");
});

test("the Reserved Schedule viewer shows the grid in a term without assessments", async ({ page }) => {
  await page.goto("/explore");
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await page.getByRole("combobox", { name: "Academic year" }).selectOption("2025");
  await page.getByRole("button", { name: "Weekly schedule", exact: true }).click();
  const viewer = page.getByRole("complementary", { name: "Weekly schedule" });
  const grid = viewer.getByRole("region", { name: "Monday to Sunday timetable" });
  await expect(grid).toBeVisible();
  await viewer.getByRole("combobox", { name: "Find a venue" }).selectOption({ label: "CISC Room 3" });
  const date = viewer.getByLabel("Choose a date");
  await expect(date).toHaveValue("2025-12-08");
  await expect(grid.getByText("7:00 AM", { exact: true })).toBeVisible();
  await date.fill("2026-05-28");
  await expect(date).toHaveValue("2025-12-08");
  await date.fill("2025-11-26");
  await expect(grid.locator("time").first()).toHaveAttribute("datetime", "2025-11-24");
  await expect(grid.getByRole("button")).toHaveCount(0);
});

test("Reserved Schedule starts with no legacy faculty requests", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await openReservedEditor(page);
  await page.getByRole("button", { name: "Faculty requirements", exact: true }).click();
  const panel = page.getByRole("region", { name: "Faculty requirements" });
  await expect(panel.getByText("No assessment requests yet.")).toBeVisible();
  await expect(panel.getByRole("article")).toHaveCount(0);
});

test("built assessments can locate both dated placements and remove a new draft", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await openReservedEditor(page);
  await page.getByRole("button", { name: "Built Assessment Card", exact: true }).click();
  const plan = page.getByRole("region", { name: "Built Assessment Card" });
  const locate = plan.getByRole("button", { name: "Locate", exact: true });
  const search = plan.getByRole("searchbox", { name: "Search assessment cards" });
  await expect(plan.locator(".built-card")).toHaveCount(8);
  await search.fill("ITCC43");
  await expect(plan.locator(".built-card")).toHaveCount(2);
  await plan.getByRole("button", { name: /Introduction to Computing exam.*BSIT 1A/ }).click();
  await locate.click();
  const internal = page.getByRole("dialog", { name: "Room schedule editor" });
  await expect(internal.getByRole("heading", { name: "CISC Room 3", exact: true })).toBeVisible();
  await expect(internal.getByRole("button", { name: /Introduction to Computing exam, Monday 1:00 PM/ })).toBeFocused();
  await internal.getByRole("button", { name: "Close editor", exact: true }).click();

  await search.fill("ESC31");
  await plan.getByRole("button", { name: /Computer Fundamentals and Programming exam.*BSCE 2A/ }).click();
  await locate.click();
  const external = page.getByRole("dialog", { name: "External Schedule", exact: true });
  await expect(external.getByRole("heading", { name: "BSCE 2A", exact: true })).toBeVisible();
  await expect(external.getByRole("button", { name: /Computer Fundamentals and Programming exam, Friday 8:00 AM.*Science Building/ })).toBeFocused();
  await external.getByRole("button", { name: "Close External Schedule", exact: true }).click();
  await expect(locate).toBeFocused();

  await page.getByRole("button", { name: "Assessment Card Builder", exact: true }).click();
  await buildExamCard(page.getByRole("region", { name: "Assessment Card Builder" }), { subject: "ITCC43", section: "BSIT 1A", type: "Quiz" });
  const filter = plan.getByRole("combobox", { name: "Filter assessment cards by status" });
  await filter.selectOption("unplaced");
  await expect(plan.locator(".built-card")).toHaveCount(1);
  await expect(plan.getByRole("button", { name: /Introduction to Computing quiz.*Unplaced/ })).toBeVisible();
  await plan.getByRole("button", { name: "Remove", exact: true }).click();
  await expect(plan.locator(".built-card")).toHaveCount(0);
});

test("an off-site assessment blocks an overlapping section only in its dated week", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await openReservedEditor(page);
  await page.getByRole("button", { name: "Assessment Card Builder", exact: true }).click();
  await buildExamCard(page.getByRole("region", { name: "Assessment Card Builder" }), { subject: "ITCC43", section: "BSIT 1A", type: "Quiz" });
  const room = await openAssessmentVenue(page, "CISC Room 3");
  const grid = room.getByRole("region", { name: "Monday to Sunday timetable" });
  const card = room.getByRole("region", { name: "Premade cards" }).getByRole("button", { name: /Introduction to Computing quiz/ });
  const saturday = grid.locator(".week-column").nth(5);
  await card.dragTo(saturday, { targetPosition: { x: 20, y: 89 } });
  await expect(room.getByRole("status")).toContainText(/Placement blocked.*BSIT 1A.*PATH-Fit I.*Tennis Yard/);
  await room.getByRole("button", { name: "Next exam week" }).click();
  await expect(room.getByLabel("Exam week", { exact: true })).toHaveValue("2026-12-07");
  await card.dragTo(saturday, { targetPosition: { x: 20, y: 89 } });
  await expect(grid.getByRole("button", { name: /Introduction to Computing quiz, Saturday 9:00 AM/ })).toBeVisible();
});

test("changing an assessment proctor checks overlaps and honors the schedule lock", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await openReservedEditor(page);
  await page.getByRole("button", { name: "Assessment Card Builder", exact: true }).click();
  await buildExamCard(page.getByRole("region", { name: "Assessment Card Builder" }), { subject: "ITCC41", section: "BSIT 1B", type: "Quiz" });
  const room = await openAssessmentVenue(page, "CISC Room 2");
  const grid = room.getByRole("region", { name: "Monday to Sunday timetable" });
  const card = room.getByRole("region", { name: "Premade cards" }).getByRole("button", { name: /Computer Programming 1 quiz/ });
  await card.press("Enter");
  for (let step = 0; step < 12; step++) await grid.press("ArrowDown");
  await grid.press("Enter");
  await grid.getByRole("button", { name: /Computer Programming 1 quiz, Monday 1:00 PM/ }).click();
  const proctor = room.getByRole("combobox", { name: "Proctor", exact: true });
  await proctor.selectOption("Alex Reyes");
  await expect(room.getByRole("status").filter({ hasText: /Proctor already assigned.*Alex Reyes.*Introduction to Computing/ })).toBeVisible();
  await expect(proctor).toHaveValue("");
  await proctor.selectOption("Morgan Cruz");
  await expect(proctor).toHaveValue("Morgan Cruz");
  await room.getByRole("button", { name: "Schedule lock" }).click();
  await expect(proctor).toBeDisabled();
});

test("assessment placement stays inside the selected academic term", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await openReservedEditor(page);
  await page.getByRole("button", { name: "Assessment Card Builder", exact: true }).click();
  const builder = page.getByRole("region", { name: "Assessment Card Builder" });
  await buildExamCard(builder, { subject: "ITCC43", section: "BSIT 1A", type: "Quiz" });
  const room = await openAssessmentVenue(page, "CISC Room 3");
  const grid = room.getByRole("region", { name: "Monday to Sunday timetable" });
  const card = room.getByRole("region", { name: "Premade cards" }).getByRole("button", { name: /Introduction to Computing quiz.*BSIT 1A/ });
  const week = room.getByLabel("Exam week", { exact: true });
  await week.fill("2027-05-28");
  await expect(week).toHaveValue("2026-11-30");
  await week.fill("2026-08-01");
  await expect(week).toHaveValue("2026-08-01");
  await expect(room.getByRole("button", { name: "Previous exam week" })).toBeDisabled();
  await week.fill("2026-12-31");
  await expect(room.getByRole("button", { name: "Next exam week" })).toBeDisabled();
  await card.press("Enter");
  for (let day = 0; day < 4; day++) await grid.press("ArrowRight");
  await grid.press("Enter");
  await expect(room.getByRole("status")).toContainText("Choose an assessment date in the selected term.");
  await expect(grid.getByRole("button", { name: /Introduction to Computing quiz/ })).toHaveCount(0);
  await week.fill("2026-12-07");
  await card.press("Enter");
  await grid.press("Enter");
  await expect(grid.getByRole("button", { name: /Introduction to Computing quiz, Monday 7:00 AM/ })).toHaveCount(1);
  await room.getByRole("button", { name: "Close editor" }).click();
  await page.getByRole("button", { name: "Weekly schedule" }).click();
  const viewer = page.getByRole("complementary", { name: "Weekly schedule" });
  await viewer.getByRole("combobox", { name: "Find a venue" }).selectOption({ label: "CISC Room 3" });
  await expect(viewer.getByLabel("Choose a date")).toHaveValue("2026-12-07");
  await expect(viewer.getByRole("button", { name: /Introduction to Computing quiz, Monday 7:00 AM/ })).toHaveCount(1);
});
test("a recurring class still blocks a conflicting assessment", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const toggle = page.getByRole("button", { name: "Assessment Card Builder", exact: true });
  if (await toggle.getAttribute("aria-expanded") === "false") await toggle.click();
  const builder = page.getByRole("region", { name: "Assessment Card Builder" });
  await buildExamCard(builder, { subject: "ITCC43", section: "BSIT 1A", type: "Quiz", proctor: "Alex Reyes" });
  const editor = await openAssessmentVenue(page, "CISC Room 3");
  await editor.getByLabel("Exam week", { exact: true }).fill("2026-11-23");
  const grid = editor.getByRole("region", { name: "Monday to Sunday timetable" });
  const monday = grid.locator(".week-column").first();
  const card = editor.getByRole("button", { name: /Introduction to Computing quiz.*BSIT 1A/ });
  await card.dragTo(monday, { targetPosition: { x: 20, y: 92 } });
  await expect(editor.getByRole("status")).toContainText(/Placement blocked.*Introduction to Computing/i);
  await expect(grid.getByRole("button", { name: /Introduction to Computing quiz/ })).toHaveCount(0);
});
