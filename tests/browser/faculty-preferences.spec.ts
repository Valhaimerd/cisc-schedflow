import type { Page } from "@playwright/test";
import { expect, test } from "./workspace-test";

async function mockFacultyWorkspace(page: Page, registrar = false) {
  const current = { year: 2026, semester: 1 as const };
  const term = { ...current, id: "test-term", startsOn: "2026-08-01", endsOn: "2026-12-31", confirmed: true, closed: false, canFinalize: false };
  await page.route("**/explore", async (route) => {
    const response = await route.fetch();
    const body = (await response.text()).replace('"liveScheduling":false', '"liveScheduling":true');
    await route.fulfill({ response, body });
  });
  const faculty = registrar ? null : { id: "fixture-faculty" };
  await page.route("**/schedules/terms", (route) => route.fulfill({ json: { current, terms: [term], registrar, faculty, facultyEnabled: true } }));
  await page.route("**/schedules/terms/*/weekly?*", (route) => route.fulfill({ json: { termId: term.id, releaseId: null, entries: [] } }));
  return term;
}

test("registrar requirements preserve selection across filters and teaching load updates", async ({ page, isMobile }) => {
  test.skip(isMobile, "Registrar editing requires a wide viewport.");
  const term = await mockFacultyWorkspace(page, true);
  const preference = { minSubjects: 3, maxSubjects: 12, minUnits: 6, maxUnits: 24, years: [1, 2, 3, 4],
    sections: ["bsit1b"], subjects: ["it51"], revision: 1 };
  let revision = 1;
  let requirementReads = 0;
  let built = false;
  const buildCommands: unknown[] = [];
  const linked: unknown[] = [];
  const initialRead = Promise.withResolvers<void>();
  const refresh = Promise.withResolvers<void>();
  await page.route("**/schedules/terms/*/versions", (route) => route.fulfill({ json: {
    termId: term.id, registrar: true, publicAvailable: false, editor: { term, revision },
  } }));
  const editor = () => ({
    term, revision, cards: built ? [{ id: "networks-practical", mode: "exam", subject: "Networking Lab practical", label: "IT53A",
      subjectId: "curriculum:it53", componentId: "curriculum:it53a", sectionId: "bsit2b", section: "BSIT 2B",
      assessmentType: "Practical", instructor: "Sam Flores", parts: [60] }] : [],
    entries: [], nonTeachingDates: [], suspensions: [], locked: false, externalLocked: false,
    setup: { counts: [3, 3, 3, 3], headcounts: [], offerings: [] },
    catalog: { authoritative: true, sections: [], subjects: [], references: [], faculty: [], instructors: [],
      programCodes: ["BSIT"], defaults: [], offerings: [] },
  });
  await page.route("**/schedules/terms/*/editor", (route) => route.fulfill({ json: editor() }));
  await page.route("**/schedules/terms/*/commands", (route) => {
    buildCommands.push(route.request().postDataJSON());
    built = true;
    revision++;
    return route.fulfill({ json: editor() });
  });
  await page.route("**/schedules/terms/*/faculty-requirements/requests/exam-can-link/card", (route) => {
    linked.push(route.request().postDataJSON());
    return route.fulfill({ json: { id: "exam-can-link" } });
  });
  await page.route("**/schedules/terms/*/faculty-requirements", async (route) => {
    requirementReads++;
    await (revision === 1 ? initialRead.promise : refresh.promise);
    return route.fulfill({ json: {
      planningOpen: true, closed: false, requests: [
        { id: "exam-placed", subject: "Computer Architecture", section: "BSIT 2A", type: "Exam", facultyName: "Sam Flores",
          roomType: "lab", linked: true, placed: true, status: "placed", sourceId: "lecture", revision: 1 },
        { id: "exam-unplaced", subject: "Fundamentals of Networking", section: "BSIT 2B", type: "Quiz", facultyName: "Alex Reyes",
          roomType: "lecture", linked: true, placed: false, status: "published", sourceId: "networks", revision: 1 },
        { id: "exam-can-link", subject: "Data Structures", section: "BSIT 2B", type: "Exam", facultyName: "Sam Flores",
          roomType: "lecture", linked: false, placed: false, status: "requested", sourceId: "data-structures", revision: 1, alreadyBuilt: true,
          candidates: [{ id: "built-exam", name: "Data Structures Exam" }] },
        { id: "exam-to-build", subject: "Networking Lab", section: "BSIT 2B", type: "Practical", facultyName: "Sam Flores",
          roomType: "lab", linked: built, placed: false, status: built ? "built" : "requested", sourceId: "lab", revision: built ? 2 : 1,
          alreadyBuilt: built },
      ],
      options: { years: [1, 2, 3, 4], sections: [{ id: "bsit1b", name: "BSIT 1B", year: 1 }],
        subjects: [{ id: "it51", name: "Computer Architecture", code: "IT51" }] },
      faculty: [
        { id: "sam", name: "Sam Flores", active: true, load: { subjects: 3, units: revision === 1 ? 5.5 : 6.5 }, preference },
        { id: "alex", name: "Alex Reyes", active: true, load: { subjects: 13, units: 24 }, preference },
        { id: "jamie", name: "Jamie Lim", active: true, load: { subjects: 0, units: 0 }, preference: null },
      ],
    } });
  });
  await page.goto("/explore");
  await page.getByRole("switch", { name: "View Mode / Editor Mode" }).click();
  const requirements = page.getByRole("button", { name: "Faculty requirements", exact: true });
  await requirements.click();
  const panel = page.getByRole("region", { name: "Faculty Requirements", exact: true });
  await expect(panel.locator(".builder-saving-overlay")).toBeVisible();
  await expect(panel.getByRole("button", { name: "Close", exact: true })).toHaveCount(0);
  initialRead.resolve();
  const sam = panel.getByRole("article", { name: "Sam Flores" });
  await expect(sam.getByText("1, 2, 3, 4", { exact: true })).toBeVisible();
  await expect(sam.getByText("BSIT 1B", { exact: true })).toBeVisible();
  const highlightSam = sam.getByRole("button", { name: "Highlight Sam Flores", exact: true });
  await sam.click();
  await expect(highlightSam).toHaveAttribute("aria-pressed", "true");
  await expect(sam).toHaveAttribute("data-selected", "true");
  const subjects = sam.getByRole("region", { name: "Subjects", exact: true });
  const units = sam.getByRole("region", { name: "Units", exact: true });
  await expect(subjects.getByText("3", { exact: true })).toBeVisible();
  await expect(subjects.getByText("3–12", { exact: true })).toBeVisible();
  await expect(subjects.getByRole("img", { name: "Within target" })).toBeVisible();
  await expect(units.getByText("5.5", { exact: true })).toBeVisible();
  await expect(units.getByText("6–24", { exact: true })).toBeVisible();
  await expect(units.getByRole("img", { name: "Below target" })).toBeVisible();
  await expect(panel.getByRole("article", { name: "Alex Reyes" }).getByRole("img", { name: "Above target" })).toBeVisible();
  const jamie = panel.getByRole("article", { name: "Jamie Lim" });
  await expect(jamie.getByText("No requirements submitted.")).toBeVisible();
  await expect(jamie.getByText("0", { exact: true })).toHaveCount(2);
  await expect(jamie.getByRole("img")).toHaveCount(0);
  await expect(panel.getByRole("button", { name: /advance planning/ })).toHaveCount(0);

  const filter = panel.getByRole("combobox", { name: "Filter by teaching load" });
  await filter.selectOption({ label: "Underloaded" });
  await expect(panel.getByRole("article")).toHaveCount(1);
  await expect(sam).toBeVisible();
  await filter.selectOption({ label: "Overloaded" });
  await expect(panel.getByRole("article", { name: "Alex Reyes" })).toBeVisible();
  await filter.selectOption({ label: "Loaded" });
  await expect(panel.getByRole("article")).toHaveCount(0);
  await filter.selectOption({ label: "All loads" });
  await expect(highlightSam).toHaveAttribute("aria-pressed", "true");
  const highlightAlex = panel.getByRole("button", { name: "Highlight Alex Reyes", exact: true });
  await highlightAlex.press("Enter");
  await expect(highlightSam).toHaveAttribute("aria-pressed", "false");
  await expect(highlightAlex).toHaveAttribute("aria-pressed", "true");
  await highlightSam.press("Space");

  for (const width of [1920, 940]) {
    await page.setViewportSize({ width, height: 860 });
    const [card, name, load, current, target] = await Promise.all([
      sam.boundingBox(), sam.getByRole("heading", { name: "Sam Flores" }).boundingBox(), subjects.boundingBox(),
      subjects.getByText("3", { exact: true }).boundingBox(), subjects.getByText("3–12", { exact: true }).boundingBox(),
    ]);
    expect(load!.x).toBeGreaterThan(name!.x + card!.width * (width === 1920 ? 0.62 : 0.45));
    expect(load!.x + load!.width).toBeLessThan(card!.x + card!.width);
    expect(current!.x + current!.width).toBeCloseTo(target!.x + target!.width, 0);
    await expect(sam.getByText("Computer Architecture")).toBeVisible();
  }

  const search = panel.getByRole("searchbox", { name: "Search faculty" });
  await search.fill("Sam");
  revision = 2;
  await page.clock.fastForward(61_000);
  await expect.poll(() => requirementReads).toBe(2);
  await expect(units.getByText("5.5", { exact: true })).toBeVisible();
  await expect(panel).toHaveAttribute("aria-busy", "false");
  await expect(panel.locator(".builder-saving-overlay")).toHaveCount(0);
  await expect(search).toBeFocused();
  refresh.resolve();
  await expect(units.getByText("6.5", { exact: true })).toBeVisible();
  await expect(highlightSam).toHaveAttribute("aria-pressed", "true");
  await expect(search).toHaveValue("Sam");
  await filter.selectOption({ label: "Loaded" });
  await expect(sam).toBeVisible();

  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  const exams = page.getByRole("region", { name: "Faculty Requirements", exact: true });
  const placed = exams.getByRole("article", { name: "Computer Architecture" });
  const missing = exams.getByRole("article", { name: "Fundamentals of Networking" });
  await expect(placed.getByRole("checkbox", { name: "Assessment placed" })).toBeChecked();
  await expect(missing.getByRole("checkbox", { name: "Assessment placed" })).not.toBeChecked();
  const highlightPlaced = placed.getByRole("button", { name: /Highlight Computer Architecture/ });
  const highlightMissing = missing.getByRole("button", { name: /Highlight Fundamentals of Networking/ });
  await placed.click();
  await page.getByRole("button", { name: "Assessment Card Builder", exact: true }).click();
  await expect(highlightPlaced).toHaveAttribute("aria-pressed", "true");
  await highlightPlaced.click();
  await expect(highlightPlaced).toHaveAttribute("aria-pressed", "true");
  await missing.click();
  await expect(highlightPlaced).toHaveAttribute("aria-pressed", "false");
  await expect(highlightMissing).toHaveAttribute("aria-pressed", "true");
  const completion = exams.getByRole("combobox", { name: "Filter by assessment placement" });
  await completion.selectOption({ label: "Checked" });
  await expect(placed).toBeVisible();
  await expect(missing).toHaveCount(0);
  await completion.selectOption({ label: "Missing" });
  await expect(placed).toHaveCount(0);
  await expect(missing).toBeVisible();
  await expect(exams.getByRole("article", { name: "Data Structures", exact: true }).getByRole("button", { name: "Built", exact: true })).toBeDisabled();
  const unbuilt = exams.getByRole("article", { name: "Networking Lab", exact: true });
  await unbuilt.getByRole("button", { name: "Build", exact: true }).click();
  await expect(unbuilt.getByRole("button", { name: "Built", exact: true })).toBeDisabled();
  await expect(unbuilt.getByRole("checkbox", { name: "Assessment placed" })).not.toBeChecked();
  await expect(page.getByRole("region", { name: "Built Assessment Card", exact: true }).getByRole("button", { name: /Networking Lab practical/ })).toBeVisible();
  expect(buildCommands).toEqual([{ action: "build-assessment-request", expectedRevision: 2,
    input: { requestId: "exam-to-build", expectedRequestRevision: 1 } }]);
  await exams.getByRole("button", { name: "Link Data Structures Exam", exact: true }).click();
  await expect.poll(() => linked).toEqual([{ cardId: "built-exam", expectedRevision: 1 }]);
  await expect(highlightMissing).toHaveAttribute("aria-pressed", "true");
  await completion.press("Escape");
  await expect(exams).toBeHidden();
  await expect(requirements).toBeFocused();
  await requirements.click();
  await expect(exams).toBeVisible();
  await expect(highlightMissing).toHaveAttribute("aria-pressed", "true");
  await requirements.click();
  await expect(exams).toBeHidden();
});

test("faculty type teaching ranges and manage searchable preferences", async ({ page }, testInfo) => {
  const sections = Array.from({ length: 9 }, (_, index) => ({
    id: `section-${index}`, name: `BSIT ${index === 8 ? "2A" : "1" + String.fromCharCode(65 + index)}`, year: index === 8 ? 2 : 1,
  }));
  const subjects = [{ id: "it51", name: "Computer Architecture", code: "IT51" }, { id: "it52", name: "Operating Systems", code: "IT52" }];
  const saved: unknown[] = [];
  const finishSave = Promise.withResolvers<void>();
  await mockFacultyWorkspace(page);
  await page.route("**/schedules/terms/*/faculty-requirements", (route) => route.fulfill({
    json: { preferencesOpen: true, requestsOpen: false, preference: null, options: { years: [1, 2], sections, subjects }, sources: [], requests: [] },
  }));
  await page.route("**/schedules/terms/*/faculty-requirements/preferences", async (route) => {
    saved.push(route.request().postDataJSON());
    await finishSave.promise;
    return route.fulfill({ json: {} });
  });
  await page.goto("/explore");
  await page.getByRole("button", { name: "Faculty Preferences" }).click();
  const panel = page.getByRole("region", { name: "Faculty Preferences" });
  const minSubjects = panel.getByRole("textbox", { name: "Minimum subjects" });
  const maxUnits = panel.getByRole("textbox", { name: "Maximum teaching units" });
  await expect(minSubjects).toBeVisible();
  if (testInfo.project.name === "desktop") {
    const subjectsBox = await minSubjects.boundingBox();
    const unitsBox = await maxUnits.boundingBox();
    expect(unitsBox?.y).toBe(subjectsBox?.y);
  }
  await minSubjects.fill("1");
  await maxUnits.fill("25");
  await maxUnits.press("Tab");
  await expect(minSubjects).toHaveValue("3");
  await expect(maxUnits).toHaveValue("24");
  await minSubjects.fill("");
  await minSubjects.press("Tab");
  await expect(minSubjects).toHaveValue("3");
  await minSubjects.fill("x4");
  await minSubjects.press("Tab");
  await expect(minSubjects).toHaveValue("4");

  const section = panel.getByRole("combobox", { name: "Preferred sections" });
  const subject = panel.getByRole("combobox", { name: "Preferred subjects" });
  const panelBody = panel.locator(".faculty-body");
  await section.scrollIntoViewIfNeeded();
  const layoutBefore = await panelBody.evaluate((body) => ({ height: body.scrollHeight, scroll: body.scrollTop }));
  const subjectBefore = await subject.boundingBox();
  await section.click();
  await expect(page.getByRole("listbox", { name: "Preferred sections" })).toBeInViewport();
  expect(await panelBody.evaluate((body) => ({ height: body.scrollHeight, scroll: body.scrollTop }))).toEqual(layoutBefore);
  expect(await subject.boundingBox()).toEqual(subjectBefore);
  await section.press("Escape");
  await expect(section).toHaveAttribute("aria-expanded", "false");
  await expect(panel).toBeVisible();

  await panel.getByRole("checkbox", { name: "First year" }).check();
  await panel.getByRole("checkbox", { name: "Second year" }).check();
  await section.fill("BSIT 2A");
  await section.press("ArrowDown");
  await section.press("Enter");
  await expect(panel.getByRole("button", { name: "Remove BSIT 2A" })).toBeVisible();
  await panel.getByRole("checkbox", { name: "Second year" }).uncheck();
  await expect(panel.getByRole("button", { name: "Remove BSIT 2A" })).toHaveCount(0);
  for (const item of sections.slice(0, 8)) {
    await section.fill(item.name);
    await page.getByRole("option", { name: item.name, exact: true }).click();
  }
  await expect(section).toBeDisabled();
  await panel.getByRole("button", { name: "Remove BSIT 1A" }).click();
  await expect(section).toBeEnabled();
  await expect(panel.getByRole("button", { name: "Remove BSIT 1A" })).toHaveCount(0);

  await subject.fill("architecture");
  const architecture = page.getByRole("option", { name: "IT51 · Computer Architecture" });
  await expect(architecture).toBeInViewport();
  await architecture.click();
  await expect(panel.getByRole("button", { name: "Remove IT51 · Computer Architecture" })).toBeVisible();
  const save = panel.getByRole("button", { name: "Save preferences" });
  await save.click();
  await expect(save.locator(".card-save-spinner")).toBeVisible();
  await expect(panel.locator(".builder-saving-overlay")).toBeVisible();
  await expect(minSubjects).toBeDisabled();
  await expect(panel.getByRole("button", { name: "Close", exact: true })).toBeDisabled();
  await expect(panel.locator(".workspace-loading-meter")).toHaveCount(0);
  finishSave.resolve();
  await expect.poll(() => saved[0]).toMatchObject({ minSubjects: 4, maxUnits: 24, years: [1], subjects: ["it51"],
    sections: sections.slice(1, 8).map(({ id }) => id) });
  await expect(panel.locator(".builder-saving-overlay")).toHaveCount(0);
});

test("faculty can submit an assessment request from Class Schedule", async ({ page, isMobile }) => {
  await mockFacultyWorkspace(page);
  const source = { id: "architecture", subject: "Computer Architecture", section: "BSIT 2A", label: "IT51", lab: false };
  const unrelated = { id: "networks", subject: "Fundamentals of Networking", section: "BSIT 2B", label: "IT53", lab: false };
  const finishRead = Promise.withResolvers<void>();
  const finishCreate = Promise.withResolvers<void>();
  const finishWithdraw = Promise.withResolvers<void>();
  let requests: object[] = [];
  let requirementReads = 0;
  const writes: unknown[] = [];
  await page.route("**/schedules/terms/*/faculty-requirements", async (route) => {
    requirementReads++;
    await finishRead.promise;
    return route.fulfill({ json: { preferencesOpen: true, requestsOpen: true, preference: null,
      options: { years: [], sections: [], subjects: [] }, sources: [source, unrelated], requests } });
  });
  await page.route("**/schedules/terms/*/faculty-requirements/requests", async (route) => {
    const body = route.request().postDataJSON();
    writes.push(body);
    await finishCreate.promise;
    requests.push({ ...body, id: "request-1", subject: source.subject, section: source.section, status: "requested", linked: false, revision: 1 });
    return route.fulfill({ json: { id: "request-1" } });
  });
  await page.route("**/schedules/terms/*/faculty-requirements/requests/request-1", async (route) => {
    expect(route.request().method()).toBe("DELETE");
    await finishWithdraw.promise;
    requests = [];
    return route.fulfill({ json: { id: "request-1" } });
  });
  await page.goto("/explore");
  const assessment = page.getByRole("button", { name: "Assessment Request", exact: true });
  const preferences = page.getByRole("button", { name: "Faculty Preferences", exact: true });
  await expect(preferences).toBeVisible();
  if (isMobile) {
    const weekly = page.getByRole("button", { name: "Weekly schedule", exact: true });
    const [weeklyBox, preferencesBox, assessmentBox] = await Promise.all([weekly.boundingBox(), preferences.boundingBox(), assessment.boundingBox()]);
    expect(preferencesBox!.width).toBeGreaterThanOrEqual(weeklyBox!.width - 8);
    expect(assessmentBox!.width).toBe(preferencesBox!.width);
    await expect(preferences.locator(".overlay-indicator")).toBeHidden();
  }
  await expect(assessment).toBeDisabled();
  await expect(preferences).toBeDisabled();
  await expect(assessment).toHaveCSS("filter", "blur(0.75px)");
  await expect(preferences).toHaveCSS("filter", "blur(0.75px)");
  await expect.poll(() => requirementReads).toBe(1);
  await expect(assessment).toHaveAttribute("aria-expanded", "false");
  await expect(preferences).toHaveAttribute("aria-expanded", "false");
  finishRead.resolve();
  await expect(assessment).toBeEnabled();
  await expect(preferences).toBeEnabled();
  await expect(assessment).toHaveCSS("filter", "none");
  await expect(preferences).toHaveCSS("filter", "none");
  await assessment.click();
  await expect(page.getByRole("button", { name: "Class Schedule", exact: true })).toHaveAttribute("aria-pressed", "true");
  await expect(assessment).toHaveAttribute("aria-expanded", "true");
  await expect(preferences).toHaveAttribute("aria-expanded", "false");
  const panel = page.getByRole("region", { name: "Assessment Request" });
  await expect(panel.locator(".builder-saving-overlay")).toHaveCount(0);
  await expect(panel.locator(".workspace-loading-meter")).toHaveCount(0);
  expect(requirementReads).toBe(1);
  const assignment = panel.getByRole("combobox", { name: "Teaching assignment" });
  await assignment.fill("it51 architecture");
  await expect(page.getByRole("option", { name: /Computer Architecture/ })).toBeInViewport();
  await expect(page.getByRole("option", { name: /Networking/ })).toHaveCount(0);
  await assignment.press("ArrowDown");
  await assignment.press("Enter");
  await panel.getByRole("combobox", { name: "Assessment type" }).selectOption("Exam");
  await panel.getByRole("combobox", { name: "Room preference" }).selectOption("lab");
  const datePreference = panel.getByRole("combobox", { name: "Date preference" });
  await expect(datePreference).toHaveValue("any");
  await datePreference.selectOption({ label: "Specific day" });
  await panel.getByLabel("Preferred date", { exact: true }).fill("2026-12-07");
  await expect(panel.getByLabel("End date", { exact: true })).toHaveCount(0);
  await datePreference.selectOption({ label: "Date range" });
  await expect(panel.getByLabel("Start date", { exact: true })).toHaveValue("2026-12-07");
  await panel.getByLabel("End date", { exact: true }).fill("2026-12-15");
  const submit = panel.getByRole("button", { name: "Request assessment" });
  await submit.click();
  const card = panel.getByRole("article", { name: source.subject });
  await expect(card).toHaveAttribute("data-pending", "save");
  await expect(card.locator(":scope > .card-save-spinner")).toBeVisible();
  await expect(submit.locator(".card-save-spinner")).toBeVisible();
  finishCreate.resolve();
  await expect(panel.getByText("Requested", { exact: true })).toBeVisible();
  await expect(panel.getByText("Exam · BSIT 2A · Laboratory room")).toBeVisible();
  expect(writes).toEqual([{ sourceId: source.id, type: "Exam", roomType: "lab", preferredStartDate: "2026-12-07", preferredEndDate: "2026-12-15" }]);
  await expect(card.getByText(/Preferred dates.*December 7.*15, 2026/)).toBeVisible();
  await card.getByRole("button", { name: "Edit", exact: true }).click();
  await expect(datePreference).toHaveValue("range");
  await expect(panel.getByLabel("End date", { exact: true })).toHaveValue("2026-12-15");
  await panel.getByRole("button", { name: "Cancel edit" }).click();
  const withdraw = card.getByRole("button", { name: "Withdraw" });
  await withdraw.click();
  await expect(card).toHaveAttribute("data-pending", "remove");
  await expect(withdraw.locator(".card-save-spinner")).toBeVisible();
  finishWithdraw.resolve();
  await expect(card).toHaveCount(0);
  await expect(panel.getByText("No assessment requests yet.")).toBeVisible();
  await panel.getByRole("button", { name: "Close", exact: true }).click();
  await expect(assessment).toBeFocused();
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await preferences.click();
  await expect(page.getByRole("region", { name: "Faculty Preferences" })).toBeVisible();
  await expect(page.getByRole("button", { name: "Reserved Schedule", exact: true })).toHaveAttribute("aria-pressed", "true");
  expect(requirementReads).toBe(3);
});

test("a failed faculty preload keeps Retry available from Assessment Request", async ({ page }) => {
  await mockFacultyWorkspace(page);
  const retry = Promise.withResolvers<void>();
  let reads = 0;
  await page.route("**/schedules/terms/*/faculty-requirements", async (route) => {
    if (++reads === 1) return route.fulfill({ status: 503, json: { message: "Faculty data is temporarily unavailable." } });
    await retry.promise;
    return route.fulfill({ json: { preferencesOpen: true, requestsOpen: true, preference: null,
      options: { years: [], sections: [], subjects: [] }, sources: [], requests: [] } });
  });
  await page.goto("/explore");
  await expect.poll(() => reads).toBe(1);
  const assessment = page.getByRole("button", { name: "Assessment Request", exact: true });
  const preferences = page.getByRole("button", { name: "Faculty Preferences", exact: true });
  await assessment.click();
  const panel = page.getByRole("region", { name: "Assessment Request" });
  await expect(panel.getByText("Faculty data is temporarily unavailable.")).toBeVisible();
  await panel.getByRole("button", { name: "Retry", exact: true }).click();
  await expect(assessment).toBeDisabled();
  await expect(preferences).toBeDisabled();
  await expect(panel.locator(".builder-saving-overlay")).toBeVisible();
  retry.resolve();
  await expect(assessment).toBeEnabled();
  await expect(preferences).toBeEnabled();
  await expect(panel.getByText("No assessment requests yet.")).toBeVisible();
  expect(reads).toBe(2);
});

test("faculty panels reuse term data across opens and refresh after a new release", async ({ page }) => {
  const term = await mockFacultyWorkspace(page);
  const planning = { ...term, id: "planning-term", semester: 2, startsOn: "2027-01-01", endsOn: "2027-05-31" };
  const faculty = { id: "fixture-faculty" };
  const reads: string[] = [];
  let releaseId = "first-release";
  await page.route("**/schedules/terms", (route) => route.fulfill({
    json: { current: term, terms: [term], planningTerms: [planning], registrar: false, faculty, facultyEnabled: true },
  }));
  await page.route("**/schedules/terms/*/weekly?*", (route) => route.fulfill({ json: { termId: term.id, releaseId, entries: [] } }));
  await page.route("**/schedules/terms/*/versions", (route) => route.fulfill({
    json: { termId: term.id, releaseId, publicAvailable: true, registrar: false, faculty },
  }));
  await page.route("**/schedules/terms/*/faculty-requirements", (route) => {
    const id = new URL(route.request().url()).pathname.split("/").at(-2)!;
    reads.push(id);
    return route.fulfill({ json: { preferencesOpen: true, requestsOpen: true, preference: null,
      options: { years: [], sections: [], subjects: [] }, sources: [], requests: id === term.id && releaseId === "second-release"
        ? [{ id: "exam", subject: "Published assessment", section: "BSIT 2A", roomType: "lecture", type: "Exam", status: "published" }]
        : [] } });
  });
  await page.goto("/explore");
  const preferences = page.getByRole("button", { name: "Faculty Preferences", exact: true });
  const assessment = page.getByRole("button", { name: "Assessment Request", exact: true });
  const preferencesPanel = page.getByRole("region", { name: "Faculty Preferences" });
  const assessmentPanel = page.getByRole("region", { name: "Assessment Request" });
  await preferences.click();
  const planningTerm = preferencesPanel.getByLabel("Planning term");
  await planningTerm.selectOption(planning.id);
  await expect(preferencesPanel).toHaveAccessibleDescription("2026–2027 · Second semester");
  await expect(preferences).toBeEnabled();
  await preferencesPanel.getByRole("button", { name: "Close", exact: true }).click();
  await preferences.click();
  await expect(planningTerm).toHaveValue(planning.id);
  await assessment.click();
  await expect(assessmentPanel.getByText("No assessment requests yet.")).toBeVisible();
  await expect(assessment).toBeEnabled();
  await assessmentPanel.getByRole("button", { name: "Close", exact: true }).click();
  await assessment.click();
  await expect(assessmentPanel).toBeVisible();
  await preferences.click();
  await expect(preferences).toBeEnabled();
  expect(reads).toEqual([term.id, planning.id]);

  releaseId = "second-release";
  await page.clock.fastForward(61_000);
  await expect.poll(() => page.getByRole("button", { name: "Weekly schedule" }).isEnabled()).toBe(true);
  await assessment.click();
  await expect(assessmentPanel.getByRole("article", { name: "Published assessment" })).toBeVisible();
  expect(reads).toEqual([term.id, planning.id, term.id]);
});
