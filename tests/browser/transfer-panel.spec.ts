import { mkdir } from "node:fs/promises";
import { join } from "node:path";
import type { Page } from "@playwright/test";
import type { EditorVersion } from "../../resources/js/explore/schedule-workspace-api";
import { expect, test } from "./workspace-test";

const term = { id: "transfer-test", year: 2026, semester: 1, startsOn: "2026-08-01", endsOn: "2026-12-31", confirmed: true, closed: false };
const meeting = { id: "example-entry", mode: "schedule", roomId: "g1", roomLabel: "CISC Room 3", label: "IT 95",
  subject: "Research Methods for IT", section: "BSIT 3C", instructorId: "f1", instructor: "Sample Instructor", day: 0, start: 10, end: 13 };
const toggle = (page: Page) => page.getByRole("button", { name: "Import / Export", exact: true });
const panel = (page: Page) => page.locator("#transfer-panel");
async function evidence(page: Page, filename: string) {
  const directory = process.env.SCHEDFLOW_TRANSFER_SCREENSHOTS;
  if (!directory) return;
  await mkdir(directory, { recursive: true });
  await page.screenshot({ path: join(directory, filename) });
}
async function workspace(page: Page, role: "guest" | "faculty" | "registrar", published = true, editor: EditorVersion = { revision: 6 }, tuki = false) {
  const faculty = role === "faculty" ? { id: "f1" } : null;
  const registrar = role === "registrar";
  await page.route("**/explore", async (route) => {
    const response = await route.fetch();
    const body = (await response.text()).replace('"liveScheduling":false', '"liveScheduling":true');
    await route.fulfill({ response, body: tuki ? body.replace('"tukiEnabled":false', '"tukiEnabled":true') : body });
  });
  await page.route("**/schedules/terms", (route) => route.fulfill({ json: { current: term, terms: [term], registrar, faculty, facultyEnabled: true } }));
  const guests = { ...meeting, instructor: undefined, instructorId: undefined };
  const entries = published ? [faculty || registrar ? meeting : guests] : [];
  await page.route("**/schedules/terms/*/weekly?*", (route) => route.fulfill({ json: { termId: term.id, releaseId: published ? "release-1" : null, entries } }));
  await page.route("**/schedules/terms/*/versions", (route) => route.fulfill({ json: { registrar, faculty, termId: term.id, publicAvailable: true,
    releaseId: published ? "release-1" : null, editor: registrar ? { ...editor, term } : undefined } }));
  await page.route("**/schedules/terms/*/faculty-requirements", (route) => route.fulfill({ json: { preferences: [], requests: [], faculty: [], terms: [] } }));
  await page.route("**/schedules/terms/*/editor", (route) => route.fulfill({ json: { term, ...editor, entries, cards: [],
    setup: { counts: [1, 1, 1, 1], headcounts: {}, offerings: [], programs: [] },
    catalog: { authoritative: true, subjects: [], faculty: [], references: [], sections: [], offerings: [], programCodes: [] },
    nonTeachingDates: [], suspensions: [], locked: false, externalLocked: false } }));
  await page.route("**/schedules/terms/*/transfer/timetable?*", (route) => {
    const params = new URL(route.request().url()).searchParams;
    const options = { venue: [{ key: "g1", label: "CISC Room 3" }, { key: "g2", label: "CISC Room 2" }],
      section: [{ key: "BSIT 3C", label: "BSIT 3C" }], faculty: faculty || registrar ? [{ key: "f1", label: "Sample Instructor" }, { key: "f2", label: "Another Instructor" }] : [] };
    const scope = params.get("scope") as keyof typeof options | "all";
    const groups = (scope === "all" ? options.venue : options[scope]).filter(({ key }) => params.getAll("keys[]").includes(key) || scope === "all")
      .map((option) => ({ ...option, entries: option.key === "g2" ? [] : entries }));
    return route.fulfill({ json: { source: params.get("source"), version: published ? "release-1" : null, publishedAt: "2026-11-29T12:00:00+08:00", term,
      options, groups, mode: params.get("mode"), week: params.get("week"), entryCount: groups.reduce((n, group) => n + group.entries.length, 0) } });
  });
  await page.goto("/explore");
}

test("transfer motion follows the tabs and respects reduced motion", async ({ page, isMobile }) => {
  test.skip(isMobile, "Registrar imports require a supported wide viewport");
  await page.emulateMedia({ reducedMotion: "no-preference" });
  await workspace(page, "registrar");
  const downloadResponse = Promise.withResolvers<void>();
  const reviewResponse = Promise.withResolvers<void>();
  await page.route("**/transfer/data?*", async (route) => {
    await downloadResponse.promise;
    await route.fulfill({ contentType: "application/octet-stream", body: "template" });
  });
  await page.route("**/transfer/review", async (route) => {
    await reviewResponse.promise;
    await route.fulfill({ status: 422, json: { message: "Check the file headings." } });
  });
  await page.evaluate(() => {
    document.addEventListener("animationstart", (event) => {
      const target = event.target;
      if (target instanceof HTMLElement && event.animationName === "transfer-pane-in") {
        document.body.dataset.transferSlide = getComputedStyle(target).getPropertyValue("--transfer-slide").trim();
      }
    });
    document.addEventListener("transitionrun", (event) => {
      const target = event.target;
      if (target instanceof HTMLElement && target.classList.contains("transfer-shell-leave-active")) {
        document.body.dataset.transferExit = String(target.inert);
      }
    });
  });
  await toggle(page).press("Enter");
  await expect(panel(page).getByRole("heading", { name: "Import / Export", exact: true })).toBeFocused();
  const importTab = panel(page).getByRole("button", { name: "Import", exact: true });
  const exportTab = panel(page).getByRole("button", { name: "Export", exact: true });
  await importTab.press("Enter");
  await expect(page.locator("body")).toHaveAttribute("data-transfer-slide", "-14px");
  await panel(page).getByLabel("Import file").setInputFiles({ name: "sections.csv", mimeType: "text/csv", buffer: Buffer.from("code\nBSIT 3C\n") });
  await panel(page).getByRole("button", { name: "Download template", exact: true }).press("Enter");
  await expect(exportTab).toBeFocused();
  await expect(page.locator("body")).toHaveAttribute("data-transfer-slide", "14px");
  const download = page.waitForEvent("download");
  await panel(page).getByRole("button", { name: "Download template", exact: true }).click();
  try {
    await expect(panel(page).getByRole("button", { name: "Downloading…" }).locator(".card-save-spinner")).toBeVisible();
  } finally {
    downloadResponse.resolve();
  }
  await download;
  await importTab.press("Enter");
  await expect(panel(page).getByText("sections.csv", { exact: true })).toBeVisible();
  await panel(page).getByRole("button", { name: "Review changes", exact: true }).click();
  try {
    await expect(panel(page).getByRole("button", { name: "Reading file…" }).locator(".card-save-spinner")).toBeVisible();
  } finally {
    reviewResponse.resolve();
  }
  await expect(panel(page).getByRole("alert")).toHaveText("Check the file headings.");
  await importTab.press("Escape");
  await expect(toggle(page)).toBeFocused();
  await expect(page.locator("body")).toHaveAttribute("data-transfer-exit", "true");
  await expect(panel(page)).toHaveCount(0);
  await page.emulateMedia({ reducedMotion: "reduce" });
  await toggle(page).press("Enter");
  await importTab.press("Enter");
  await expect(panel(page).getByRole("button", { name: "Choose file" })).toBeVisible();
  expect(await panel(page).evaluate((element) => element.getAnimations({ subtree: true }).length)).toBe(0);
});

test("guest inherits the visible section and prints its release in two actions", async ({ page, isMobile }, info) => {
  await workspace(page, "guest");
  await page.getByRole("button", { name: "Weekly schedule", exact: true }).click();
  await page.getByRole("button", { name: "Section", exact: true }).click();
  await expect(page.getByRole("combobox", { name: "Find a section" })).toHaveValue("BSIT 3C");
  await toggle(page).click();
  await expect(panel(page).getByRole("combobox", { name: "Section", exact: true })).toHaveValue("BSIT 3C");
  await expect(panel(page).getByRole("button", { name: "Import", exact: true })).toHaveCount(0);
  await expect(panel(page).getByLabel("Timetable by").locator("option")).toHaveCount(2);
  const print = panel(page).getByRole("button", { name: "Print timetable" });
  await expect(print).toBeEnabled();
  const width = (await panel(page).boundingBox())!.width;
  expect(width).toBeGreaterThan(isMobile ? page.viewportSize()!.width * .85 : page.viewportSize()!.width * .28);
  await evidence(page, isMobile ? "guest-print-phone.png" : "guest-print-desktop.png");
  await page.evaluate(() => { window.print = () => { document.body.dataset.printed = "yes"; }; });
  await print.click();
  await expect(page.locator("body")).toHaveAttribute("data-printed", "yes");
  await page.emulateMedia({ media: "print" });
  await expect(page.locator(".transfer-printout h1")).toHaveText("BSIT 3C");
  await expect(page.locator(".canvas-area")).toBeHidden();
  await expect(page.locator(".transfer-printout")).not.toContainText("Sample Instructor");
  if (!isMobile) {
    const pdf = await page.pdf({ preferCSSPageSize: true, ...(process.env.SCHEDFLOW_TRANSFER_SCREENSHOTS
      ? { path: join(process.env.SCHEDFLOW_TRANSFER_SCREENSHOTS, "guest-section-timetable.pdf") } : {}) });
    expect(pdf.subarray(0, 4).toString()).toBe("%PDF");
    await info.attach("section-timetable.pdf", { body: pdf, contentType: "application/pdf" });
  }
  await page.emulateMedia({ media: "screen" });
  await print.press("Escape");
  await expect(toggle(page)).toBeFocused();
});

test("printed blocks span their actual slots and assessments follow the dated weekday", async ({ page, isMobile }, info) => {
  test.skip(isMobile, "PDF geometry is verified on the landscape print page");
  await workspace(page, "registrar");
  const lecture = { ...meeting, day: 1, start: 9.5, end: 11.5, section: "BSIT 2B", instructor: "Sam Flores", label: "IT53", subject: "Fundamentals of Networking" };
  const next = { ...lecture, id: "next", start: 11.5, end: 12, label: "IT54", subject: "Networking lab review" };
  const quiz = { ...lecture, id: "quiz", mode: "exam", day: 0, date: "2026-12-01", subject: "Networking quiz", start: 18, end: 19 };
  const entries = [lecture, next, quiz];
  await page.route("**/transfer/timetable?*", route => route.fulfill({ json: { term, version: "52", source: "draft", mode: "all", week: null,
    options: { venue: [{ key: "g1", label: "CISC Room 3" }], section: [], faculty: [] },
    groups: [{ key: "g1", label: "CISC Room 3", entries }], entryCount: 3 } }));
  await toggle(page).click();
  await panel(page).getByRole("combobox", { name: "Version", exact: true }).selectOption("draft");
  await panel(page).getByRole("combobox", { name: "Schedule", exact: true }).selectOption("all");
  await panel(page).getByLabel("All assessment weeks").check();
  await panel(page).getByLabel("Timetable by").selectOption("all");
  await expect(panel(page).getByRole("button", { name: "Print timetable" })).toBeEnabled();
  await page.emulateMedia({ media: "print" });
  const sheets = page.locator(".transfer-printout article");
  await expect(sheets).toHaveCount(2);
  const classes = sheets.first(), exams = sheets.last();
  await expect(classes.getByText(/Draft · revision 52/)).toBeVisible();
  await expect(exams.getByText(/Draft · revision 52/)).toBeVisible();
  const block = classes.locator("td").filter({ hasText: lecture.subject });
  await expect(block).toHaveAttribute("rowspan", "4");
  await expect(block.locator("xpath=..").getByRole("rowheader")).toHaveText("9:30 AM");
  await expect(block).not.toContainText("9:30");
  await expect(block.getByText("BSIT 2B", { exact: true })).toBeVisible();
  await expect(block.getByText("CISC Room 3", { exact: true })).toBeVisible();
  const nextCell = classes.locator("td").filter({ hasText: "IT54" }).first();
  const b = (await block.boundingBox())!, n = (await nextCell.boundingBox())!;
  expect(n.x).toBeCloseTo(b.x, 0);
  expect(n.y).toBeCloseTo(b.y + b.height, 0);
  const column = exams.getByRole("columnheader", { name: /Tuesday.*Dec 1/i });
  const examCell = exams.locator("tbody td").filter({ hasText: "IT53" });
  expect((await examCell.boundingBox())!.x).toBeCloseTo((await column.boundingBox())!.x, 0);
  await expect(examCell).toHaveAttribute("rowspan", "2");
  await expect(exams.getByRole("columnheader", { name: /Monday.*Nov 30/i })).toBeVisible();
  const pdf = await page.pdf({ preferCSSPageSize: true, printBackground: true, ...(process.env.SCHEDFLOW_TRANSFER_SCREENSHOTS
    ? { path: join(process.env.SCHEDFLOW_TRANSFER_SCREENSHOTS, "class-and-assessment-grid.pdf") } : {}) });
  await info.attach("class-and-assessment-grid.pdf", { body: pdf, contentType: "application/pdf" });
});

test("parallel labs share a weekday column without covering the following booking", async ({ page, isMobile }, info) => {
  test.skip(isMobile, "PDF geometry is verified on the landscape print page");
  await workspace(page, "guest");
  const released = { ...meeting, instructor: undefined, instructorId: undefined };
  const lab = { ...released, label: "IT57A", day: 4, start: 9, end: 12, subject: "Introduction to Human Computer Interaction, Lab",
    lab: { baseSection: released.section } };
  const entries = [
    { ...released, id: "hci", label: "IT 57", subject: "Introduction to Human Computer Interaction", day: 0, start: 7, end: 9 },
    { ...released, id: "software", label: "IT 59", subject: "Software Engineering", day: 0, start: 14, end: 16 },
    { ...released, id: "software-lab", label: "IT59A", subject: "Software Engineering, Lab", day: 1, start: 8.5, end: 11.5 },
    { ...released, id: "database", label: "IT 61", subject: "Fundamentals of Database Systems", day: 2, start: 13, end: 15 },
    { ...released, id: "multimedia", label: "IT 63", subject: "Multimedia Technologies", day: 3, start: 16.5, end: 18.5 },
    { ...lab, id: "first-lab" },
    { ...lab, id: "second-lab", label: "IT57Ax", start: 9.5, end: 12.5, section: "BSIT 3Cx", roomId: "g2", roomLabel: "CISC Room 2" },
    { ...released, id: "research", day: 5, start: 7, end: 10 },
  ];
  await page.route("**/transfer/timetable?*", route => route.fulfill({ json: {
    term, version: "release-2", source: "published", mode: "schedule", week: null,
    options: { venue: [], section: [{ key: "BSIT 3C", label: "BSIT 3C" }], faculty: [] },
    groups: [{ key: "BSIT 3C", label: "BSIT 3C", entries }], entryCount: entries.length,
  } }));
  await page.getByRole("button", { name: "Weekly schedule", exact: true }).click();
  await page.getByRole("button", { name: "Section", exact: true }).click();
  await toggle(page).click();
  await expect(panel(page).getByRole("button", { name: "Print timetable" })).toBeEnabled();
  await page.emulateMedia({ media: "print" });
  const grid = page.locator(".transfer-printout");
  const friday = grid.getByRole("columnheader", { name: "Friday", exact: true });
  await expect(friday).toHaveAttribute("colspan", "2");
  const first = grid.locator("td.booked").filter({ hasText: /IT57A\s*\[/ });
  const second = grid.locator("td.booked").filter({ hasText: "IT57Ax" });
  await expect(first).toHaveAttribute("rowspan", "6");
  await expect(second).toHaveAttribute("rowspan", "6");
  const f = (await friday.boundingBox())!, a = (await first.boundingBox())!, b = (await second.boundingBox())!;
  expect(a.x).toBeCloseTo(f.x, 0);
  expect(a.x + a.width).toBeCloseTo(b.x, 0);
  expect(b.x + b.width).toBeCloseTo(f.x + f.width, 0);
  await expect(grid.getByRole("listitem").filter({ hasText: "IT57Ax" }).getByText("CISC Room 2")).toBeVisible();
  const saturday = grid.getByRole("columnheader", { name: "Saturday", exact: true });
  expect((await grid.locator("td.booked").filter({ hasText: "IT 95" }).boundingBox())!.x).toBeCloseTo((await saturday.boundingBox())!.x, 0);
  const pdf = await page.pdf({ format: "A4", landscape: true, preferCSSPageSize: true, printBackground: true, ...(process.env.SCHEDFLOW_TRANSFER_SCREENSHOTS
    ? { path: join(process.env.SCHEDFLOW_TRANSFER_SCREENSHOTS, "busy-section-grid.pdf") } : {}) });
  await info.attach("busy-section-grid.pdf", { body: pdf, contentType: "application/pdf" });
});

for (const reserved of [false, true]) {
  test(`returning from print preserves the ${reserved ? "reserved" : "class"} editor panels and tools`, async ({ page, isMobile }) => {
    test.skip(isMobile, "Editing requires a desktop viewport");
    await workspace(page, "registrar");
    const mode = page.getByRole("switch", { name: /Editor Mode/i });
    await mode.click();
    if (reserved) await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
    const left = page.getByRole("button", { name: reserved ? "Assessment Card Builder" : "Faculty Loading Cards", exact: true });
    const right = page.getByRole("button", { name: reserved ? "Built Assessment Card" : "Loaded Faculty Cards", exact: true });
    for (const control of [left, right]) {
      if (await control.getAttribute("aria-expanded") !== "true") await control.click();
    }
    await toggle(page).click();
    await panel(page).getByLabel("Timetable by").selectOption("all");
    const print = panel(page).getByRole("button", { name: "Print timetable" });
    await page.evaluate(() => { window.print = () => window.dispatchEvent(new Event("beforeprint")); });
    await print.click();
    const desktop = page.viewportSize()!;
    await page.emulateMedia({ media: "print" });
    await page.setViewportSize({ width: 790, height: 1050 });
    await page.clock.runFor(100);
    await page.setViewportSize(desktop);
    await page.emulateMedia({ media: "screen" });
    await page.evaluate(() => window.dispatchEvent(new Event("afterprint")));
    await page.clock.runFor(100);
    await expect(mode).toHaveAttribute("aria-checked", "true");
    for (const control of [left, right]) {
      await expect(control).toBeVisible();
      await expect(control).toHaveAttribute("aria-expanded", "true");
    }
    for (const name of ["Faculty requirements", "Schedule Builder", "Finalize", "Publish", ...(!reserved ? ["Class Builder"] : [])]) {
      await expect(page.getByRole("button", { name, exact: true })).toBeVisible();
    }
    await expect(print).toBeEnabled();
    await page.setViewportSize({ width: 790, height: 1050 });
    await expect(mode).toHaveCount(0);
    await expect(left).toHaveCount(0);
  });
}

test("faculty can print another faculty schedule", async ({ page }) => {
  await workspace(page, "faculty");
  await toggle(page).click();
  await panel(page).getByLabel("Timetable by").selectOption("faculty");
  const choice = panel(page).getByRole("combobox", { name: "Faculty", exact: true });
  await expect(choice).toHaveValue("My schedule · Sample Instructor");
  await choice.fill("Another");
  await choice.press("Enter");
  await expect(choice).toHaveValue("Another Instructor");
  await expect(panel(page).getByRole("button", { name: "Print timetable" })).toBeEnabled();
  await expect(panel(page).getByLabel("Version")).toHaveCount(0);
});

test("an unpublished term cannot be printed", async ({ page }) => {
  await workspace(page, "guest", false);
  await toggle(page).click();
  await expect(panel(page).getByRole("status")).toHaveText("No published timetable yet.");
  await expect(panel(page).getByRole("button", { name: "Print timetable" })).toBeDisabled();
});

test("a registrar downloads exactly the selected template and refreshes a changed timetable before downloading", async ({ page, isMobile }) => {
  test.skip(isMobile, "Registrar file editing targets supported wide viewports");
  await workspace(page, "registrar");
  let version = "5", downloadCount = 0;
  await page.route("**/transfer/timetable?*", (route) => {
    const params = new URL(route.request().url()).searchParams;
    if (params.get("format") === "ics") {
      downloadCount++;
      expect(params.get("scope")).toBe("all");
      expect(params.get("source")).toBe("draft");
      expect(params.get("version")).toBe(version);
      if (downloadCount === 1) {
        version = "6";
        return route.fulfill({ status: 409, json: { message: "The schedule changed. Refresh the preview." } });
      }
      return route.fulfill({ contentType: "text/calendar", headers: { "Content-Disposition": 'attachment; filename="reviewed.ics"' }, body: "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n" });
    }
    return route.fulfill({ json: { source: params.get("source"), version, term, options: { venue: [], section: [], faculty: [] },
      groups: params.get("scope") === "all" ? [{ key: "g1", label: "CISC Room 3", entries: [meeting] }] : [], entryCount: 1, week: null, mode: "schedule" } });
  });
  await page.route("**/transfer/data?*", (route) => {
    const params = new URL(route.request().url()).searchParams;
    if (params.get("format") === "summary") return route.fulfill({ json: { counts: { sections: 12, class_placements: 3 }, revision: 6 } });
    expect(params.get("format")).toBe("csv");
    expect(params.getAll("datasets[]")).toEqual(["sections"]);
    const template = params.get("template") === "1";
    if (!template) expect(params.get("version")).toBe("6");
    return route.fulfill({ contentType: "text/csv", headers: { "Content-Disposition": `attachment; filename="sections-${template ? "template" : "draft"}.csv"` }, body: "id,program_code\r\n" });
  });
  await toggle(page).click();
  await panel(page).getByLabel("Version").selectOption("draft");
  await panel(page).getByLabel("Timetable by").selectOption("all");
  await panel(page).getByRole("combobox", { name: /^Format/ }).selectOption("ics");
  const calendar = panel(page).getByRole("button", { name: "Download calendar" });
  await evidence(page, "registrar-export-options.png");
  await calendar.click();
  await expect(panel(page).getByRole("alert")).toContainText("The schedule changed");
  await expect(calendar).toBeDisabled();
  await panel(page).getByRole("button", { name: "Refresh preview" }).click();
  const calendarDownload = page.waitForEvent("download");
  await calendar.click();
  expect((await calendarDownload).suggestedFilename()).toBe("reviewed.ics");
  await panel(page).getByRole("combobox", { name: /^Export/ }).selectOption("template");
  await panel(page).getByLabel("File format").selectOption("csv");
  await panel(page).getByLabel("Table to include").selectOption("sections");
  const templateDownload = page.waitForEvent("download");
  await panel(page).getByRole("button", { name: "Download template" }).click();
  expect((await templateDownload).suggestedFilename()).toBe("sections-template.csv");
  await panel(page).getByRole("combobox", { name: /^Export/ }).selectOption("data");
  await expect(panel(page).getByRole("status")).toHaveText("1 table selected · 12 records");
  const draftDownload = page.waitForEvent("download");
  await panel(page).getByRole("button", { name: "Download CSV" }).click();
  expect((await draftDownload).suggestedFilename()).toBe("sections-draft.csv");
});

test("the phone landscape panel keeps its print action visible and its body scrollable", async ({ page, isMobile }) => {
  test.skip(!isMobile, "Phone landscape");
  await page.setViewportSize({ width: 844, height: 390 });
  await workspace(page, "registrar");
  await toggle(page).click();
  await expect(panel(page).getByRole("button", { name: "Import", exact: true })).toHaveCount(0);
  const box = await panel(page).boundingBox();
  expect(box!.width).toBeGreaterThan(400);
  expect((await panel(page).getByRole("button", { name: "Print timetable" }).boundingBox())!.y).toBeLessThan(350);
  expect((await panel(page).locator(".transfer-body").boundingBox())!.height).toBeGreaterThan(70);
  await evidence(page, "registrar-phone-landscape.png");
});

test("Import / Export shares the footer without covering adjacent actions", async ({ page, isMobile }) => {
  await page.setViewportSize(isMobile ? { width: 320, height: 780 } : { width: 940, height: 768 });
  await workspace(page, "registrar");
  if (!isMobile) await page.getByRole("switch", { name: "Editor mode" }).click();
  const launch = toggle(page);
  await expect(launch).toBeVisible();
  await expect(launch).toHaveAttribute("aria-label", "Import / Export");
  await expect(launch.locator(".workspace-toolbar-label")).toBeHidden();
  for (const width of isMobile ? [320, 390] : [940, 1280, 1440]) {
    await page.setViewportSize({ width, height: 780 });
    const size = await launch.boundingBox();
    expect(size!.width).toBeCloseTo(size!.height);
    expect(size!.width).toBeGreaterThanOrEqual(44);
    const covered = await page.locator(".canvas-footer button:visible").evaluateAll((buttons) => buttons.filter((button) => {
      const box = button.getBoundingClientRect();
      const hit = document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2);
      const overlaps = buttons.some((other) => {
        if (button === other) return false;
        const bounds = other.getBoundingClientRect();
        return box.left < bounds.right - 1 && box.right > bounds.left + 1 && box.top < bounds.bottom - 1 && box.bottom > bounds.top + 1;
      });
      return overlaps || !button.contains(hit) || box.left < 0 || box.right > window.innerWidth;
    }).map((button) => button.textContent?.trim() || button.getAttribute("aria-label")));
    expect(covered, `Footer buttons at width ${width}`).toEqual([]);
  }
  await launch.click();
  await expect(panel(page)).toBeVisible();
  if (!isMobile) {
    const requirements = page.getByRole("button", { name: "Faculty requirements", exact: true });
    await requirements.click();
    await expect(panel(page)).toHaveCount(0);
    await launch.click();
    await expect(requirements).toHaveAttribute("aria-expanded", "false");
  }
});

test("toolbar icons reveal labels immediately on the side facing the workspace", async ({ page, isMobile }) => {
  test.skip(isMobile, "Hover and keyboard focus are exercised on a desktop viewport.");
  await page.emulateMedia({ reducedMotion: "no-preference" });
  await workspace(page, "registrar");
  const editor = page.getByRole("switch", { name: /editor mode/i });
  await editor.click();
  const header = page.locator(".canvas-heading");
  const footer = page.locator(".canvas-footer");
  const top = ["Class Schedule", "Reserved Schedule", "Fit Center"].map(name => header.getByRole("button", { name, exact: true }));
  const bottom = ["Faculty requirements", "Schedule Builder", "Class Builder", "Finalize", "Publish", "Import / Export"]
    .map(name => footer.getByRole("button", { name, exact: true }));
  const about = footer.getByRole("link", { name: "About SchedFlow", exact: true });

  for (const [buttons, topBar] of [[ [...top, editor], true ], [ [...bottom, about], false ]] as const) {
    for (const button of buttons) {
      await expect(button.locator("svg.workspace-nav-icon")).toBeVisible();
      const label = button.locator(".workspace-toolbar-label");
      await button.hover();
      await expect(label).toHaveCSS("transition-delay", "0s");
      await expect(label).toHaveCSS("opacity", "1");
      const target = (await button.boundingBox())!;
      const tooltip = (await label.boundingBox())!;
      expect(target.width).toBe(target.height);
      expect(topBar ? tooltip.y : target.y).toBeGreaterThan(topBar ? target.y + target.height : tooltip.y + tooltip.height);
      expect(tooltip.x).toBeGreaterThanOrEqual(0);
      expect(tooltip.x + tooltip.width).toBeLessThanOrEqual(page.viewportSize()!.width);
    }
    if (topBar) await evidence(page, "toolbar-top-tooltip.png");
  }

  const publication = footer.getByRole("button", { name: "Publish", exact: true });
  await publication.hover();
  const publishLabel = publication.locator(".workspace-toolbar-label");
  await publishLabel.hover();
  await expect(publishLabel).toHaveCSS("opacity", "1");
  await evidence(page, "toolbar-bottom-tooltip.png");
  await page.keyboard.press("Escape");
  await expect(publishLabel).toBeHidden();

  await page.mouse.move(1, 1);
  await page.keyboard.press("Tab");
  await top[0].focus();
  const classLabel = top[0].locator(".workspace-toolbar-label");
  await expect(classLabel).toHaveCSS("opacity", "1");
  await page.emulateMedia({ reducedMotion: "reduce" });
  await expect(classLabel).toHaveCSS("transition-duration", "0s");
});

test("a complete departmental replacement requires explicit approval of its proposed removal", async ({ page, isMobile }) => {
  test.skip(isMobile, "Registrar imports require a supported wide viewport");
  await workspace(page, "registrar");
  const key = "class_placements:withdraw:sample-placement";
  await page.route("**/transfer/review", (route) => {
    expect(route.request().postData()).toContain('"previousVersion":"2026-1"');
    expect(route.request().postData()).not.toContain('name="selected"');
    return route.fulfill({ json: { reviewId: "source-v2", expectedRevision: 4, expiresAt: term.endsOn,
      warnings: [], sheets: [{ name: "class_placements", count: 0 }], columns: { class_placements: ["id", "room_id"] },
      rows: [{ key, dataset: "class_placements", row: "previous release", label: "IT 95 · BSIT 3C", status: "update",
        message: "Withdraw this previously accepted placement. Its card stays in the draft.",
        before: { id: "sample-placement", room_id: "g1" }, after: {} }] } });
  });
  await page.route("**/transfer/apply", (route) => {
    expect(route.request().postDataJSON()).toEqual({ reviewId: "source-v2", selected: [key], updates: [key] });
    return route.fulfill({ json: { applied: 1, skipped: 0, unchanged: 0, revision: 5 } });
  });
  await toggle(page).click();
  await panel(page).getByRole("button", { name: "Import", exact: true }).click();
  await panel(page).getByLabel("Import file").setInputFiles({ name: "replacement.csv", mimeType: "text/csv", buffer: Buffer.from("id,card_id,room_id\n") });
  await panel(page).getByText("Departmental timetable replacement", { exact: true }).click();
  await panel(page).getByLabel("Replace one department’s venue timetable").check();
  await panel(page).getByLabel("Issuing department").fill("Example department");
  await panel(page).getByLabel("Venue ID").fill("g1");
  await panel(page).getByLabel("New source version").fill("2026-2");
  await panel(page).getByLabel("Previous version, if any").fill("2026-1");
  const review = panel(page).getByRole("button", { name: "Review changes", exact: true });
  await expect(review).toBeDisabled();
  await panel(page).getByLabel("This file is complete for this venue and schedule.").check();
  await review.click();
  await expect(panel(page).getByText("Remove placement", { exact: true })).toBeVisible();
  const apply = panel(page).getByRole("button", { name: "Apply to draft" });
  await expect(apply).toBeDisabled();
  await panel(page).getByRole("checkbox", { name: /previous release/ }).check();
  await apply.click();
  await expect(panel(page).getByRole("status")).toHaveText("1 applied, 0 skipped, 0 unchanged. Draft revision 5.");
});

test("one reference correction can fill matching rows while preserving another row’s explicit override", async ({ page, isMobile }) => {
  test.skip(isMobile, "Registrar imports require a supported wide viewport");
  await workspace(page, "registrar");
  let reviews = 0;
  await page.route("**/transfer/review", (route) => {
    reviews++;
    if (reviews === 2) {
      const post = route.request().postData()!;
      expect(post).toContain('"class_placements:2":{"room_id":"g1"}');
      expect(post).toContain('"class_placements:3":{"room_id":"g2"}');
      expect(post).toContain('"class_placements:4":{"room_id":"g1"}');
      expect(post).not.toContain('"assessment_placements:5":{"room_id"');
    }
    const rows = ["class_placements", "class_placements", "class_placements", "assessment_placements"].map((dataset, i) => ({
      key: dataset + ":" + (i + 2), dataset, row: i + 2, label: "Sample class " + (i + 1),
      status: reviews === 1 ? "blocked" : "ready", before: null, after: { room_id: "Science hall" }, message: "Choose the correct venue.",
    }));
    return route.fulfill({ json: { reviewId: "aliases-" + reviews, rows, columns: { class_placements: ["room_id"], assessment_placements: ["room_id"] },
      sheets: [{ name: "class_placements", count: 3 }, { name: "assessment_placements", count: 1 }], warnings: [] } });
  });
  await toggle(page).click();
  await panel(page).getByRole("button", { name: "Import", exact: true }).click();
  await panel(page).getByLabel("Import file").setInputFiles({ name: "venues.xlsx", mimeType: "application/octet-stream", buffer: Buffer.from("fixture") });
  await panel(page).getByRole("button", { name: "Review changes", exact: true }).click();
  const rows = panel(page).locator(".transfer-review-row");
  for (const index of [1, 0]) {
    await rows.nth(index).getByText("Review and correct", { exact: true }).click();
    await rows.nth(index).getByLabel("room_id").fill(index === 1 ? "g2" : "g1");
  }
  await rows.nth(0).getByRole("button", { name: "Use for 1 matching row", exact: true }).click();
  await expect(rows.nth(1).getByLabel("room_id")).toHaveValue("g2");
  await expect(rows.nth(2).getByLabel("room_id")).toHaveValue("g1");
  await expect(rows.nth(3).getByLabel("room_id")).toHaveValue("Science hall");
  await expect(panel(page).getByRole("button", { name: "Apply to draft" })).toHaveCount(0);
  await panel(page).getByRole("button", { name: "Review again" }).click();
  await expect(panel(page).getByRole("button", { name: "Apply to draft" })).toBeEnabled();
});

test("registrar retains a review, skips a blocked row, rechecks a stale draft and applies once", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editing requires a supported wide viewport");
  await workspace(page, "registrar");
  let reviews = 0;
  const applies: { reviewId: string; selected: string[]; updates: string[] }[] = [];
  await page.route("**/transfer/review", (route) => route.fulfill({ json: {
    reviewId: `review-${++reviews}`, expectedRevision: reviews + 3, expiresAt: "2026-12-01", warnings: [], sheets: [{ name: "class_placements", count: 2 }],
    columns: { class_placements: ["room_id"] }, rows: [
      { key: "class_placements:2", dataset: "class_placements", row: 2, label: "BSIT 3C · IT 95", status: "ready", message: "", before: null, after: { room_id: "g1" } },
      { key: "class_placements:3", dataset: "class_placements", row: 3, label: "BSIT 1A · GEC 11", status: "blocked",
        message: "CISC Room 2 is occupied on Monday at 10 AM.", before: null, after: { room_id: "g2" } },
    ],
  } }));
  await page.route("**/transfer/apply", (route) => {
    applies.push(route.request().postDataJSON());
    return applies.length === 1 ? route.fulfill({ status: 409, json: { message: "The term changed. Review this file again." } })
      : route.fulfill({ json: { applied: 1, skipped: 1, unchanged: 0, revision: 6 } });
  });
  await toggle(page).click();
  await panel(page).getByRole("button", { name: "Import", exact: true }).click();
  await panel(page).getByLabel("Import file").setInputFiles({ name: "class-placements.csv", mimeType: "text/csv", buffer: Buffer.from("room_id\ng1\ng2\n") });
  await panel(page).getByRole("button", { name: "Review changes" }).click();
  const apply = panel(page).getByRole("button", { name: "Apply to draft" });
  await expect(apply).toBeDisabled();
  await evidence(page, "registrar-import-review.png");
  await panel(page).getByRole("checkbox", { name: /Row 3/ }).uncheck();
  await panel(page).getByRole("button", { name: "Export", exact: true }).click();
  await panel(page).getByRole("button", { name: "Import", exact: true }).click();
  await expect(apply).toBeEnabled();
  await apply.click();
  await expect(panel(page).getByRole("alert")).toContainText("The term changed");
  await panel(page).getByRole("button", { name: "Review again" }).click();
  await expect(panel(page).getByRole("checkbox", { name: /Row 3/ })).not.toBeChecked();
  await apply.click();
  await expect(panel(page).getByText("1 applied, 1 skipped, 0 unchanged. Draft revision 6.")).toBeVisible();
  expect(applies).toEqual([{ reviewId: "review-1", selected: ["class_placements:2"], updates: [] },
    { reviewId: "review-2", selected: ["class_placements:2"], updates: [] }]);
});

test("manual import pins its review to the pending proposal and asks again after a version change", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editing requires a supported wide viewport");
  const id = "a4b7a47d-01a0-4aed-bc65-f4810ced4aa4";
  const editor: EditorVersion = { revision: 6, proposal: { id, version: 1 } };
  await workspace(page, "registrar", true, editor);
  const first = "class_placements:2";
  const second = "class_placements:3";
  let reviews = 0;
  let applies = 0;
  await page.route("**/transfer/review", (route) => {
    reviews += 1;
    const data = route.request().postData()!;
    expect(data).toContain('name="proposal"');
    expect(data).toContain(JSON.stringify(editor.proposal));
    if (reviews === 2) {
      expect(data).toContain(JSON.stringify({ [first]: { room_id: "g3" } }));
      expect(data).not.toContain(JSON.stringify([second]));
    }
    return route.fulfill({ json: { reviewId: `pending-${reviews}`, expectedRevision: 6, proposal: editor.proposal, warnings: [],
      sheets: [{ name: "class_placements", count: 2 }], columns: { class_placements: ["room_id"] }, rows: [
        { key: first, dataset: "class_placements", row: 2, label: "BSIT 3C · IT 95", status: "ready", message: "", before: null, after: { room_id: "g1" } },
        { key: second, dataset: "class_placements", row: 3, label: "BSIT 2A · IT 51", status: "update", message: "", before: { room_id: "g1" }, after: { room_id: "g2" } },
      ] } });
  });
  await page.route("**/transfer/apply", (route) => {
    applies += 1;
    expect(route.request().postDataJSON()).toEqual({ reviewId: "pending-2", proposal: { id, version: 2 }, selected: [first, second], updates: [second] });
    editor.proposal = { id, version: 3 };
    return route.fulfill({ json: { applied: 2, skipped: 0, unchanged: 0, revision: 6, proposal: editor.proposal } });
  });
  const mode = page.getByRole("switch", { name: /Editor Mode/i });
  await mode.click();
  await expect(mode).toBeChecked();
  await toggle(page).click();
  await panel(page).getByRole("button", { name: "Import", exact: true }).click();
  await panel(page).getByLabel("Import file").setInputFiles({ name: "class-placements.csv", mimeType: "text/csv", buffer: Buffer.from("room_id\ng1\ng2\n") });
  await panel(page).getByRole("button", { name: "Review changes" }).click();
  await expect(panel(page).getByText("Pending Tuki review · version 1", { exact: true })).toBeVisible();
  const update = panel(page).getByRole("checkbox", { name: /Row 3/ });
  await update.check();
  await expect(panel(page).getByRole("button", { name: "Apply to pending review" })).toBeEnabled();
  await panel(page).getByRole("combobox", { name: /^Show/ }).selectOption("all");
  const row = panel(page).locator(".transfer-review-row").first();
  await row.getByText("Compare values", { exact: true }).click();
  await row.getByRole("textbox", { name: "room_id" }).fill("g3");
  editor.proposal = { id, version: 2 };
  await page.clock.fastForward(65000);
  await expect(panel(page).getByText("The pending review changed. Review this file again.")).toBeVisible();
  await expect(panel(page).getByText("class-placements.csv", { exact: true })).toBeVisible();
  await expect(row.getByRole("textbox", { name: "room_id" })).toHaveValue("g3");
  expect(applies).toBe(0);
  await panel(page).getByRole("button", { name: "Review again" }).click();
  await expect(panel(page).getByText("Pending Tuki review · version 2", { exact: true })).toBeVisible();
  await expect(update).not.toBeChecked();
  await update.check();
  await panel(page).getByRole("button", { name: "Apply to pending review" }).click();
  await expect(panel(page).getByText("2 applied, 0 skipped, 0 unchanged. Saved to Pending Tuki review · version 3.")).toBeVisible();
  expect(applies).toBe(1);
});

test("chat CSV evidence uses the normal import review and stages once after correcting a shifted column", async ({ page, isMobile }) => {
  if (isMobile) await page.setViewportSize({ width: 320, height: 680 });
  const editor: EditorVersion = { revision: 6 };
  await workspace(page, "registrar", true, editor, true);
  const chat = { id: "c41fbea4-484e-426d-a646-3b1609cebbaf", title: "Timetable evidence" };
  const jobId = "a41fbea4-484e-426d-a646-3b1609cebbaf";
  const attachmentId = "bc3856c0-e0f4-4934-9fbf-0203d5187b4c";
  const ref = { chatId: chat.id, jobId, attachmentId };
  const key = "class_placements:2";
  const rowEvidence = { kind: "csv", name: "rooms.csv", row: 2,
    cells: { room_id: "A", "Column E": "E" }, raw: { room_id: "", "Column E": "Room 3" } };
  let reviews = 0;
  let staged = 0;
  await page.route("**/tuki/chats?*", route => route.fulfill({ json: { hasMore: false, chats: [chat] } }));
  await page.route(`**/tuki/chats/${chat.id}`, route => route.fulfill({ json: { chat, hasEarlier: false, messages: [{
    ordinal: 2, requestId: jobId, role: "assistant", content: "Processing was requested.", metadata: { intakeJob: { id: jobId, status: "queued" } },
  }] } }));
  await page.route(`**/tuki/chats/${chat.id}/intake-jobs/${jobId}`, route => route.fulfill({ json: { job: { id: jobId, status: "ready", result: { files: [
    { attachment: { id: attachmentId, name: "rooms.csv" }, findings: { kind: "csv", rowCount: 1, table: { columns: ["room_id", "Column E"] } } },
    { attachment: { id: "2c3856c0-e0f4-4934-9fbf-0203d5187b4c", name: "notes.txt" }, findings: { kind: "txt", rowCount: 0, message: "No timetable rows found." } },
  ] } } } }));
  await page.route("**/tuki/proposals", route => route.fulfill({ json: { history: [], pending: editor.proposal && {
    ...editor.proposal, chatId: chat.id, termId: term.id, status: "pending", changes: [], adjustments: [],
  } } }));
  await page.route("**/transfer/review", route => {
    reviews += 1;
    const data = route.request().postData()!;
    expect(data).toContain(JSON.stringify(ref));
    expect(data).not.toContain('name="file"');
    if (reviews === 2) {
      expect(data).toContain(JSON.stringify({ class_placements: { room_id: "", "Column E": "room_id" } }));
      expect(data).toContain(JSON.stringify({ [key]: { room_id: "g1" } }));
    }
    return route.fulfill({ json: { reviewId: `chat-import-${reviews}`, expectedRevision: 6, intake: ref, warnings: [],
      sheets: [{ name: "class_placements", count: 1 }], columns: { class_placements: ["room_id"] }, rows: [
        { key, dataset: "class_placements", row: 2, label: "IT 95 · BSIT 3C", status: reviews === 1 ? "blocked" : "ready",
          message: reviews === 1 ? "Choose the correct venue." : "", before: null, after: { room_id: reviews === 1 ? "" : "g1" }, evidence: rowEvidence },
      ] } });
  });
  await page.route("**/transfer/apply", route => {
    staged += 1;
    expect(route.request().postDataJSON()).toEqual({ reviewId: "chat-import-2", selected: [key], updates: [] });
    editor.proposal = { id: "4c3856c0-e0f4-4934-9fbf-0203d5187b4c", version: 1 };
    return route.fulfill({ json: { applied: 1, skipped: 0, unchanged: 0, revision: 6, staged: true, proposal: editor.proposal } });
  });
  const launch = page.getByRole("button", { name: "Open Tuki chat" });
  await launch.click();
  await expect(page.getByRole("list", { name: "File findings" }).getByText("rooms.csv")).toBeVisible();
  if (isMobile) {
    await expect(page.getByRole("button", { name: "Review rows from rooms.csv" })).toHaveCount(0);
    return;
  }
  await page.getByRole("button", { name: "Review rows from rooms.csv" }).press("Enter");
  await expect(panel(page).getByRole("heading", { name: "Import / Export" })).toBeFocused();
  await expect(panel(page).getByRole("button", { name: "Import", exact: true })).toHaveAttribute("aria-pressed", "true");
  await expect(panel(page).getByLabel("Import file")).toHaveCount(0);
  await expect(panel(page).getByRole("button", { name: "Review changes" })).toBeDisabled();
  await panel(page).getByRole("combobox", { name: /^CSV contains/ }).selectOption("class_placements");
  await panel(page).getByRole("button", { name: "Review changes" }).click();
  await expect(panel(page).getByText("Source · rooms.csv · Row 2")).toBeVisible();
  await panel(page).getByText("Source · rooms.csv · Row 2").click();
  await expect(panel(page).getByText("E · Column E")).toBeVisible();
  await expect(panel(page).getByText("Room 3", { exact: true })).toBeVisible();
  await panel(page).getByText("Map column headings", { exact: true }).click();
  await panel(page).getByLabel("File heading").fill("room_id");
  await panel(page).getByRole("button", { name: "Ignore column" }).click();
  await panel(page).getByLabel("File heading").fill("Column E");
  await panel(page).getByLabel("Template heading").fill("room_id");
  await panel(page).getByRole("button", { name: "Map heading" }).click();
  await panel(page).getByText("Review and correct", { exact: true }).click();
  await panel(page).getByRole("textbox", { name: "room_id", exact: true }).fill("g1");
  await panel(page).getByRole("button", { name: "Review again" }).click();
  await panel(page).getByRole("button", { name: "Stage for Tuki review" }).click();
  await expect(panel(page).getByText("1 applied, 0 skipped, 0 unchanged. Staged for Tuki review · version 1.")).toBeVisible();
  expect(staged).toBe(1);
  await panel(page).getByRole("button", { name: "Close Import / Export" }).click();
  await launch.click();
  await expect(page.getByText("Approve or decline the pending Tuki proposal before staging more rows.")).toBeVisible();
  await expect(page.getByRole("button", { name: "Review rows from rooms.csv" })).toHaveCount(0);
});
