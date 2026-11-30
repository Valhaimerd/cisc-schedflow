import { expect, type Locator, type Page } from "@playwright/test";

export function facultyLoading(page: Page) {
  return page.getByRole("region", { name: "Faculty Loading Cards", exact: true });
}

export function loadedCards(page: Page) {
  return page.getByRole("region", { name: "Loaded Faculty Cards", exact: true });
}

export async function choosePreviewProgram(setup: Locator, code: string) {
  await setup.getByRole("combobox", { name: "Other program", exact: true }).fill(code);
  await setup.getByRole("option", { name: new RegExp(`^${code} · `) }).click();
}

export async function createPreviewSubject(page: Page, name: string, code: string, units: number) {
  await page.getByRole("button", { name: "Class Builder", exact: true }).click();
  const setup = page.getByRole("dialog", { name: "Class Builder", exact: true });
  await setup.getByRole("textbox", { name: "Subject name" }).fill(name);
  await setup.getByRole("textbox", { name: "Subject code" }).fill(code);
  await setup.getByRole("spinbutton", { name: "Units", exact: true }).fill(String(units));
  await setup.getByRole("button", { name: "Save subject" }).click();
  await expect(setup.getByRole("article", { name, exact: true }).filter({ hasText: code })).toBeVisible();
  await setup.getByRole("button", { name: "Close Class Builder" }).click();
}

export async function configurePreviewSection(page: Page, program: string, year: number) {
  const yearLabel = ["First year", "Second year", "Third year", "Fourth year"][year - 1];
  await page.getByRole("button", { name: "Class Builder", exact: true }).click();
  const setup = page.getByRole("dialog", { name: "Class Builder", exact: true });
  await choosePreviewProgram(setup, program);
  await setup.getByRole("checkbox", { name: `${program} ${yearLabel}` }).check();
  if (!(await setup.getByRole("spinbutton", { name: `Students in ${program} ${year}A` }).count())) {
    await setup.getByRole("button", { name: `Add ${program} ${yearLabel} section` }).click();
  }
  await setup.getByRole("button", { name: "Close Class Builder" }).click();
}

export async function openExternal(page: Page, resource?: string) {
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click({ timeout: 4000 });
  await page.getByRole("group", { name: "Schedule scope" }).getByRole("button", { name: "External", exact: true }).click();
  const dialog = page.getByRole("dialog", { name: "External Schedule" });
  if (resource) await dialog.getByRole("complementary", { name: "CISC resources" }).getByRole("button", { name: resource, exact: true }).click();
  return dialog;
}

type LoadingDraft = { subject: string; instructor?: string; section?: string; venue?: string };

export async function buildLoadingCard(page: Page, draft: LoadingDraft) {
  const explicitPreviewCodes: Record<string, string> = { "Introduction to Computing": "IT 111", "Data Structures": "IT 220", "Interface Design": "IT 315" };
  const code = explicitPreviewCodes[draft.subject];
  const scope = /^([A-Z]+) ([1-4])[A-Z]/.exec(draft.section ?? "BSIT 2A");
  const partnerCode = code && scope && scope[1] !== "BSIT" ? "DEMO " + code : "";
  if (scope && partnerCode) {
    await configurePreviewSection(page, scope[1], Number(scope[2]));
    await createPreviewSubject(page, draft.subject, partnerCode, code === "IT 315" ? 2 : 3);
  }
  const builderToggle = page.getByRole("button", { name: "Faculty Loading Cards", exact: true });
  const loadedToggle = page.getByRole("button", { name: "Loaded Faculty Cards", exact: true });
  if (await builderToggle.getAttribute("aria-expanded") === "false") await builderToggle.click();
  const builder = facultyLoading(page);
  await builder.getByRole("textbox", { name: "Subject", exact: true }).fill(partnerCode || code || draft.subject);
  const faculty = builder.getByRole("textbox", { name: "Faculty", exact: true });
  const instructor = draft.instructor ?? "Riley Dizon";
  if (await faculty.isDisabled()) {
    await builder.getByRole("button", { name: "Faculty", exact: true }).click();
    await builder.getByRole("region", { name: "Component catalog" })
      .getByRole("button", { name: instructor.trim().replace(/\s+/g, " ") }).dblclick();
  } else {
    await faculty.fill(instructor);
  }
  await builder.getByRole("textbox", { name: "Section", exact: true }).fill(draft.section ?? "BSIT 2A");
  if (draft.venue) await builder.getByLabel("Venue", { exact: true }).fill(draft.venue);
  await builder.getByRole("button", { name: "Build", exact: true }).click();
  await expect(loadedCards(page).getByRole("button", { name: new RegExp(draft.subject), pressed: true })).toBeVisible();
  await builderToggle.click();
  await loadedToggle.click();
}
