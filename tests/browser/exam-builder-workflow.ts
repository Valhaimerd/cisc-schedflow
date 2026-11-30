import type { Locator, Page } from "@playwright/test";
import { openExternal } from "./external-card-helpers";

export async function buildExamCard(builder: Locator, {
  subject, section, type = "Exam", room = "CISC Room 3", outside = false, proctor, minutes,
}: { subject: string; section: string; type?: string; room?: string; outside?: boolean; proctor?: string; minutes?: number }) {
  await builder.getByRole("combobox", { name: "Assessment Type", exact: true }).selectOption(type);
  await builder.getByRole("textbox", { name: "Section", exact: true }).fill(section);
  await builder.getByRole("textbox", { name: "Subject", exact: true }).fill(subject);
  if (outside) await builder.getByRole("textbox", { name: "Venue", exact: true }).fill(room);
  if (proctor) await builder.getByRole("textbox", { name: "Proctor", exact: true }).fill(proctor);
  if (minutes) await builder.getByRole("combobox", { name: "Duration", exact: true }).selectOption(String(minutes));
  await builder.getByRole("button", { name: "Save assessment card", exact: true }).click();
}

export async function openAssessmentVenue(page: Page, venue: string) {
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click({ timeout: 5000 });
  const editor = page.getByRole("dialog", { name: "Room schedule editor" });
  await editor.getByRole("region", { name: "Rooms", exact: true }).getByRole("button", { name: venue, exact: true }).click();
  return editor;
}

export async function openExternalAssessment(page: Page, section: string) {
  const editor = await openExternal(page);
  await editor.getByRole("button", { name: section, exact: true }).click();
  return editor;
}
