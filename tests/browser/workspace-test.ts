import { test as base, type Page } from "@playwright/test";
import { academicYearLabel, semesterLabels, type PreviewTerm } from "../../resources/js/explore/academic-terms";

export const test = base.extend({
  page: async ({ page }, use) => {
    await page.clock.install({ time: new Date("2026-11-29T12:00:00+08:00") });
    await use(page);
  },
});

export { expect } from "@playwright/test";

export function academicTermPicker(page: Page) {
  return page.getByRole("button", { name: /^Academic term,/ });
}

export function academicTermMenu(page: Page) {
  return page.getByRole("group", { name: "Choose academic term", exact: true });
}

export async function chooseAcademicTerm(page: Page, year: number, semester: PreviewTerm["semester"]) {
  const menu = academicTermMenu(page);
  await academicTermPicker(page).click();
  await menu.getByRole("button", { name: academicYearLabel(year), exact: true }).click();
  await menu.getByRole("button", { name: semesterLabels[semester], exact: true }).click();
}
