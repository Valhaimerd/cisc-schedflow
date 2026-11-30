import { type Page } from "@playwright/test";
import { expect, test } from "./workspace-test";

async function openLiveWorkspace(page: Page) {
  const current = { year: 2026, semester: 1 };
  const term = { ...current, id: "test-term", startsOn: "2026-08-01", endsOn: "2026-12-31", confirmed: true, closed: false, canFinalize: false };
  let registrar = false;
  let sessionExpired = false;

  await page.route("**/explore", async (route) => {
    const response = await route.fetch();
    const body = (await response.text()).replace('"liveScheduling":false', '"liveScheduling":true');
    await route.fulfill({ response, body });
  });
  await page.route("**/schedules/terms", (route) => route.fulfill({ json: { current, terms: [term], registrar } }));
  await page.route("**/schedules/session", (route) => {
    registrar = route.request().method() === "POST";
    return route.fulfill({ json: { registrar, csrfToken: "fixture-token" } });
  });
  await page.route("**/schedules/terms/*/editor", (route) => sessionExpired
    ? route.fulfill({ status: 401, json: { message: "Sign in with the registrar account." } })
    : route.fulfill({ json: {
      term, revision: 1, cards: [], entries: [], suspensions: [], nonTeachingDates: [], locked: false, externalLocked: false,
      setup: { counts: [3, 3, 3, 3], headcounts: {}, offerings: [] },
      catalog: { authoritative: true, sections: [], subjects: [], references: [], faculty: [], instructors: [] },
    } }));
  await page.route("**/schedules/terms/*/weekly?*", (route) => route.fulfill({ json: { entries: [
    { id: "published-class", mode: "schedule", roomId: "g1", subject: "Published Class", label: "IT 101", section: "BSIT 1A", day: 0, start: 8, end: 9 },
  ] } }));
  await page.goto("/explore");
  await expect(page.getByRole("button", { name: "Log in", exact: true })).toBeVisible();

  return { expireSession: () => { sessionExpired = true; } };
}

async function signIn(page: Page) {
  await page.getByRole("button", { name: "Log in", exact: true }).click();
  const dialog = page.getByRole("dialog", { name: "Log in", exact: true });
  await dialog.getByLabel("Password").fill("fixture-password");
  await dialog.getByRole("button", { name: "Log in", exact: true }).click();
}

test("public timetable is available without a workspace mode switch", async ({ page }) => {
  await openLiveWorkspace(page);
  await page.getByRole("button", { name: "CISC Room 3", exact: true }).click();
  await expect(page.getByRole("complementary", { name: "Weekly schedule" }).getByRole("button", { name: /Published Class/ })).toBeVisible();
  await expect(page.getByRole("switch", { name: "View Mode / Editor Mode" })).toHaveCount(0);
  await expect(page.getByRole("button", { name: "Schedule Builder" })).toHaveCount(0);
});

test("the mode switch follows the live registrar session", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  const workspace = await openLiveWorkspace(page);
  const modeSwitch = page.getByRole("switch", { name: "View Mode / Editor Mode" });
  const builder = page.getByRole("button", { name: "Schedule Builder" });

  await signIn(page);
  await expect(modeSwitch).toHaveText("Editor Mode");
  await expect(builder).toBeVisible();
  await page.getByRole("button", { name: "Registrar", exact: true }).click();
  await page.getByRole("button", { name: "Log out", exact: true }).click();
  await expect(modeSwitch).toHaveCount(0);
  await expect(builder).toHaveCount(0);

  await signIn(page);
  await expect(modeSwitch).toHaveText("Editor Mode");
  await modeSwitch.click();
  await expect(modeSwitch).toHaveText("View Mode");
  workspace.expireSession();
  await modeSwitch.click();
  await expect(modeSwitch).toHaveCount(0);
  await expect(builder).toHaveCount(0);
});
