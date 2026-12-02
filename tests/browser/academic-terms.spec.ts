import type { Locator, Page } from "@playwright/test";
import { academicTermMenu, academicTermPicker, chooseAcademicTerm, expect, test } from "./workspace-test";
import { academicYearLabel, semesterLabels } from "../../resources/js/explore/academic-terms";

test("the compact term picker applies a year only after a semester is chosen", async ({ page }) => {
  await page.goto("/explore");
  const picker = academicTermPicker(page);
  const menu = academicTermMenu(page);
  await expect(picker).toHaveText("2026–2027 · Sem 1", { timeout: 2000 });
  expect((await picker.boundingBox())!.width).toBeLessThan(180);
  await picker.press("Enter");
  const years = menu.getByRole("group", { name: "Academic years" });
  const semesters = menu.getByRole("group", { name: "Semesters" });
  await expect(years.getByRole("button")).toHaveText(["2025–2026", "2026–2027"]);
  await expect(years.getByRole("button", { name: "2026–2027" })).toBeFocused();
  await page.keyboard.press("ArrowUp");
  await page.keyboard.press("Enter");
  await expect(semesters.getByRole("button")).toHaveText(["First semester", "Second semester", "Midyear"]);
  await expect(picker).toHaveText("2026–2027 · Sem 1");
  await menu.getByRole("button", { name: "Back to academic years" }).click();
  await years.getByRole("button", { name: "2026–2027" }).click();
  await expect(semesters.getByRole("button")).toHaveText(["First semester"]);
  await page.keyboard.press("Escape");
  await expect(menu).toBeHidden();
  await expect(picker).toBeFocused();
  await expect(picker).toHaveText("2026–2027 · Sem 1");

  await picker.click();
  await years.getByRole("button", { name: "2025–2026" }).click();
  await semesters.getByRole("button", { name: "Second semester" }).click();
  await expect(menu).toBeHidden();
  await expect(picker).toBeFocused();
  await expect(picker).toHaveText("2025–2026 · Sem 2");
  await picker.click();
  await page.getByRole("button", { name: "Fit Center", exact: true }).click();
  await expect(menu).toBeHidden();
  await expect(picker).toHaveText("2025–2026 · Sem 2");
});

test("the term picker slides between steps and respects reduced motion", async ({ page }) => {
  await page.emulateMedia({ reducedMotion: "no-preference" });
  await page.goto("/explore");
  const picker = academicTermPicker(page);
  const menu = academicTermMenu(page);
  const years = menu.getByRole("group", { name: "Academic years" });
  const semesters = menu.getByRole("group", { name: "Semesters" });
  const activeYear = years.getByRole("button", { name: "2026–2027" });

  const slideOffset = (step: Locator) => step.evaluate((list) => {
    const animation = list.closest(".term-step")?.getAnimations()[0];
    const transform = (animation?.effect as KeyframeEffect | undefined)?.getKeyframes()[0]?.transform;
    return typeof transform === "string" ? new DOMMatrix(transform).m41 : 0;
  });

  await picker.click();
  await activeYear.click();
  expect(await slideOffset(semesters)).toBeGreaterThan(0);
  await expect(semesters.getByRole("button", { name: "First semester" })).toBeFocused();
  await menu.getByRole("button", { name: "Back to academic years" }).click();
  expect(await slideOffset(years)).toBeLessThan(0);
  await expect(activeYear).toBeFocused();

  await activeYear.press("Enter");
  await page.keyboard.press("Escape");
  await expect(picker).toBeFocused();
  await picker.press("Enter");
  expect(await slideOffset(years)).toBe(0);
  await page.emulateMedia({ reducedMotion: "reduce" });
  await activeYear.press("Enter");
  await expect(semesters.getByRole("button", { name: "First semester" })).toBeFocused();
  expect(await slideOffset(semesters)).toBe(0);
});

async function buildRequiredLab(page: Page) {
  const toggle = page.getByRole("button", { name: "Faculty Loading Cards", exact: true });
  await toggle.click();
  const builder = page.getByRole("region", { name: "Faculty Loading Cards" });
  const alex = builder.getByRole("button", { name: "Alex Reyes", exact: true });
  await alex.press("Enter");
  await builder.getByRole("button", { name: "Subject", exact: true }).click();
  await builder.getByRole("button", { name: "Computer Programming 1", exact: true }).press("Enter");
  await builder.getByRole("textbox", { name: "Section", exact: true }).fill("BSIT 1A");
  await builder.getByRole("button", { name: "Remove lab 2" }).click();
  await builder.getByRole("button", { name: "Faculty", exact: true }).click();
  await builder.getByRole("button", { name: "Target Lab 1 instructor" }).press("Enter");
  await alex.press("Enter");
  await builder.getByRole("button", { name: "Build", exact: true }).click();
  await toggle.click();
}

test("manual finalization skips untouched groups and flags a missing lab after the lecture is placed", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.clock.setFixedTime(new Date("2026-12-15T10:00:00+08:00"));
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await buildRequiredLab(page);
  const finalize = page.getByRole("button", { name: "Finalize", exact: true });
  await finalize.click();
  const warning = page.getByRole("dialog", { name: "Finalize academic term" });
  const confirm = warning.getByRole("button", { name: "Finalize", exact: true });
  await warning.getByRole("checkbox", { name: /I understand/ }).check();
  await expect(confirm).toBeEnabled();
  await expect(warning.getByRole("listitem")).toHaveCount(0);
  await warning.getByRole("button", { name: "Cancel" }).click();

  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click();
  const editor = page.getByRole("dialog", { name: "Room schedule editor" });
  const lecture = editor.getByRole("region", { name: "Premade cards" }).getByRole("button", { name: /Computer Programming 1(?!, Lab).*BSIT 1A/ });
  const grid = editor.getByRole("region", { name: "Monday to Sunday timetable" });
  await lecture.dragTo(grid.locator(".week-column").nth(6), { targetPosition: { x: 20, y: 4 } });
  await expect(grid.getByRole("button", { name: /Computer Programming 1.*Sunday/ })).toBeVisible();
  await editor.getByRole("button", { name: "Close editor" }).click();
  await finalize.click();
  await warning.getByRole("checkbox", { name: /I understand/ }).check();
  await expect(warning.getByRole("listitem").filter({ hasText: /Computer Programming 1.*BSIT 1A.*Unplaced part 1/ })).toBeVisible();
  await expect(confirm).toBeDisabled();
});

test("the registrar can close a term early only in its final month after confirmation", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  const editor = page.getByRole("switch", { name: "Editor mode" });
  const terms = page.getByRole("group", { name: "Schedule term" });
  const finalize = terms.getByRole("button", { name: "Finalize", exact: true });
  const warning = page.getByRole("dialog", { name: "Finalize academic term" });
  const confirm = warning.getByRole("button", { name: "Finalize", exact: true });
  const picker = academicTermPicker(page);
  const finalized = terms.getByText("Term finalized", { exact: true });

  await expect(page.getByRole("button", { name: "Finalize", exact: true })).toHaveCount(0);
  await editor.click();
  await finalize.click();
  await expect(warning.getByText(/December 31, 2026/)).toBeVisible();
  await expect(warning.getByText(/available during the term’s final month/)).toBeVisible();
  await expect(confirm).toBeDisabled();

  await page.clock.setFixedTime(new Date("2026-12-15T12:00:00+08:00"));
  await page.reload();
  await editor.click();
  await buildRequiredLab(page);
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click();
  const room = page.getByRole("dialog", { name: "Room schedule editor" });
  const labs = room.getByRole("region", { name: "Premade cards" });
  const lab = labs.getByRole("button", { name: /Computer Programming 1, Lab.*BSIT 1A/ });
  const grid = room.getByRole("region", { name: "Monday to Sunday timetable" });
  const sunday = grid.locator(".week-column").nth(6);
  await lab.dragTo(sunday, { targetPosition: { x: 20, y: 4 } });
  const booking = grid.getByRole("button", { name: /Computer Programming 1, Lab.*Sunday/ });
  await expect(booking).toBeVisible();
  await page.getByRole("button", { name: "Close editor" }).click();
  await finalize.click();
  await warning.getByRole("checkbox", { name: /I understand/ }).check();
  await expect(confirm).toBeDisabled();
  await expect(warning.getByRole("listitem").filter({ hasText: /Computer Programming 1.*Lecture.*Unplaced part 1/ })).toBeVisible();
  await warning.getByRole("button", { name: "Cancel" }).click();
  await expect(finalize).toBeFocused();

  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click();
  const lecture = labs.getByRole("button", { name: /Computer Programming 1(?!, Lab).*BSIT 1A/ });
  await lecture.dragTo(grid.locator(".week-column").nth(5), { targetPosition: { x: 20, y: 4 } });
  await expect(grid.getByRole("button", { name: /Computer Programming 1.*Saturday/ })).toBeVisible();
  await page.getByRole("button", { name: "Close editor" }).click();
  await finalize.click();
  await warning.getByRole("checkbox", { name: /I understand/ }).check();
  await confirm.click();
  await expect(warning).toBeHidden();
  await expect(finalized).toBeFocused();

  await page.getByRole("button", { name: "Class Builder", exact: true }).click();
  const classBuilder = page.getByRole("dialog", { name: "Class Builder", exact: true });
  await expect(classBuilder.getByText("This term is locked.")).toBeVisible();
  await expect(classBuilder.getByRole("button", { name: "Add BSIT First year section" })).toBeDisabled();
  await expect(classBuilder.getByRole("button", { name: "Save subject" })).toBeDisabled();
  await classBuilder.getByRole("button", { name: "Close Class Builder" }).click();

  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  const builder = page.getByRole("region", { name: "Faculty Loading Cards", exact: true });
  await expect(builder.getByText("This term is locked.", { exact: true })).toBeVisible();
  await expect(builder.getByRole("button", { name: "Alex Reyes", exact: true })).toBeDisabled();
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click();
  await expect(room.getByRole("button", { name: "Schedule lock" })).toBeDisabled();
  await expect(room.getByRole("button", { name: "Lock external sources", exact: true })).toBeDisabled();
  await expect(booking).toHaveAttribute("draggable", "false");
  await page.getByRole("button", { name: "Close editor" }).click();

  await chooseAcademicTerm(page, 2026, 2);
  await expect(builder.getByRole("textbox", { name: "Subject", exact: true })).toBeEnabled();
  await finalize.click();
  await expect(warning.getByText(/May 31, 2027/)).toBeVisible();
  await expect(confirm).toBeDisabled();
  await warning.getByRole("button", { name: "Cancel" }).click();
  await editor.click();
  await expect(picker).toHaveText("2026–2027 · Sem 1");
  await editor.click();
  await expect(finalized).toBeVisible();

  await chooseAcademicTerm(page, 2027, 3);
  await finalize.click();
  await expect(warning.getByText(/July 31, 2028/)).toBeVisible();
  await expect(confirm).toBeDisabled();
});

for (const { name, lastMinute, nextMinute, academicYear, semester, nextSemester } of [
  { name: "First semester", lastMinute: "2026-12-31T23:59:59+08:00", nextMinute: "2027-01-01T00:00:00+08:00", academicYear: 2026, semester: 1, nextSemester: 2 },
  { name: "Second semester", lastMinute: "2027-05-31T23:59:59+08:00", nextMinute: "2027-06-01T00:00:00+08:00", academicYear: 2026, semester: 2, nextSemester: 3 },
  { name: "Midyear", lastMinute: "2027-07-31T23:59:59+08:00", nextMinute: "2027-08-01T00:00:00+08:00", academicYear: 2026, semester: 3, nextSemester: 1 },
] as const) {
  test(`${name} becomes read-only when its final month ends`, async ({ page, isMobile }) => {
    test.skip(isMobile);
    const editor = page.getByRole("switch", { name: "Editor mode" });
    const picker = academicTermPicker(page);
    await page.clock.setFixedTime(new Date(lastMinute));
    await page.goto("/explore");
    await expect(picker).toContainText(academicYearLabel(academicYear));
    await expect(picker).toHaveAccessibleDescription(name);
    await editor.click();
    await expect(page.getByRole("button", { name: "Finalize", exact: true })).toBeEnabled();

    await page.clock.setFixedTime(new Date(nextMinute));
    await page.evaluate(() => window.dispatchEvent(new Event("focus")));
    await expect(page.getByText("Term finalized", { exact: true })).toBeVisible();
    await page.reload();
    await expect(picker).toHaveAccessibleDescription(semesterLabels[nextSemester]);
    await editor.click();
    await chooseAcademicTerm(page, academicYear, semester);
    await expect(page.getByText("Term finalized", { exact: true })).toBeVisible();
    await expect(page.getByRole("button", { name: "Finalize", exact: true })).toHaveCount(0);
  });
}
