import type { Page } from "@playwright/test";
import { expect, test } from "./workspace-test";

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

test("manual finalization lists and blocks missing lab placements", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.clock.setFixedTime(new Date("2026-12-15T10:00:00+08:00"));
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await buildRequiredLab(page);
  await page.getByRole("button", { name: "Finalize", exact: true }).click();
  const warning = page.getByRole("dialog", { name: "Finalize academic term" });
  await expect(warning.getByText(/required lab.*unplaced/i)).toBeVisible();
  await expect(warning.getByText(/Computer Programming.*BSIT 1A/i)).toBeVisible();
  await expect(warning.getByRole("button", { name: "Finalize", exact: true })).toBeDisabled();
});

test("the registrar can close a term early only in its final month after confirmation", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  const editor = page.getByRole("switch", { name: "Editor mode" });
  const terms = page.getByRole("group", { name: "Schedule term" });
  const finalize = terms.getByRole("button", { name: "Finalize", exact: true });
  const warning = page.getByRole("dialog", { name: "Finalize academic term" });
  const confirm = warning.getByRole("button", { name: "Finalize", exact: true });
  const year = terms.getByRole("combobox", { name: "Academic year" });
  const semester = terms.getByRole("combobox", { name: "Semester" });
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
  await expect(confirm).toBeDisabled();
  await warning.getByRole("button", { name: "Cancel" }).click();
  await expect(finalize).toBeFocused();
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

  await semester.selectOption("2");
  await expect(builder.getByRole("textbox", { name: "Subject", exact: true })).toBeEnabled();
  await finalize.click();
  await expect(warning.getByText(/May 31, 2027/)).toBeVisible();
  await expect(confirm).toBeDisabled();
  await warning.getByRole("button", { name: "Cancel" }).click();
  await editor.click();
  await expect(semester).toHaveValue("1");
  await editor.click();
  await expect(finalized).toBeVisible();

  await year.selectOption("2027");
  await semester.selectOption("3");
  await finalize.click();
  await expect(warning.getByText(/July 31, 2028/)).toBeVisible();
  await expect(confirm).toBeDisabled();
});

for (const { name, lastMinute, nextMinute, academicYear, semester, nextSemester } of [
  { name: "First semester", lastMinute: "2026-12-31T23:59:59+08:00", nextMinute: "2027-01-01T00:00:00+08:00", academicYear: "2026", semester: "1", nextSemester: "2" },
  { name: "Second semester", lastMinute: "2027-05-31T23:59:59+08:00", nextMinute: "2027-06-01T00:00:00+08:00", academicYear: "2026", semester: "2", nextSemester: "3" },
  { name: "Midyear", lastMinute: "2027-07-31T23:59:59+08:00", nextMinute: "2027-08-01T00:00:00+08:00", academicYear: "2026", semester: "3", nextSemester: "1" },
]) {
  test(`${name} becomes read-only when its final month ends`, async ({ page, isMobile }) => {
    test.skip(isMobile);
    const editor = page.getByRole("switch", { name: "Editor mode" });
    const year = page.getByRole("combobox", { name: "Academic year" });
    const term = page.getByRole("combobox", { name: "Semester" });
    await page.clock.setFixedTime(new Date(lastMinute));
    await page.goto("/explore");
    await expect(year).toHaveValue(academicYear);
    await expect(term).toHaveValue(semester);
    await editor.click();
    await expect(page.getByRole("button", { name: "Finalize", exact: true })).toBeEnabled();

    await page.clock.setFixedTime(new Date(nextMinute));
    await page.evaluate(() => window.dispatchEvent(new Event("focus")));
    await expect(page.getByText("Term finalized", { exact: true })).toBeVisible();
    await page.reload();
    await expect(term).toHaveValue(nextSemester);
    await editor.click();
    await year.selectOption(academicYear);
    await term.selectOption(semester);
    await expect(page.getByText("Term finalized", { exact: true })).toBeVisible();
    await expect(page.getByRole("button", { name: "Finalize", exact: true })).toHaveCount(0);
  });
}
