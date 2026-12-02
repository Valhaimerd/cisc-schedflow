import { academicTermMenu, academicTermPicker, chooseAcademicTerm, expect, test } from "./workspace-test";
import type { Page } from "@playwright/test";

const term = { id: "active", year: 2026, semester: 1, startsOn: "2026-08-01", endsOn: "2026-12-31", confirmed: true, closed: false, canFinalize: false };
const previous = { ...term, id: "previous", year: 2025 };

function deferred() {
  let release!: () => void;
  const promise = new Promise<void>((resolve) => { release = resolve; });
  return { promise, release };
}

async function livePage(page: Page) {
  await page.route("**/explore", async (route) => {
    const response = await route.fetch();
    await route.fulfill({ response, body: (await response.text()).replace('"liveScheduling":false', '"liveScheduling":true') });
  });
}

function entries(id: string) {
  return [
    { id: "class", mode: "schedule", roomId: "g1", subject: "Class " + id, label: "IT 101", section: "BSIT 1A", day: 0, start: 8, end: 9 },
    { id: "exam", mode: "exam", roomId: "g1", subject: "Assessment " + id, label: "IT 101", section: "BSIT 1A", date: "2026-11-30", day: 0, start: 10, end: 11 },
  ];
}

function editorSnapshot(revision = 1) {
  return {
    term, revision, cards: [], entries: [], suspensions: [], nonTeachingDates: [], locked: false, externalLocked: false,
    setup: { counts: [3, 3, 3, 3], programs: [], headcounts: {}, offerings: [] },
    catalog: { authoritative: true, sections: [], subjects: [], references: [], faculty: [], instructors: [],
      programCodes: ["BSIT"], defaults: [], offerings: [] },
  };
}

test("cold navigation is visibly disabled and warm timetable switches reuse one read", async ({ page }) => {
  await livePage(page);
  const terms = deferred();
  const schedule = deferred();
  const reads: string[] = [];
  await page.route("**/schedules/terms", async (route) => {
    await terms.promise;
    await route.fulfill({ json: { current: term, terms: [term], registrar: false } });
  });
  await page.route("**/schedules/terms/*/weekly?*", async (route) => {
    reads.push(new URL(route.request().url()).search);
    await schedule.promise;
    await route.fulfill({ json: { termId: term.id, releaseId: "first", entries: entries("first") } });
  });
  await page.goto("/explore");
  const picker = academicTermPicker(page);
  const weekly = page.getByRole("button", { name: "Weekly schedule" });
  const classes = page.getByRole("button", { name: "Class Schedule", exact: true });
  const exams = page.getByRole("button", { name: "Reserved Schedule", exact: true });
  await expect(picker).toBeDisabled();
  await expect(picker).toHaveCSS("filter", "blur(0.75px)");
  await expect(weekly).toBeDisabled();
  await expect(page.getByRole("link", { name: "About SchedFlow" })).toBeEnabled();
  terms.release();
  await expect(picker).toBeEnabled();
  await expect(classes).toBeDisabled();
  await expect(exams).toBeDisabled();
  await page.getByRole("button", { name: "CISC Room 3", exact: true }).click();
  await expect(page.getByText("Loading schedule…", { exact: true })).toBeVisible();
  await expect(page.getByText("No sample schedules for this term.")).toHaveCount(0);
  schedule.release();
  await expect(page.getByRole("button", { name: /Class first/ })).toBeVisible();
  await exams.click();
  await expect(page.getByRole("button", { name: /Assessment first/ })).toBeVisible();
  await classes.click();
  await exams.click();
  await weekly.click();
  await weekly.click();
  expect(reads).toEqual(["?mode=all"]);
});

test("a late term response warms its cache without replacing the selected term", async ({ page }) => {
  await livePage(page);
  const pending = deferred();
  const reads: string[] = [];
  await page.route("**/schedules/terms", (route) => route.fulfill({ json: { current: term, terms: [previous, term], registrar: false } }));
  await page.route("**/schedules/terms/*/weekly?*", async (route) => {
    const id = new URL(route.request().url()).pathname.split("/")[3];
    reads.push(id);
    if (id === term.id) await pending.promise;
    await route.fulfill({ json: { termId: id, releaseId: id, entries: entries(id) } });
  });
  await page.goto("/explore");
  await expect.poll(() => reads).toEqual([term.id]);
  await page.getByRole("button", { name: "CISC Room 3", exact: true }).click();
  await academicTermPicker(page).click();
  const menu = academicTermMenu(page);
  await menu.getByRole("button", { name: "2025–2026", exact: true }).click();
  await expect(menu.getByRole("button", { name: "First semester", exact: true })).toBeVisible();
  expect(reads).toEqual([term.id]);
  await menu.getByRole("button", { name: "First semester", exact: true }).click();
  await expect(page.getByRole("button", { name: /Class previous/ })).toBeVisible();
  const response = page.waitForResponse("**/schedules/terms/active/weekly?*");
  pending.release();
  await response;
  await expect(page.getByRole("button", { name: /Class previous/ })).toBeVisible();
  await chooseAcademicTerm(page, 2026, 1);
  await expect(page.getByRole("button", { name: /Class active/ })).toBeVisible();
  expect(reads).toEqual([term.id, previous.id]);
});

test("version probes preserve the schedule and read only changed releases", async ({ page }) => {
  await livePage(page);
  let releaseId = "first";
  let checks = 0;
  let fail = false;
  const fullReads: string[] = [];
  await page.route("**/schedules/terms", (route) => route.fulfill({ json: { current: term, terms: [term], registrar: false } }));
  await page.route("**/schedules/terms/*/weekly?*", (route) => {
    fullReads.push(releaseId);
    return route.fulfill({ json: { termId: term.id, releaseId, entries: entries(releaseId) } });
  });
  await page.route("**/schedules/terms/*/versions", (route) => {
    checks++;
    return fail ? route.fulfill({ status: 503, json: { message: "Unavailable" } }) : route.fulfill({
      json: { termId: term.id, releaseId, publicAvailable: true, registrar: false },
    });
  });
  await page.goto("/explore");
  await page.getByRole("button", { name: "CISC Room 3", exact: true }).click();
  await expect(page.getByRole("button", { name: /Class first/ })).toBeVisible();
  await page.clock.fastForward(60_001);
  await expect.poll(() => checks).toBe(1);
  expect(fullReads).toEqual(["first"]);
  fail = true;
  await page.clock.fastForward(60_001);
  await expect(page.getByText(/Couldn’t refresh/).first()).toBeVisible();
  await expect(page.getByRole("button", { name: /Class first/ })).toBeVisible();
  fail = false;
  releaseId = "second";
  await page.getByRole("complementary", { name: "Weekly schedule" }).getByRole("button", { name: "Retry" }).click();
  await expect(page.getByRole("button", { name: /Class second/ })).toBeVisible();
  await expect(page.getByText(/Couldn’t refresh/)).toHaveCount(0);
  expect(fullReads).toEqual(["first", "second"]);
});

test("a failed first timetable read keeps the schedule controls disabled until retry", async ({ page }) => {
  await livePage(page);
  let reads = 0;
  await page.route("**/schedules/terms", (route) => route.fulfill({ json: { current: term, terms: [term], registrar: false } }));
  await page.route("**/schedules/terms/*/weekly?*", (route) => ++reads === 1
    ? route.fulfill({ status: 503, json: { message: "Unavailable" } })
    : route.fulfill({ json: { termId: term.id, releaseId: "retry", entries: entries("retry") } }));
  await page.goto("/explore");
  const weekly = page.getByRole("button", { name: "Weekly schedule" });
  const exams = page.getByRole("button", { name: "Reserved Schedule", exact: true });
  await expect(page.getByText("Couldn’t load the schedule.", { exact: true })).toBeVisible();
  await expect(weekly).toBeDisabled();
  await expect(exams).toBeDisabled();
  await expect(exams).not.toHaveAttribute("data-loading");
  await page.getByRole("button", { name: "Retry", exact: true }).click();
  await expect(weekly).toBeEnabled();
  await expect(exams).toBeEnabled();
  expect(reads).toBe(2);
});

test("editor launchers stay disabled until the draft is ready and reuse it on reentry", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await livePage(page);
  const draft = deferred();
  let reads = 0;
  await page.route("**/schedules/terms", (route) => route.fulfill({ json: { current: term, terms: [term], registrar: true } }));
  await page.route("**/schedules/terms/*/weekly?*", (route) => route.fulfill({ json: { termId: term.id, releaseId: null, entries: [] } }));
  await page.route("**/schedules/terms/*/editor", async (route) => {
    reads++;
    await draft.promise;
    await route.fulfill({ json: editorSnapshot() });
  });
  await page.goto("/explore");
  const mode = page.getByRole("switch", { name: "View Mode / Editor Mode" });
  await mode.click();
  const labels = ["Faculty Loading Cards", "Loaded Faculty Cards", "Faculty requirements", "Schedule Builder", "Class Builder", "Finalize", "Publish"];
  for (const label of labels) {
    const control = page.getByRole("button", { name: label, exact: true });
    await expect(control).toBeDisabled();
    await expect(control).toHaveCSS("filter", "blur(0.75px)");
  }
  await expect(page.getByText("Preparing editor…", { exact: true })).toBeVisible();
  await expect(page.getByRole("button", { name: "Fit Center" })).toBeEnabled();
  draft.release();
  for (const label of labels) await expect(page.getByRole("button", { name: label, exact: true })).toBeEnabled();
  await mode.click();
  await mode.click();
  await expect(page.getByRole("button", { name: "Schedule Builder" })).toBeEnabled();
  expect(reads).toBe(1);
});

test("logging out ignores a pending private draft and requires a fresh read after login", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await livePage(page);
  const draft = deferred();
  let registrar = true;
  let reads = 0;
  await page.route("**/schedules/terms", (route) => route.fulfill({ json: { current: term, terms: [term], registrar } }));
  await page.route("**/schedules/session", (route) => {
    registrar = route.request().method() === "POST";
    return route.fulfill({ json: { registrar, csrfToken: "fixture" } });
  });
  await page.route("**/schedules/terms/*/weekly?*", (route) => route.fulfill({ json: { termId: term.id, releaseId: null, entries: [] } }));
  await page.route("**/schedules/terms/*/editor", async (route) => {
    if (++reads === 1) {
      await draft.promise;
      await route.fulfill({ json: editorSnapshot(99) }).catch(() => {});
      return;
    }
    await route.fulfill({ json: editorSnapshot() });
  });
  await page.goto("/explore");
  const mode = page.getByRole("switch", { name: "View Mode / Editor Mode" });
  await mode.click();
  await expect.poll(() => reads).toBe(1);
  await page.getByRole("button", { name: "Registrar", exact: true }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Log out", exact: true }).click();
  await expect(mode).toHaveCount(0);
  draft.release();
  const login = page.getByRole("button", { name: "Log in", exact: true });
  await login.click();
  const dialog = page.getByRole("dialog", { name: "Log in" });
  await dialog.getByLabel("Email", { exact: true }).fill("registrar1@cisc.schedflow");
  await dialog.getByLabel("Password", { exact: true }).fill("fixture-password");
  await dialog.getByRole("button", { name: "Log in", exact: true }).click();
  await expect(page.getByRole("button", { name: "Schedule Builder", exact: true })).toBeEnabled();
  expect(reads).toBe(2);
});

test("an accepted Publish review is reused until its draft revision changes", async ({ page, isMobile }) => {
  test.skip(isMobile, "Publishing requires the registrar editor.");
  await livePage(page);
  let revision = 1;
  let reviewReads = 0;
  await page.route("**/schedules/terms", (route) => route.fulfill({ json: { current: term, terms: [term], registrar: true } }));
  await page.route("**/schedules/terms/*/weekly?*", (route) => route.fulfill({ json: { termId: term.id, releaseId: null, entries: [] } }));
  await page.route("**/schedules/terms/*/versions", (route) => route.fulfill({ json: {
    termId: term.id, releaseId: null, publicAvailable: true, registrar: true, editor: { term, revision },
  } }));
  await page.route("**/schedules/terms/*/editor", (route) => route.fulfill({ json: editorSnapshot(revision) }));
  await page.route("**/schedules/terms/*/release", (route) => {
    reviewReads++;
    return route.fulfill({ json: {
      revision, published: null, blockers: [], changes: [], unplacedCards: 0, hasScheduleEdits: true, canClearEdits: false,
    } });
  });
  await page.goto("/explore");
  await page.getByRole("switch", { name: "View Mode / Editor Mode" }).click();
  const opener = page.getByRole("button", { name: "Publish", exact: true });
  const dialog = page.getByRole("dialog", { name: "Review and publish" });
  for (let visit = 0; visit < 2; visit++) {
    await opener.click();
    await expect(dialog.getByText(/Draft revision 1/)).toBeVisible();
    await dialog.getByRole("button", { name: "Cancel", exact: true }).click();
  }
  expect(reviewReads).toBe(1);
  revision = 2;
  await page.clock.fastForward(60_001);
  await opener.click();
  await expect(dialog.getByText(/Draft revision 2/)).toBeVisible();
  expect(reviewReads).toBe(2);
});
