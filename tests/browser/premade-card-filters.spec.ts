import { buildExamCard, openAssessmentVenue } from "./exam-builder-workflow";
import { expect, test } from "./workspace-test";

for (const mode of ["Class Schedule", "Reserved Schedule"] as const) {
  test(`${mode} filters the Internal premade cards by section and faculty`, async ({ page, isMobile }) => {
    test.skip(isMobile, "Editor mode requires a wide viewport.");
    const reserved = mode === "Reserved Schedule";
    await page.goto("/explore");
    if (reserved) await page.getByRole("button", { name: mode, exact: true }).click();
    await page.getByRole("switch", { name: "Editor mode" }).click();
    if (reserved) {
      await page.getByRole("button", { name: "Assessment Card Builder", exact: true }).click();
      await buildExamCard(page.getByRole("region", { name: "Assessment Card Builder" }), {
        subject: "ITCC43", section: "BSIT 1A", type: "Quiz", proctor: "Jamie Lim",
      });
    }

    const editor = await openAssessmentVenue(page, "CISC Room 3");
    const library = editor.getByRole("region", { name: "Premade cards", exact: true });
    const cards = library.locator(".library-list").getByRole("button");
    const section = library.getByRole("combobox", { name: "Filter cards by section", exact: true });
    const faculty = library.getByRole("combobox", { name: "Filter cards by faculty", exact: true });
    const status = library.getByRole("combobox", { name: "Filter cards", exact: true });
    const search = library.getByRole("searchbox", { name: "Search cards" });
    const booking = editor.getByRole("region", { name: "Monday to Sunday timetable" }).getByRole("button", {
      name: reserved ? /Introduction to Computing exam, Monday 1:00 PM/ : /Introduction to Computing, Monday 9:00 AM/,
    });
    await expect(booking).toBeVisible();
    await expect(section.getByRole("option", { name: "BSIT 1A", exact: true })).toHaveCount(1);
    await expect(faculty.getByRole("option", { name: "Alex Reyes", exact: true })).toHaveCount(1);
    await expect(status.getByRole("option", { name: "Custom Cards", exact: true })).toHaveText("Custom Cards");
    await section.selectOption({ label: "BSIT 1A" });
    await faculty.selectOption({ label: "Sam Flores" });
    await expect(cards).toHaveCount(0);
    await expect(booking).toBeVisible();

    if (reserved) {
      await faculty.selectOption({ label: "Jamie Lim" });
      await expect(cards).toHaveCount(1);
      await expect(cards.first()).toHaveAccessibleName(/Introduction to Computing quiz/);
    }

    await faculty.selectOption({ label: "Alex Reyes" });
    await status.selectOption("placed");
    await expect(cards).toHaveCount(2);
    await search.fill("ITCC43A");
    await expect(cards).toHaveCount(1);
    await expect(cards.first()).toHaveAccessibleName(/ITCC43A/);
    await status.selectOption({ label: "Custom Cards" });
    await expect(cards).toHaveCount(0);
    await expect(booking).toBeVisible();

    const scope = editor.getByRole("group", { name: "Schedule scope" });
    await scope.getByRole("button", { name: "Section", exact: true }).click();
    await expect(section).toHaveCount(0);
    await expect(faculty).toHaveCount(0);
    await scope.getByRole("button", { name: "External", exact: true }).click();
    const external = page.getByRole("dialog", { name: "External Schedule" });
    await expect(external.getByRole("region", { name: "Premade cards" })).toBeVisible();
    await expect(external.getByRole("combobox", { name: /Filter cards by (section|faculty)/ })).toHaveCount(0);
  });
}
