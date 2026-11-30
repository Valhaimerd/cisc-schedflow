import { expect, test } from "./workspace-test";
import { buildExamCard } from "./exam-builder-workflow";

test("phones only offer viewing mode, including in landscape", async ({ page, isMobile }) => {
  test.skip(!isMobile, "Uses a phone with touch input.");

  await page.goto("/explore");
  const editor = page.getByRole("switch", { name: "Editor mode" });
  const room = page.getByRole("button", { name: "CISC Room 3", exact: true });
  const weekToggle = page.getByRole("button", { name: "Weekly schedule" });
  const week = page.getByRole("complementary", { name: "Weekly schedule" });
  await expect(editor).toHaveCount(0);
  await room.tap();
  await expect(room).toHaveAttribute("aria-pressed", "true");
  await expect(week.getByRole("heading", { name: "CISC Room 3", exact: true })).toBeVisible();
  await expect(page.getByRole("dialog")).toHaveCount(0);
  await weekToggle.tap();

  await page.setViewportSize({ width: 932, height: 430 });
  await expect(editor).toHaveCount(0);
  await expect(page.getByRole("button", { name: "Schedule Builder", exact: true })).toHaveCount(0);
  await expect(page.getByRole("button", { name: "Faculty requirements" })).toHaveCount(0);
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).tap();
  await expect(page.getByRole("button", { name: "Reserved Schedule", exact: true })).toHaveAttribute("aria-pressed", "true");
  await expect(page.getByRole("button", { name: "Schedule Builder", exact: true })).toHaveCount(0);
  await expect(page.getByRole("button", { name: "Faculty requirements", exact: true })).toHaveCount(0);
  await page.getByRole("button", { name: "CISC Laboratory 11", exact: true }).tap();
  await expect(week.getByRole("heading", { name: "CISC Laboratory 11", exact: true })).toBeVisible();
  await expect(week.getByRole("button", { name: /Introduction to Computing, Lab practical/ })).toBeVisible();
});

test("the account and about cards match navigation and open from the map footer", async ({ page, isMobile }) => {
  await page.goto("/explore");
  const account = page.getByRole("group", { name: "Account", exact: true });
  const login = account.getByRole("button", { name: "Log in", exact: true });
  const about = page.getByRole("link", { name: "About SchedFlow", exact: true });
  const terms = page.getByRole("group", { name: "Schedule term" });
  const navigation = page.getByRole("group", { name: "Timetable view", exact: true });
  await expect(account).toBeVisible({ timeout: 3000 });
  await expect(account.getByRole("button")).toHaveCount(1);
  await expect(login.locator('[data-icon="account"]')).toBeVisible();
  await expect(page.getByRole("button", { name: "Sign up", exact: true })).toHaveCount(0);
  await expect(about).toBeInViewport({ ratio: 1 });
  const accountBounds = (await account.boundingBox())!;
  const aboutBounds = (await about.boundingBox())!;
  const navBounds = (await navigation.boundingBox())!;
  expect(accountBounds.height).toBe(navBounds.height);
  expect(aboutBounds.height).toBe(navBounds.height);
  expect(aboutBounds.y).toBe(accountBounds.y);
  expect(aboutBounds.x).toBeGreaterThan(accountBounds.x + accountBounds.width);

  await login.press("Enter");
  const loginDialog = page.getByRole("dialog", { name: "Log in" });
  await expect(loginDialog).toContainText("Sign-in is unavailable in this preview.");
  await page.keyboard.press("Escape");
  await expect(loginDialog).toBeHidden();
  await expect(login).toBeFocused();
  await expect(about).toHaveAttribute("href", "/welcome");

  if (isMobile) {
    await page.setViewportSize({ width: 320, height: 600 });
    await expect(about).toBeInViewport({ ratio: 1 });
    await expect(terms).toBeInViewport({ ratio: 1 });
    const compactAbout = (await about.boundingBox())!;
    expect(320 - compactAbout.x - compactAbout.width).toBeGreaterThanOrEqual(accountBounds.x);
  } else {
    await page.setViewportSize({ width: 900, height: 768 });
    await page.getByRole("switch", { name: "Editor mode" }).click();
    const builder = page.getByRole("button", { name: "Schedule Builder", exact: true });
    await expect(builder).toBeInViewport({ ratio: 1 });
    expect((await builder.boundingBox())!.y).toBeLessThan((await about.boundingBox())!.y);
    expect((await terms.boundingBox())!.x).toBeGreaterThan((await about.boundingBox())!.x + aboutBounds.width);
  }
});

test("narrowing an editor session returns to viewing mode", async ({ page, isMobile }) => {
  test.skip(isMobile, "Starts in a desktop editor session.");

  await page.goto("/explore");
  const editor = page.getByRole("switch", { name: "Editor mode" });
  const semester = page.getByRole("combobox", { name: "Semester" });
  const room = page.getByRole("button", { name: "CISC Room 3", exact: true });
  const dialog = page.getByRole("dialog", { name: "Room schedule editor" });
  await editor.click();
  await semester.selectOption("2");
  await page.getByRole("button", { name: "Faculty requirements", exact: true }).click();
  await room.press("Enter");
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).press("Enter");
  await expect(dialog).toBeVisible();

  await page.setViewportSize({ width: 390, height: 844 });
  await expect(editor).toHaveCount(0);
  await expect(dialog).toHaveCount(0);
  await expect(page.getByRole("combobox", { name: "Building floor" })).toBeFocused();
  await expect(semester).toHaveValue("1");
  await expect(page.getByRole("complementary", { name: "Weekly schedule" })).toBeVisible();

  await page.setViewportSize({ width: 1024, height: 768 });
  await expect(editor).not.toBeChecked();
  await expect(dialog).toHaveCount(0);
});

test("public map fills the workspace and selecting rooms opens their weekly schedules", async ({ page, isMobile }, testInfo) => {
  const errors: string[] = [];
  page.on("pageerror", (error) => errors.push(error.message));
  await page.goto("/explore?signin=1&date=2026-11-12");

  await expect(page.getByRole("main", { name: "CISC building map" })).toBeVisible();
  await expect(page.getByText(/^(CISC building|Illustrative floor plan)$/)).toHaveCount(0);
  const floor = page.getByRole("combobox", { name: "Building floor" });
  await expect(floor).toHaveValue("0");
  await expect(floor.getByRole("option")).toHaveText(["Ground floor", "Second floor"]);
  await expect(page.getByRole("button", { name: /sign in|filters|view schedule/i })).toHaveCount(0);
  await expect(page.getByRole("searchbox")).toHaveCount(0);
  await expect(page.getByRole("complementary")).toHaveCount(0);
  await expect(page.getByRole("dialog")).toHaveCount(0);
  await expect(page.getByLabel("Choose a date")).toBeHidden();
  await expect(page.getByText(/no bookings|no classes scheduled/i)).toHaveCount(0);

  const map = page.locator(".floor-canvas");
  const layout = await map.boundingBox();
  const viewport = await page.evaluate(() => ({ width: innerWidth, height: innerHeight }));
  expect(layout).toEqual({ x: 0, y: 0, ...viewport });

  await expect(page.locator(".map-room")).toHaveCount(5);
  const conference = page.getByRole("button", { name: "Conference Room" });
  const weekToggle = page.getByRole("button", { name: "Weekly schedule" });
  const week = page.getByRole("complementary", { name: "Weekly schedule" });
  if (isMobile) await conference.tap();
  else await conference.click();
  await expect(conference).toHaveAttribute("aria-pressed", "true");
  await expect(weekToggle).toHaveAttribute("aria-expanded", "true", { timeout: 3000 });
  await expect(week.getByRole("heading", { name: "Conference Room", exact: true })).toBeVisible();
  expect(await map.boundingBox()).toEqual(layout);
  await page.screenshot({ path: testInfo.outputPath("ground-floor.png") });

  await week.getByRole("button", { name: "Section", exact: true }).click();
  await weekToggle.click();
  await expect(week).toBeHidden();
  await conference.press("Enter");
  await expect(week.getByRole("heading", { name: "Conference Room", exact: true })).toBeVisible();
  await expect(week.getByRole("button", { name: "Room / Venue" })).toHaveAttribute("aria-pressed", "true");
  await weekToggle.click();

  const background = { x: 15, y: viewport.height / 2 };
  if (isMobile) await map.tap({ position: background });
  else await map.click({ position: background });
  await expect(conference).toHaveAttribute("aria-pressed", "false");

  await floor.selectOption({ label: "Second floor" });
  await expect(page.locator(".map-room")).toHaveCount(7);
  await expect(floor).toHaveValue("1");
  await expect(page.locator(".map-room[aria-pressed=true]")).toHaveCount(0);
  const training = page.getByRole("button", { name: "CISC Training Room" });
  if (isMobile) await training.tap();
  else await training.click();
  await expect(training).toHaveAttribute("aria-pressed", "true");
  await expect(week.getByRole("heading", { name: "CISC Training Room", exact: true })).toBeVisible();
  await page.screenshot({ path: testInfo.outputPath("second-floor.png") });

  await floor.selectOption({ label: "Ground floor" });
  await expect(floor).toHaveValue("0");
  await expect(conference).toHaveAttribute("aria-pressed", "false");
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(await page.evaluate(() => innerWidth));
  expect(errors).toEqual([]);
});

test("floating controls switch timetable and editor state without moving the map", async ({ page, isMobile }, testInfo) => {
  await page.goto("/explore");

  const map = page.locator(".floor-canvas");
  const bounds = await map.boundingBox();
  const initialView = (await map.getAttribute("viewBox"))!;
  const classSchedule = page.getByRole("button", { name: "Class Schedule", exact: true });
  const reservedSchedule = page.getByRole("button", { name: "Reserved Schedule", exact: true });
  const editor = page.getByRole("switch", { name: "Editor mode" });
  const header = page.locator(".canvas-heading");
  const floor = header.getByRole("combobox", { name: "Building floor" });
  const fit = header.getByRole("button", { name: "Fit Center" });
  const weeklyToggle = header.getByRole("button", { name: "Weekly schedule" });
  const footer = page.locator(".canvas-footer");
  const about = footer.getByRole("link", { name: "About SchedFlow" });
  const textSize = await classSchedule.evaluate((button) => getComputedStyle(button).fontSize);
  const activeColor = await classSchedule.evaluate((button) => getComputedStyle(button).backgroundColor);
  await expect(floor).toHaveValue("0");
  await expect(header.locator(".floor-mark")).toHaveText("G");
  await expect(weeklyToggle).toHaveCSS("background-color", "rgb(255, 255, 255)");
  for (const control of [reservedSchedule, floor, fit, weeklyToggle, about, footer.getByRole("combobox", { name: "Semester" })]) {
    await expect(control).toHaveCSS("font-size", textSize);
  }
  for (const control of [classSchedule, reservedSchedule, fit, about]) {
    await expect(control.locator("svg[aria-hidden=true]")).toBeVisible();
  }
  await expect(footer.getByText("Academic year", { exact: true })).toHaveCount(0);
  await expect(footer.getByText("Semester", { exact: true })).toHaveCount(0);
  await expect(fit).toBeVisible();
  await expect(page.getByRole("button", { name: /^Zoom (in|out)$/ })).toHaveCount(0);
  await expect(page.getByLabel("Zoom level")).toHaveCount(0);
  await expect(classSchedule).toHaveAttribute("aria-pressed", "true");
  if (!isMobile) {
    await expect(editor).not.toBeChecked();
    await expect(editor).toHaveText("View Mode");
    await expect(editor.locator("svg[data-icon=view]")).toBeVisible();
    await expect(editor).toHaveCSS("background-color", "rgb(255, 255, 255)");
  }

  const modeBounds = (await page.getByRole("group", { name: "Timetable view" }).boundingBox())!;
  const floorViewBounds = (await page.locator(".floor-view-controls").boundingBox())!;
  const editorBounds = isMobile ? null : await editor.boundingBox();
  const floorBounds = (await floor.boundingBox())!;
  const fitBounds = (await fit.boundingBox())!;
  if (editorBounds) {
    const tabBounds = (await classSchedule.boundingBox())!;
    expect(editorBounds.height).toBe(tabBounds.height);
    expect(editorBounds.y).toBe(tabBounds.y);
    expect(editorBounds.width).toBeGreaterThan(100);
    await expect(editor).toHaveCSS("font-size", await classSchedule.evaluate((button) => getComputedStyle(button).fontSize));
  }
  expect(fitBounds.x).toBeGreaterThan(floorBounds.x + floorBounds.width);
  expect(fitBounds.y + fitBounds.height / 2).toBeCloseTo(floorBounds.y + floorBounds.height / 2, 0);
  const topLeft = Math.min(modeBounds.x, editorBounds?.x ?? modeBounds.x, floorViewBounds.x);
  const topRight = Math.max(
    modeBounds.x + modeBounds.width,
    editorBounds ? editorBounds.x + editorBounds.width : modeBounds.x,
    floorViewBounds.x + floorViewBounds.width,
  );
  const topCenter = (topLeft + topRight) / 2;
  expect(topCenter).toBeCloseTo(bounds!.x + bounds!.width / 2, 0);

  const room = page.getByRole("button", { name: "Conference Room", exact: true });
  await room.click();
  await expect(weeklyToggle).toHaveCSS("background-color", activeColor);
  await map.dispatchEvent("wheel", { deltaY: -100 });
  await expect(map).not.toHaveAttribute("viewBox", initialView);
  const zoomed = await map.getAttribute("viewBox");

  if (!isMobile) {
    await editor.press("Space");
    await expect(editor).toBeChecked();
    await expect(editor).toHaveText("Editor Mode");
    await expect(editor.locator("svg[data-icon=edit]")).toBeVisible();
    expect(await editor.boundingBox()).toEqual(editorBounds);
    expect(await floor.boundingBox()).toEqual(floorBounds);
    await expect(editor).toHaveCSS("background-color", activeColor);
    const requirementsToggle = footer.getByRole("button", { name: "Faculty requirements", exact: true });
    await requirementsToggle.click();
    await expect(page.getByRole("region", { name: "Faculty requirements", exact: true })).toBeVisible();
    await expect(requirementsToggle).toHaveCSS("background-color", activeColor);
    for (const name of ["Schedule Builder", "Finalize"]) {
      const control = footer.getByRole("button", { name, exact: true });
      await expect(control).toHaveCSS("font-size", textSize);
      await expect(control.locator("svg[aria-hidden=true]")).toBeVisible();
    }
  }
  await expect(page.getByText("Select a room to open the schedule editor.")).toHaveCount(0);
  await reservedSchedule.press("Enter");
  await expect(reservedSchedule).toHaveAttribute("aria-pressed", "true");
  await expect(classSchedule).toHaveAttribute("aria-pressed", "false");
  const requirements = page.getByRole("region", { name: "Faculty requirements", exact: true });
  if (isMobile) await expect(requirements).toHaveCount(0);
  else await expect(requirements).toContainText("Assessment requests");
  await expect(room).toHaveAttribute("aria-pressed", "true");
  await expect(map).toHaveAttribute("viewBox", zoomed!);
  expect(await map.boundingBox()).toEqual(bounds);
  await page.screenshot({ path: testInfo.outputPath("reserved-schedule-editor.png") });

  if (!isMobile) {
    await editor.click();
    await expect(editor).toHaveText("View Mode");
    await expect(editor).toHaveCSS("background-color", "rgb(255, 255, 255)");
  }
  await expect(reservedSchedule).toHaveAttribute("aria-pressed", "true");
  await expect(map).toHaveAttribute("viewBox", zoomed!);
  expect(await map.boundingBox()).toEqual(bounds);
  await floor.selectOption("1");
  await expect(header.locator(".floor-mark")).toHaveText("2");
});

test("academic year and semester follow the viewing and editing ranges", async ({ page, isMobile }) => {
  await page.goto("/explore");
  const editor = page.getByRole("switch", { name: "Editor mode" });
  const year = page.getByRole("combobox", { name: "Academic year" });
  const semester = page.getByRole("combobox", { name: "Semester" });
  const map = page.locator(".floor-canvas");
  const layout = await map.boundingBox();
  const view = await map.getAttribute("viewBox");
  await expect(year).toHaveValue("2026", { timeout: 2000 });
  await expect(year.getByRole("option")).toHaveText(["2025–2026", "2026–2027"]);
  await expect(semester.getByRole("option")).toHaveText(["First semester"]);
  await page.evaluate(async () => { await document.fonts.ready; });
  const term = page.getByRole("group", { name: "Schedule term" });
  const termLayout = () => Promise.all([term.boundingBox(), year.boundingBox(), semester.boundingBox()]);
  const viewingTermLayout = await termLayout();

  await year.selectOption("2025");
  await expect(semester.getByRole("option")).toHaveText(["First semester", "Second semester", "Midyear"]);
  await semester.selectOption("2");
  expect(await termLayout()).toEqual(viewingTermLayout);
  await page.getByRole("button", { name: "Weekly schedule" }).click();
  const week = page.getByRole("complementary", { name: "Weekly schedule" });
  await week.getByRole("combobox", { name: "Find a venue" }).selectOption({ label: "CISC Room 3" });
  await expect(week.getByRole("heading", { name: "CISC Room 3", exact: true })).toBeVisible();
  await expect(week.getByText("No sample schedules for this term.")).toBeVisible();
  await expect(week.getByLabel("Choose a date")).toHaveCount(0);
  await expect(week.getByRole("button", { name: /Introduction to Computing/ })).toHaveCount(0);
  await week.getByRole("button", { name: "Section", exact: true }).click();
  const sections = week.getByRole("combobox", { name: "Find a section" });
  await expect(sections).toBeDisabled();
  await expect(sections.getByRole("option")).toHaveText(["No sections for this term"]);
  await year.selectOption("2026");
  await expect(sections).toBeEnabled();
  await expect(sections).toHaveValue("BSIT 1A");
  await expect(week.getByRole("button", { name: /Physical Education/ })).toBeVisible();
  await year.selectOption("2025");
  await semester.selectOption("2");
  if (isMobile) {
    await page.setViewportSize({ width: 320, height: 600 });
    await expect(term).toBeInViewport({ ratio: 1 });
    return;
  }

  await editor.click();
  await expect(year).toHaveValue("2025");
  await expect(semester).toHaveValue("2");
  await expect(year.getByRole("option")).toHaveText(["2025–2026", "2026–2027", "2027–2028"]);
  await expect(semester.getByRole("option")).toHaveText(["First semester", "Second semester", "Midyear"]);
  await year.selectOption("2026");
  await expect(year).toHaveValue("2026");
  const [editorTerm, editorYear, editorSemester] = (await termLayout()).map((bounds) => bounds!);
  const [viewingTerm, viewingYear, viewingSemester] = viewingTermLayout.map((bounds) => bounds!);
  expect(editorTerm.x + editorTerm.width).toBeCloseTo(viewingTerm.x + viewingTerm.width, 0);
  expect(editorTerm.height).toBe(viewingTerm.height);
  expect(editorYear).toMatchObject({ width: viewingYear.width, height: viewingYear.height, y: viewingYear.y });
  expect(editorSemester).toMatchObject({ width: viewingSemester.width, height: viewingSemester.height, y: viewingSemester.y });
  await expect(term.getByRole("button", { name: "Finalize", exact: true })).toBeVisible();
  await semester.selectOption("2");
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).press("Enter");
  const dialog = page.getByRole("dialog", { name: "Room schedule editor" });
  await expect(dialog.getByText(/Second semester · 2026–2027/)).toBeVisible();
  await expect(dialog.getByText("No sample entries for this room.")).toBeVisible();
  await dialog.getByRole("button", { name: "Close editor" }).click();

  await year.selectOption("2027");
  await expect(semester).toHaveValue("2");
  await editor.click();
  await expect(year).toHaveValue("2026");
  await expect(semester).toHaveValue("1");
  await expect(year.getByRole("option")).toHaveText(["2025–2026", "2026–2027"]);
  expect(await termLayout()).toEqual(viewingTermLayout);
  await expect(week.getByRole("button", { name: /Introduction to Computing, Monday/ })).toBeVisible();
  expect(await map.boundingBox()).toEqual(layout);
  await expect(map).toHaveAttribute("viewBox", view!);
});

test("weekly schedule and details float over the map in viewing mode", async ({ page, isMobile }, testInfo) => {
  await page.goto("/explore");
  const map = page.locator(".floor-canvas");
  await map.dispatchEvent("wheel", { deltaY: -100 });
  const layout = await map.boundingBox();
  const view = await map.getAttribute("viewBox");
  const weekToggle = page.getByRole("button", { name: "Weekly schedule" });
  const week = page.getByRole("complementary", { name: "Weekly schedule" });
  const venue = week.getByRole("combobox", { name: "Find a venue" });
  const details = page.getByRole("complementary", { name: "Schedule details" });

  await expect(weekToggle).toHaveAttribute("aria-expanded", "false", { timeout: 2000 });
  await weekToggle.click();
  await venue.selectOption({ label: "CISC Room 3" });
  const weekBounds = (await week.boundingBox())!;
  const footerBounds = (await page.locator(".canvas-footer").boundingBox())!;
  const gap = footerBounds.y - (weekBounds.y + weekBounds.height);
  expect(gap).toBeGreaterThanOrEqual(0);
  expect(gap).toBeLessThanOrEqual(28);
  await expect(week.getByRole("heading", { name: "CISC Room 3", exact: true })).toBeVisible();
  await expect(week.getByText("Sunday", { exact: true })).toBeAttached();
  const entry = week.getByRole("button", { name: /Introduction to Computing, Monday/ });
  await expect(week.getByText("7:00 AM", { exact: true })).toBeVisible();
  await expect(week.getByText("7:00 PM", { exact: true })).toBeVisible();
  await entry.press("Enter");
  await expect(details.getByRole("heading", { name: "Introduction to Computing" })).toBeFocused();
  await expect(details.getByText("Alex Reyes")).toBeVisible();
  await expect(details.getByText("BSIT 1A · 28 students")).toBeVisible();
  await expect(details.getByText("CISC Room 3")).toBeVisible();
  await expect(details.getByText("Monday", { exact: true })).toBeVisible();
  await expect(details.getByText("9:00 AM–11:00 AM")).toBeVisible();
  await expect(week).toBeVisible();
  await expect(entry).toHaveAttribute("aria-pressed", "true");
  const block = (await entry.boundingBox())!;
  const popup = (await details.boundingBox())!;
  if (!isMobile) {
    expect(popup.x - (block.x + block.width)).toBeGreaterThanOrEqual(0);
    expect(popup.x - (block.x + block.width)).toBeLessThanOrEqual(16);
    expect(popup.y).toBeCloseTo(block.y, 0);
  }
  expect(popup.x).toBeGreaterThanOrEqual(0);
  expect(popup.x + popup.width).toBeLessThanOrEqual(page.viewportSize()!.width);
  expect(popup.y + popup.height).toBeLessThanOrEqual(page.viewportSize()!.height);
  await expect(details.getByRole("button", { name: "Close schedule details" })).toHaveCount(0);
  await page.screenshot({ path: testInfo.outputPath("schedule-overlays.png") });
  await details.getByText("Alex Reyes", { exact: true }).click();
  await expect(details).toBeVisible();
  await week.getByRole("heading", { name: "CISC Room 3", exact: true }).click();
  await expect(details).toBeHidden();
  await expect(entry).toHaveAttribute("aria-pressed", "false");

  await entry.press("Enter");
  await details.getByRole("heading", { name: "Introduction to Computing" }).press("Escape");
  await expect(details).toBeHidden();
  await expect(entry).toHaveAttribute("aria-pressed", "false");
  await expect(entry).toBeFocused();
  await weekToggle.click();
  await expect(week).toBeHidden();
  await expect(map).toHaveAttribute("viewBox", view!);
  expect(await map.boundingBox()).toEqual(layout);

  await page.getByRole("button", { name: "Reserved Schedule" }).click();
  await weekToggle.click();
  await venue.selectOption({ label: "CISC Laboratory 11" });
  const assessment = week.getByRole("button", { name: /Introduction to Computing, Lab practical/ });
  await assessment.click();
  const assessmentHeading = details.getByRole("heading", { name: "Introduction to Computing, Lab practical" });
  await expect(assessmentHeading).toBeVisible();
  await expect(details.getByRole("button", { name: "Close schedule details" })).toHaveCount(0);
  await assessmentHeading.press("Escape");
  await expect(details).toBeHidden();
  await expect(assessment).toHaveAttribute("aria-pressed", "false");

  if (!isMobile) {
    const editor = page.getByRole("switch", { name: "Editor mode" });
    const viewport = page.viewportSize()!;
    for (const width of [1440, 1200, 900]) {
      await page.setViewportSize({ ...viewport, width });
      const viewingBounds = await week.boundingBox();
      await editor.click();
      await expect(editor).toBeChecked();
      await expect(weekToggle).toHaveAttribute("aria-expanded", "true");
      await expect(assessment).toBeVisible();
      await expect(details).toBeHidden();
      expect(await week.boundingBox(), `Weekly schedule bounds at ${width}px`).toEqual(viewingBounds);
      await editor.click();
      await expect(editor).not.toBeChecked();
    }
    await page.setViewportSize(viewport);
  }
  await expect(map).toHaveAttribute("viewBox", view!);
  expect(await map.boundingBox()).toEqual(layout);
});

test("classes repeat by weekday and reservations keep calendar navigation", async ({ page, isMobile }) => {
  await page.clock.setFixedTime(new Date("2026-12-12T12:00:00+08:00"));
  await page.goto("/explore");
  const weekToggle = page.getByRole("button", { name: "Weekly schedule" });
  await weekToggle.click();
  const week = page.getByRole("complementary", { name: "Weekly schedule" });
  const date = week.getByLabel("Choose a date");
  const weekRange = week.getByRole("status");
  const navigation = week.getByRole("group", { name: "Week navigation" });
  const scope = week.getByRole("group", { name: "Timetable view" });
  const venue = week.getByRole("combobox", { name: "Find a venue" });
  const section = week.getByRole("combobox", { name: "Find a section" });
  async function expectInlinePicker(picker: typeof venue) {
    const filter = (await picker.boundingBox())!;
    const toggles = (await scope.boundingBox())!;
    expect(filter.x).toBeGreaterThan(toggles.x + toggles.width);
    expect(filter.y + filter.height / 2).toBeCloseTo(toggles.y + toggles.height / 2, 0);
    expect(filter.width).toBeLessThanOrEqual(176);
  }
  const calendar = week.getByRole("region", { name: "Monday to Sunday timetable" });
  const sampleClass = week.getByRole("button", { name: /Introduction to Computing, Monday/ });
  await expect(venue.getByRole("option", { name: /all rooms/i })).toHaveCount(0);
  await expect(venue.getByRole("option", { name: "Choose a room", exact: true })).toBeDisabled();
  await expect(venue).toHaveValue("");
  await expect(calendar).toHaveCount(0);
  await venue.selectOption({ label: "CISC Room 3" });
  await expect(sampleClass).toBeVisible();
  await expect(calendar.getByRole("button")).toHaveCount(2);
  await expect(date).toHaveCount(0);
  await expect(navigation).toHaveCount(0);
  await expect(weekRange).toHaveCount(0);
  await expect(week.getByText("Sample week", { exact: true })).toHaveCount(0);
  await expect(week.getByRole("heading", { name: "CISC Room 3", exact: true })).toBeVisible();
  await expect(calendar.locator(".week-day span[aria-hidden]")).toHaveText(["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"]);
  await expect(calendar.locator("time")).toHaveCount(0);
  if (!isMobile) await expectInlinePicker(venue);

  await page.getByRole("combobox", { name: "Building floor" }).selectOption({ label: "Second floor" });
  await expect(venue).toHaveValue("");
  await expect(calendar).toHaveCount(0);
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  const sampleBooking = week.getByRole("button", { name: /Lab Practical, Monday/ });
  await expect(calendar).toHaveCount(0);
  await venue.selectOption({ label: "CISC Laboratory 11" });
  await expect(date).toHaveValue("2026-11-23", { timeout: 2000 });
  await expect(weekRange).toHaveText(/November 23\s*–\s*29, 2026/);
  await expect(week.getByRole("heading", { name: "CISC Laboratory 11", exact: true })).toBeVisible();
  await expect(week.getByText("Sample week", { exact: true })).toHaveCount(0);
  const venueView = week.getByRole("button", { name: "Room / Venue", exact: true });
  const sectionView = week.getByRole("button", { name: "Section", exact: true });
  await expect(venueView).toHaveAttribute("aria-pressed", "true");
  await expect(sampleBooking).toBeVisible();
  if (!isMobile) {
    await expectInlinePicker(venue);
    const next = (await navigation.getByRole("button", { name: "Next week" }).boundingBox())!;
    const range = (await weekRange.boundingBox())!;
    expect(range.x).toBeGreaterThan(next.x + next.width);
    expect(range.y + range.height / 2).toBeCloseTo(next.y + next.height / 2, 0);
  }

  await date.fill("2026-11-29");
  await expect(calendar.locator("time")).toHaveText(["23", "24", "25", "26", "27", "28", "29"]);
  await expect(sampleBooking).toBeVisible();

  await week.getByRole("button", { name: "Next week" }).click();
  await expect(weekRange).toHaveText(/November 30\s*–\s*December 6, 2026/);
  await expect(week.getByRole("heading", { name: "CISC Laboratory 11", exact: true })).toBeVisible();
  await expect(calendar.locator("time")).toHaveText(["30", "1", "2", "3", "4", "5", "6"]);
  await expect(sampleBooking).toHaveCount(0);
  await expect(week.getByText("No sample schedules for this week.")).toBeVisible();
  await week.getByRole("button", { name: "Previous week" }).click();
  await expect(sampleBooking).toBeVisible();

  await date.fill("2027-01-01");
  await expect(weekRange).toHaveText(/December 28, 2026\s*–\s*January 3, 2027/);
  await expect(calendar.locator("time")).toHaveText(["28", "29", "30", "31", "1", "2", "3"]);
  await weekToggle.click();
  await weekToggle.click();
  await expect(date).toHaveValue("2026-11-23");
  await expect(sampleBooking).toBeVisible();

  await sectionView.press("Enter");
  await section.selectOption("BSIT 2B");
  if (!isMobile) await expectInlinePicker(section);
  await expect(week.getByRole("heading", { name: "BSIT 2B", exact: true })).toBeVisible();
  const database = week.getByRole("button", { name: /Database Practical, Tuesday.*CISC Laboratory 26/ });
  const math = week.getByRole("button", { name: /Applied Mathematics Exam, Wednesday.*Science Building/ });
  await expect(database).toBeVisible();
  await expect(math).toBeVisible();
  await expect(sampleBooking).toHaveCount(0);

  await venueView.click();
  await venue.selectOption({ label: "Science Building · Room 204" });
  await expect(math).toHaveCount(1);
  await venue.selectOption({ label: "CISC Laboratory 26" });
  await expect(page.getByRole("combobox", { name: "Building floor" })).toHaveValue("1");
  await expect(database).toBeVisible();
  await expect(math).toHaveCount(0);

  await venue.selectOption({ label: "CISC Laboratory 11" });
  await expect(week.getByRole("heading", { name: "CISC Laboratory 11", exact: true })).toBeVisible();
  await expect(sampleBooking).toBeVisible();
  await expect(week.getByRole("button", { name: /Project Review/ })).toHaveCount(0);
  await page.getByRole("button", { name: "CISC Room 3", exact: true }).press("Enter");
  await expect(week.getByRole("heading", { name: "CISC Room 3", exact: true })).toBeVisible();
  await expect(date).toHaveValue("2026-11-23");
  await expect(sampleBooking).toHaveCount(0);
  await page.getByRole("button", { name: "Class Schedule", exact: true }).click();
  await expect(sampleClass).toBeVisible();
  await expect(date).toHaveCount(0);
});

test("editor map panels fit above the bottom controls and the card library stays in the room popup", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.goto("/explore");
  const editorMode = page.getByRole("switch", { name: "Editor mode" });
  const leftToggle = page.getByRole("button", { name: "Faculty Loading Cards", exact: true });
  const rightToggle = page.getByRole("button", { name: "Loaded Faculty Cards", exact: true });
  const map = page.locator(".floor-canvas");
  const layout = await map.boundingBox();
  const view = await map.getAttribute("viewBox");
  await expect(leftToggle).toBeHidden();
  await expect(rightToggle).toBeHidden();
  await editorMode.click();
  await expect(page.getByRole("button", { name: "Premade cards", exact: true })).toHaveCount(0);
  await expect(leftToggle).toHaveAttribute("aria-expanded", "false", { timeout: 2000 });
  await expect(rightToggle).toHaveAttribute("aria-expanded", "false");
  const leftPanel = page.getByRole("region", { name: "Faculty Loading Cards", exact: true });
  const rightPanel = page.getByRole("region", { name: "Loaded Faculty Cards", exact: true });
  await leftToggle.click();
  const left = (await leftPanel.boundingBox())!;
  await rightToggle.click();
  await expect(leftPanel).toBeVisible();
  const right = (await rightPanel.boundingBox())!;
  const header = (await page.locator(".canvas-heading").boundingBox())!;
  const footer = (await page.locator(".canvas-footer").boundingBox())!;
  const terms = (await page.getByRole("group", { name: "Schedule term" }).boundingBox())!;
  expect(left.x + left.width).toBeLessThan(right.x);
  expect(left.width).toBeCloseTo(right.width, 0);
  expect(right.x + right.width).toBeCloseTo(terms.x + terms.width, 0);
  for (const panel of [left, right]) {
    const topGap = panel.y - (header.y + header.height);
    const bottomGap = footer.y - (panel.y + panel.height);
    expect(topGap).toBeGreaterThan(0);
    expect(bottomGap).toBeCloseTo(topGap, 0);
  }
  expect(await map.boundingBox()).toEqual(layout);
  await expect(map).toHaveAttribute("viewBox", view!);

  await leftToggle.press("Escape");
  await expect(leftPanel).toBeHidden();
  await expect(rightPanel).toBeVisible();
  await rightToggle.click();
  await expect(rightPanel).toBeHidden();

  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click();
  const dialog = page.getByRole("dialog", { name: "Room schedule editor" });
  const library = dialog.getByRole("region", { name: "Premade cards" });
  await expect(library).toBeVisible({ timeout: 2000 });
  await expect(library.getByRole("button", { name: /Data Structures, Part 2 of 3/ })).toBeVisible();
  const cards = (await library.boundingBox())!;
  const timetable = (await dialog.getByRole("region", { name: "Monday to Sunday timetable" }).boundingBox())!;
  expect(cards.x + cards.width).toBeLessThan(timetable.x);
});

test("faculty requirements show the current class load and update as cards change", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.goto("/explore");
  const editor = page.getByRole("switch", { name: "Editor mode" });
  const builderToggle = page.getByRole("button", { name: "Faculty Loading Cards", exact: true });
  const builtToggle = page.getByRole("button", { name: "Loaded Faculty Cards", exact: true });
  const requirementsToggle = page.getByRole("button", { name: "Faculty requirements", exact: true });
  await expect(requirementsToggle).toBeHidden();
  await editor.click();
  await expect(requirementsToggle).toHaveAttribute("aria-expanded", "false", { timeout: 2000 });
  await builderToggle.click();
  await builtToggle.click();
  await requirementsToggle.click();

  const left = page.getByRole("region", { name: "Faculty Loading Cards", exact: true });
  const center = page.getByRole("region", { name: "Faculty requirements", exact: true });
  const right = page.getByRole("region", { name: "Loaded Faculty Cards", exact: true });
  const middle = (await center.boundingBox())!;
  const footer = (await page.locator(".canvas-footer").boundingBox())!;
  expect(middle.y + middle.height).toBeLessThan(footer.y);
  const [a, c] = await Promise.all([left.boundingBox(), right.boundingBox()]);
  expect(a!.x + a!.width).toBeLessThan(middle.x);
  expect(middle.x + middle.width).toBeLessThan(c!.x);
  expect(a!.width).toBeCloseTo(middle.width, 0);
  expect(middle.width).toBeCloseTo(c!.width, 0);
  expect(middle.y).toBeCloseTo(a!.y, 0);
  expect(middle.height).toBeCloseTo(a!.height, 0);

  const faculty = center.getByRole("article", { name: "Morgan Cruz" });
  await center.getByRole("searchbox", { name: "Search faculty" }).fill("Morgan");
  await expect(center.getByRole("article")).toHaveCount(1);
  await expect(faculty.getByText("Satisfied", { exact: true })).toBeVisible();

  async function build(subject: string, section: string) {
    await left.getByRole("button", { name: "Faculty", exact: true }).click();
    await left.getByRole("button", { name: "Morgan Cruz", exact: true }).dblclick();
    await left.getByRole("button", { name: "Subject", exact: true }).click();
    await left.getByRole("button", { name: `${subject}`, exact: true }).dblclick();
    await left.getByRole("button", { name: "Section", exact: true }).click();
    await left.getByRole("button", { name: `${section}`, exact: true }).dblclick();
    await left.getByRole("button", { name: "Build", exact: true }).click();
  }

  await build("Research Methods for IT", "BSIT 3C");
  await expect(faculty.getByText("Exceeding", { exact: true })).toBeVisible();
  await expect(faculty.getByText("3 units over")).toBeVisible();

  const search = right.getByRole("searchbox", { name: "Search loaded cards" });
  await search.fill("IS 221");
  await expect(right.getByRole("button", { name: /Information Systems.*Morgan Cruz/ })).toBeVisible();
  await expect(right.getByRole("button", { name: /Research Methods for IT.*Morgan Cruz/ })).toHaveCount(0);
  await search.clear();
  await right.getByRole("button", { name: /Research Methods for IT.*Morgan Cruz/ }).click();
  await right.getByRole("button", { name: "Remove", exact: true }).click();
  await expect(faculty.getByText("Satisfied", { exact: true })).toBeVisible();
  await center.getByRole("combobox", { name: "Filter by status" }).selectOption("exceeding");
  await expect(center.getByText("No faculty match your filters.")).toBeVisible();
  await page.getByRole("combobox", { name: "Semester", exact: true }).selectOption("2");
  await expect(center.getByText("No faculty requirements for this term.")).toBeVisible();
});

test("build, inspect, edit, and remove cards from the map editor panels", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const toggle = page.getByRole("button", { name: "Faculty Loading Cards", exact: true });
  await toggle.click({ timeout: 2000 });
  const builder = page.getByRole("region", { name: "Faculty Loading Cards", exact: true });
  const catalog = builder.getByRole("region", { name: "Component catalog" });
  const draft = builder.getByRole("region", { name: "Draft card" });
  const build = draft.getByRole("button", { name: "Build", exact: true });
  await expect(build).toBeDisabled();

  await builder.getByRole("searchbox", { name: "Search catalog" }).fill("Alex");
  const alex = catalog.getByRole("button", { name: "Alex Reyes", exact: true });
  await page.keyboard.press("Tab");
  await alex.focus();
  const details = page.getByRole("tooltip");
  await expect(details.getByText("Teaching focus")).toBeVisible();
  await alex.press("Escape");
  await expect(details).toBeHidden();

  await catalog.getByRole("article", { name: "Alex Reyes" }).dragTo(draft.getByRole("group", { name: "Faculty", exact: true }));
  await expect(draft.getByText("Alex Reyes", { exact: true })).toBeVisible();
  await draft.locator('[draggable="true"]').filter({ hasText: "Alex Reyes" }).dragTo(catalog);
  await expect(draft.getByText("Alex Reyes", { exact: true })).toHaveCount(0);
  const subjectInput = draft.getByRole("textbox", { name: "Subject", exact: true });
  await expect(subjectInput).toBeEnabled();
  await catalog.getByRole("button", { name: "Alex Reyes", exact: true }).dblclick();
  await expect(subjectInput).toBeDisabled();
  await expect(subjectInput).toHaveAttribute("placeholder", "Needs a CISC-related subject");

  await builder.getByRole("button", { name: "Subject", exact: true }).click();
  await catalog.getByRole("button", { name: "Research Methods for IT", exact: true }).dblclick();
  await builder.getByRole("button", { name: "Section", exact: true }).click();
  await catalog.getByRole("button", { name: "BSIT 3C", exact: true }).dblclick();
  await expect(build).toBeEnabled();
  await build.click();

  const built = page.getByRole("region", { name: "Loaded Faculty Cards", exact: true });
  const card = built.getByRole("button", { name: /Research Methods for IT Alex Reyes.* Unplaced$/ });
  await expect(card).toBeVisible();
  const search = built.getByRole("searchbox", { name: "Search loaded cards" });
  await search.fill("missing");
  await expect(card).toBeHidden();
  await search.clear();
  await card.click();
  await built.getByRole("button", { name: "Edit", exact: true }).click();
  await expect(draft.getByRole("button", { name: "Cancel", exact: true })).toBeVisible();
  await expect(draft.getByRole("button", { name: "Edit", exact: true })).toBeEnabled();
  await draft.getByRole("button", { name: "Remove BSIT 3C" }).click();
  await catalog.getByRole("button", { name: "BSIT 3B", exact: true }).dblclick();
  await draft.getByRole("button", { name: "Edit", exact: true }).click();
  await expect(built.getByRole("button", { name: /Research Methods for IT.*BSIT 3B/ })).toBeVisible();

  await built.getByRole("button", { name: "Edit", exact: true }).click();
  await draft.getByRole("button", { name: "Remove BSIT 3B" }).click();
  await draft.getByRole("button", { name: "Cancel", exact: true }).click();
  await expect(built.getByRole("button", { name: /Research Methods for IT.*BSIT 3B/ })).toBeVisible();
  await built.getByRole("button", { name: "Remove", exact: true }).click();
  await expect(built.getByRole("button", { name: /Research Methods for IT.*BSIT 3B/ })).toHaveCount(0);
  await expect(built.getByRole("button", { name: /Introduction to Computing.*BSIT 1A.*Placed/ })).toBeVisible();
});

test("room editor previews scheduled cards and finds cards built from the map", async ({ page, isMobile }, testInfo) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.goto("/explore");
  const map = page.locator(".floor-canvas");
  const view = await map.getAttribute("viewBox");
  const layout = await map.boundingBox();
  const launcher = page.getByRole("button", { name: "Schedule Builder", exact: true });
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await launcher.press("Enter");
  const editor = page.getByRole("dialog", { name: "Room schedule editor" });
  await expect(editor).toBeVisible({ timeout: 2000 });
  await expect(editor.getByRole("button", { name: "Add card", exact: true })).toHaveCount(0);
  await expect(editor.getByRole("heading", { name: "Room schedule editor" })).toHaveCount(0);
  await expect(editor.getByText("November 23–29, 2026")).toHaveCount(0);
  const timetable = editor.getByRole("region", { name: "Monday to Sunday timetable" });
  await expect(timetable.getByText("23", { exact: true })).toHaveCount(0);
  await expect(timetable.getByText("Sunday", { exact: true })).toBeAttached();
  await expect(editor.getByRole("heading", { name: "CISC Room 3" })).toBeVisible();
  await timetable.getByRole("button", { name: /IT 111, Introduction to Computing/ }).click();
  const details = editor.getByRole("region", { name: "Card details" });
  await expect(details.getByText("Alex Reyes")).toBeVisible();
  await expect(details.getByText("CISC Laboratory 11")).toBeVisible();
  await page.screenshot({ path: testInfo.outputPath("room-editor.png") });

  const search = editor.getByRole("searchbox", { name: "Search rooms" });
  const location = editor.getByRole("combobox", { name: "Filter rooms by location" });
  await expect(location).toBeVisible({ timeout: 3000 });
  await expect(location.getByRole("option")).toHaveText(["All locations", "Ground floor", "Second floor"]);
  await expect(editor.getByRole("heading", { name: "Other buildings", exact: true })).toHaveCount(0);
  await expect(editor.getByRole("button", { name: "Science Building · Room 204", exact: true })).toHaveCount(0);
  const searchBounds = (await search.boundingBox())!;
  const locationBounds = (await location.boundingBox())!;
  expect(searchBounds.x + searchBounds.width).toBeLessThanOrEqual(locationBounds.x);
  expect(searchBounds.y).toBeCloseTo(locationBounds.y, 0);
  await location.selectOption({ label: "Ground floor" });
  await search.fill("laboratory 26");
  await expect(editor.getByText("No rooms match your search.")).toBeVisible();
  await location.selectOption({ label: "Second floor" });
  await expect(editor.getByRole("button", { name: "CISC Laboratory 26", exact: true })).toBeVisible();
  await expect(editor.getByRole("button", { name: "CISC Room 3", exact: true })).toHaveCount(0);
  await search.fill("missing room");
  await expect(editor.getByText("No rooms match your search.")).toBeVisible();
  await search.fill("laboratory 26");
  await editor.getByRole("button", { name: "CISC Laboratory 26", exact: true }).click();
  const labTitle = editor.getByRole("heading", { name: "CISC Laboratory 26" });
  await expect(labTitle).toBeVisible();
  await expect(timetable.getByRole("button", { name: /IT 223, Database Management/ })).toBeVisible();
  const viewport = page.viewportSize()!;
  await page.setViewportSize({ width: 940, height: 768 });
  await expect(labTitle).toBeVisible();
  await expect(editor.getByRole("combobox", { name: "Filter by professor" })).toHaveCount(0);
  await page.setViewportSize(viewport);

  await editor.getByRole("button", { name: "Close editor" }).click();
  await expect(editor).toBeHidden();
  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  const builder = page.getByRole("region", { name: "Faculty Loading Cards" });
  await builder.getByRole("textbox", { name: "Subject", exact: true }).fill("Applied Computing");
  await builder.getByRole("textbox", { name: "Faculty", exact: true }).fill("Taylor Reyes");
  await builder.getByRole("textbox", { name: "Section", exact: true }).fill("BSBA 2C");
  await builder.getByRole("combobox", { name: "CISC room", exact: true }).selectOption({ label: "CISC Room 3" });
  await builder.getByRole("button", { name: "Build", exact: true }).click();
  const loaded = page.getByRole("region", { name: "Loaded Faculty Cards" });
  await expect(loaded.getByRole("button", { name: /Applied Computing/ })).toContainText("Taylor Reyes");
  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  await page.getByRole("button", { name: "Loaded Faculty Cards", exact: true }).click();
  await expect(map).toHaveAttribute("viewBox", view!);
  expect(await map.boundingBox()).toEqual(layout);

  await launcher.press("Space");
  const library = editor.getByRole("region", { name: "Premade cards" });
  await library.getByRole("button", { name: /Applied Computing/ }).click();
  await expect(details.getByText("Applied Computing")).toBeVisible();
  await editor.getByRole("button", { name: "Close editor" }).click();
  await expect(editor).toBeHidden();
});

test("room editor shows the full room schedule and places split cards on the weekly grid", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const launcher = page.getByRole("button", { name: "Schedule Builder", exact: true });
  await launcher.press("Enter");
  const editor = page.getByRole("dialog", { name: "Room schedule editor" });
  const grid = editor.getByRole("region", { name: "Monday to Sunday timetable" });
  const library = editor.getByRole("region", { name: "Premade cards" });
  const details = editor.getByRole("region", { name: "Card details" });
  const status = library.getByRole("combobox", { name: "Filter cards" });
  const search = library.getByRole("searchbox", { name: "Search cards" });
  const searchBounds = (await search.boundingBox())!;
  const statusBounds = (await status.boundingBox())!;
  expect(searchBounds.x + searchBounds.width).toBeLessThanOrEqual(statusBounds.x);
  expect(searchBounds.y).toBeCloseTo(statusBounds.y, 0);
  await expect(editor.getByRole("combobox", { name: "Filter by professor" })).toHaveCount(0);
  await expect(editor.getByRole("combobox", { name: "Filter by section" })).toHaveCount(0);
  await expect(grid.getByText("7:00 AM", { exact: true })).toBeVisible();
  const endLabel = grid.getByText("7:00 PM", { exact: true });
  await expect(endLabel).toBeVisible();
  const dayColumn = (await grid.locator(".week-column").first().boundingBox())!;
  expect(dayColumn.height).toBe(24 * 22);
  expect((await endLabel.boundingBox())!.y).toBeCloseTo(dayColumn.y + dayColumn.height);
  const intro = grid.getByRole("button", { name: /Introduction to Computing, Monday/ });
  await expect(intro).toBeVisible();
  const part = library.getByRole("button", { name: /Data Structures, Part 2 of 3/ });
  await expect(part).toBeVisible();
  await status.selectOption("unplaced");
  await expect(part).toBeVisible();
  await expect(library.getByRole("button", { name: /Computer Networks/ })).toHaveCount(0);
  await expect(library.getByRole("button", { name: /Introduction to Computing/ })).toHaveCount(0);

  const monday = grid.locator(".week-column").first();
  await part.dragTo(monday, { targetPosition: { x: 20, y: 89 } });
  await expect(editor.getByRole("status")).toContainText(/Venue CISC Room 3.*BSIT 1A.*Introduction to Computing.*Monday 9:00 AM–10:30 AM/i);
  await expect(editor.getByRole("status")).toContainText(/Instructor Jamie Lim.*Database Management.*CISC Laboratory 26.*Monday 8:00 AM–10:00 AM/i);
  await expect(intro).toBeVisible();
  await expect(grid.getByRole("button", { name: /Data Structures, Monday/ })).toHaveCount(0);
  await part.dragTo(monday, { targetPosition: { x: 20, y: 155 } });
  const placed = grid.getByRole("button", { name: /Data Structures, Monday 10:30 AM–11:30 AM/ });
  await expect(placed).toBeVisible();
  await expect(part).toHaveCount(0);
  await status.selectOption("partial");
  await expect(part).toBeVisible();
  await search.fill("missing");
  await expect(part).toHaveCount(0);
  await search.clear();
  await status.selectOption("placed");
  await expect(part).toHaveCount(0);
  await expect(library.getByRole("button", { name: /Computer Networks/ })).toBeVisible();
  await status.selectOption("all");
  await placed.click();
  await expect(details.getByText("Part 2 of 3 · 1h")).toBeVisible();
  await expect(details.getByText("Monday · 10:30 AM–11:30 AM")).toBeVisible();
  await expect(part).toHaveAttribute("draggable", "false");

  await editor.getByRole("button", { name: "Close editor" }).click();
  await launcher.press("Enter");
  await expect(placed).toBeVisible();
  await placed.click();
  await details.getByRole("button", { name: /Locate placement/ }).click();
  await expect(placed).toBeFocused();
  await placed.dragTo(library.getByRole("heading", { name: "Premade cards" }));
  await expect(placed).toHaveCount(0);
  await expect(part).toHaveAttribute("draggable", "true");

  await part.press("Enter");
  await expect(grid).toBeFocused();
  await expect(details.getByLabel("Placement day")).toHaveCount(0);
  await expect(details.getByLabel("Placement start time")).toHaveCount(0);
  await expect(details.getByRole("button", { name: "Place card", exact: true })).toHaveCount(0);
  const wednesday = grid.locator(".week-drop-column").nth(2);
  await wednesday.click({ position: { x: 20, y: 177 } });
  await expect(editor.getByRole("status")).toContainText(/Instructor Jamie Lim.*BSIT 2A.*Computer Networks.*CISC Room 2.*Wednesday 10:30 AM–12:30 PM/i);
  await wednesday.click({ position: { x: 20, y: 507 } });
  await expect(editor.getByRole("status")).toContainText(/run past 7:00 PM/);
  await wednesday.click({ position: { x: 20, y: 485 } });
  await expect(grid.getByRole("button", { name: /Data Structures, Wednesday 6:00 PM–7:00 PM/ })).toBeVisible();

  await library.getByRole("button", { name: /Data Structures, Part 1 of 3/ }).press("Enter");
  await expect(grid).toBeFocused();
  await grid.press("ArrowDown");
  await grid.press("Enter");
  await expect(editor.getByRole("status")).toContainText(/Instructor Jamie Lim.*BSIT 2B.*Database Management.*CISC Laboratory 26.*Monday 8:00 AM–10:00 AM/i);
  await grid.press("ArrowRight");
  await grid.press("Enter");
  await expect(editor.getByRole("status")).toContainText(/Database Practical/i);
  await grid.press("ArrowRight");
  await grid.press("ArrowUp");
  await grid.press("Enter");
  await grid.getByRole("button", { name: /Data Structures, Wednesday 7:00 AM–8:00 AM/ }).click();
  const dataStructures = library.getByRole("group", { name: "Data Structures parts" });
  await expect(dataStructures.getByRole("button")).toHaveCount(3);
  await expect(dataStructures.getByText("2 of 3 placed", { exact: true })).toBeVisible();

  await editor.getByRole("button", { name: "Close editor" }).click();
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Weekly schedule", exact: true }).click();
  await expect(page.getByRole("complementary", { name: "Weekly schedule" }).getByRole("button", { name: /Data Structures/ })).toHaveCount(2);
});

test("an off-site class blocks a placement and the three views share the saved meeting", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).press("Enter");
  const editor = page.getByRole("dialog", { name: "Room schedule editor" });
  const grid = editor.getByRole("region", { name: "Monday to Sunday timetable" });
  const details = editor.getByRole("region", { name: "Card details" });
  await expect(editor.getByRole("group", { name: "Timetable view" })).toHaveCount(0);
  const sample = editor.getByRole("button", { name: /Data Structures, Part 1 of 3/ });
  const tuesday = grid.locator(".week-column").nth(1);
  await sample.dragTo(tuesday, { targetPosition: { x: 20, y: 133 } });
  await expect(editor.getByRole("status").filter({ hasText: /BSIT 2A.*Applied Mathematics.*Science Building.*10:00 AM–11:00 AM/ })).toBeVisible();
  await expect(grid.getByRole("button", { name: /Data Structures/ })).toHaveCount(0);

  await editor.getByRole("button", { name: "View section schedule", exact: true }).click();
  await expect(editor.getByRole("region", { name: "Sections" }).getByRole("button", { name: "BSIT 2A", exact: true })).toHaveAttribute("aria-pressed", "true");
  const offSite = grid.getByRole("button", { name: /Applied Mathematics.*Science Building/ });
  await expect(offSite).toBeVisible();
  await offSite.click();
  await expect(details.getByText("Science Building · Room 204", { exact: true })).toBeVisible();
  await expect(details.getByRole("button", { name: /Remove placement/ })).toHaveCount(0);

  await editor.getByRole("group", { name: "Schedule scope" }).getByRole("button", { name: "Internal", exact: true }).click();
  await tuesday.scrollIntoViewIfNeeded();
  await sample.dragTo(tuesday, { targetPosition: { x: 20, y: 177 } });
  const placed = grid.getByRole("button", { name: /Data Structures, Tuesday 11:00 AM–12:00 PM, CISC Room 3/ });
  await expect(placed).toBeVisible();
  await placed.click();
  await details.getByRole("button", { name: "View faculty schedule for Jamie Lim" }).click();
  await expect(editor.getByRole("region", { name: "Faculty" }).getByRole("button", { name: "Jamie Lim", exact: true })).toHaveAttribute("aria-pressed", "true");
  await expect(placed).toBeVisible();
  await details.getByRole("button", { name: "View section schedule for BSIT 2A" }).click();
  await expect(placed).toBeVisible();
  await expect(offSite).toBeVisible();
});

test("an external exam blocks the section in an otherwise empty room", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.goto("/explore");
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Assessment Card Builder", exact: true }).click();
  await buildExamCard(page.getByRole("region", { name: "Assessment Card Builder" }), { subject: "IT 223", section: "BSIT 2B" });
  await page.getByRole("button", { name: "Assessment Card Builder", exact: true }).click();
  await page.getByRole("button", { name: "Built Assessment Card", exact: true }).click();
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).press("Enter");
  const editor = page.getByRole("dialog", { name: "Room schedule editor" });
  const grid = editor.getByRole("region", { name: "Monday to Sunday timetable" });
  await expect(grid.getByRole("button")).toHaveCount(0);
  const card = editor.getByRole("button", { name: /Database Management exam.*Jamie Lim/ });
  await card.dragTo(grid.locator(".week-column").nth(1), { targetPosition: { x: 20, y: 45 } });
  await expect(editor.getByRole("status")).toContainText(/Instructor Jamie Lim.*section BSIT 2B.*Database Practical.*CISC Laboratory 26.*November 24, 2026.*8:00 AM–10:30 AM/i);
  const wednesday = grid.locator(".week-column").nth(2);
  await card.dragTo(wednesday, { targetPosition: { x: 20, y: 111 } });
  await expect(editor.getByRole("status")).toContainText(/BSIT 2B.*Applied Mathematics Exam.*Science Building.*9:00 AM–11:00 AM/);
  await expect(grid.getByRole("button")).toHaveCount(0);

  await editor.getByRole("button", { name: "View section schedule", exact: true }).click();
  const externalExam = grid.getByRole("button", { name: /Applied Mathematics Exam.*Confirmed external/ });
  await expect(externalExam).toHaveAttribute("draggable", "false");
  await externalExam.click();
  await expect(editor.getByText("Manage this booking in External Schedule.")).toHaveCount(0);
  await editor.getByRole("group", { name: "Schedule scope" }).getByRole("button", { name: "Internal", exact: true }).click();
  await card.dragTo(wednesday, { targetPosition: { x: 20, y: 265 } });
  await expect(grid.getByRole("button", { name: /Database Management exam.*Wednesday 1:00 PM.*CISC Room 3/ })).toBeVisible();
});

test("editor card parts stay in a row and can be merged and split", async ({ page, isMobile }, testInfo) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const launcher = page.getByRole("button", { name: "Schedule Builder", exact: true });
  await launcher.press("Enter");
  const editor = page.getByRole("dialog", { name: "Room schedule editor" });

  const threeParts = editor.getByRole("group", { name: "Data Structures parts" });
  const twoParts = editor.getByRole("group", { name: "Introduction to Computing parts" });
  await expect(threeParts.getByRole("button")).toHaveCount(3, { timeout: 2000 });
  await expect(twoParts.getByRole("button", { name: /1h 30m/ })).toHaveCount(2);
  await expect(threeParts.getByText("Data Structures", { exact: true })).toBeVisible();
  const partBounds = await threeParts.getByRole("button").evaluateAll((buttons) =>
    buttons.map((button) => button.getBoundingClientRect().toJSON()),
  );
  expect(new Set(partBounds.map(({ y }) => y)).size).toBe(1);
  expect(new Set(partBounds.map(({ x }) => x)).size).toBe(3);
  const subject = (await threeParts.getByText("Data Structures", { exact: true }).boundingBox())!;
  expect(subject.y).toBeGreaterThanOrEqual(partBounds[0].top);
  expect(subject.y + subject.height).toBeLessThanOrEqual(partBounds[0].bottom);
  const details = editor.getByRole("region", { name: "Card details" });
  await threeParts.getByRole("button", { name: /Part 2 of 3/ }).click();
  await expect(details.getByText("Part 2 of 3 · 1h")).toBeVisible();
  await page.screenshot({ path: testInfo.outputPath("card-parts.png") });
  await editor.getByRole("button", { name: "Merge", exact: true }).click();
  await expect(threeParts).toHaveCount(0);
  await editor.getByRole("button", { name: "Split in 2", exact: true }).click();
  await expect(threeParts.getByRole("button", { name: /1h 30m/ })).toHaveCount(2);
  await editor.getByRole("button", { name: "Merge", exact: true }).click();
  await editor.getByRole("button", { name: "Split in 3", exact: true }).click();
  await expect(threeParts.getByRole("button", { name: /1h,/ })).toHaveCount(3);
  await editor.getByRole("button", { name: "Merge", exact: true }).click();
  await editor.getByRole("button", { name: "Split in 2", exact: true }).click();

  await page.mouse.click(1, 1);
  await expect(editor).toBeHidden();
  await expect(launcher).toBeFocused();
  const launcherButton = (await launcher.elementHandle())!;
  await launcher.press("Enter");
  await expect(threeParts.getByRole("button")).toHaveCount(2);

  await editor.getByRole("button", { name: "Close editor", exact: true }).evaluate(async (button, launcherButton) => {
    (button as HTMLButtonElement).click();
    await Promise.resolve();
    (launcherButton as HTMLButtonElement).click();
  }, launcherButton);
  await expect(threeParts.getByRole("button")).toHaveCount(2);
});

test("only two-hour and three-hour cards are eligible to split", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const launcher = page.getByRole("button", { name: "Schedule Builder", exact: true });
  await launcher.press("Enter");
  const editor = page.getByRole("dialog", { name: "Room schedule editor" });
  const splitInTwo = editor.getByRole("button", { name: "Split in 2", exact: true });
  const splitInThree = editor.getByRole("button", { name: "Split in 3", exact: true });

  const builder = page.getByRole("region", { name: "Faculty Loading Cards" });
  for (const subject of ["Computer Networks", "Custom topic"]) {
    await editor.getByRole("button", { name: "Close editor" }).click();
    await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
    await builder.getByRole("textbox", { name: "Subject", exact: true }).fill(subject);
    const instructor = subject === "Computer Networks" ? "Jamie Lim" : "Taylor Reyes";
    if (subject === "Computer Networks") {
      await builder.getByRole("button", { name: "Faculty", exact: true }).click();
      await builder.getByRole("button", { name: "Jamie Lim", exact: true }).dblclick();
    } else {
      await builder.getByRole("textbox", { name: "Faculty", exact: true }).fill(instructor);
    }
    const section = subject === "Computer Networks" ? "BSIT 2C" : "BSBA 2C";
    await builder.getByRole("textbox", { name: "Section", exact: true }).fill(section);
    const roomField = builder.getByRole("combobox", { name: "CISC room", exact: true });
    if (subject === "Custom topic") await roomField.selectOption({ label: "CISC Room 3" });
    else await expect(roomField).toHaveCount(0);
    await builder.getByRole("button", { name: "Build", exact: true }).click();
    await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
    await page.getByRole("button", { name: "Loaded Faculty Cards", exact: true }).click();
    await launcher.press("Enter");
    await editor.getByRole("button", { name: new RegExp(`${subject}.*${instructor}.*${section}`) }).click();
    await expect(splitInThree).toBeDisabled({ timeout: 2000 });
    if (subject === "Computer Networks") {
      await expect(splitInTwo).toBeEnabled();
      await splitInTwo.click();
      const parts = editor.getByRole("group", { name: "Computer Networks parts" });
      await expect(parts.getByRole("button", { name: /1h,/ })).toHaveCount(2);
    } else {
      await expect(splitInTwo).toBeDisabled();
    }
  }
});

test("keyboard users can reach, select, and clear a room", async ({ page, isMobile }) => {
  await page.goto("/explore");

  const conference = page.getByRole("button", { name: "Conference Room", exact: true });
  if (isMobile) await page.getByRole("button", { name: "Reserved Schedule", exact: true }).focus();
  else await page.getByRole("switch", { name: "Editor mode" }).focus();
  await page.keyboard.press("Tab");
  await expect(page.getByRole("combobox", { name: "Building floor" })).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(page.getByRole("button", { name: "Fit Center" })).toBeFocused();
  for (let i = 0; i < 5; i++) await page.keyboard.press("Tab");
  await expect(conference).toBeFocused();
  await expect(conference.locator("rect")).toHaveCSS("stroke-dasharray", "9px, 5px");
  await page.keyboard.press("Enter");
  await expect(conference).toHaveAttribute("aria-pressed", "true");
  await page.keyboard.press("Escape");
  await expect(conference).toHaveAttribute("aria-pressed", "false");
  await expect(conference).toBeFocused();
  await page.keyboard.press("Space");
  await expect(conference).toHaveAttribute("aria-pressed", "true");
});

test("gesture zoom, mouse or touch pan, and Fit Center work together", async ({ page, isMobile }) => {
  await page.goto("/explore");
  const map = page.locator(".floor-canvas");
  const fit = (await map.getAttribute("viewBox"))!;
  const fitWidth = Number(fit.split(" ")[2]);
  const bounds = (await map.boundingBox())!;
  const x = bounds.x + 15;
  const y = bounds.y + (isMobile ? bounds.height / 2 : bounds.height - 16);
  const conference = page.getByRole("button", { name: "Conference Room", exact: true });
  if (isMobile) await conference.tap();
  else await conference.click();
  await expect(conference).toHaveAttribute("aria-pressed", "true");

  if (isMobile) {
    await page.getByRole("button", { name: "Weekly schedule" }).tap();
    const client = await page.context().newCDPSession(page);
    const touch = (type: "touchStart" | "touchMove" | "touchEnd", touchPoints: { x: number; y: number }[]) =>
      client.send("Input.dispatchTouchEvent", { type, touchPoints });

    await touch("touchStart", [{ x, y }]);
    await touch("touchMove", [{ x: x + 65, y: y + 10 }]);
    await touch("touchEnd", []);
    await expect(map).not.toHaveAttribute("viewBox", fit);

    const first = (await page.locator('[data-room="g1"]').boundingBox())!;
    const second = (await page.locator('[data-room="g2"]').boundingBox())!;
    const roomY = first.y + first.height / 2;
    const firstX = first.x + first.width / 2;
    const secondX = second.x + second.width / 2;
    await touch("touchStart", [{ x: firstX, y: roomY }, { x: secondX, y: roomY }]);
    await touch("touchMove", [{ x: firstX - 25, y: roomY }, { x: secondX + 25, y: roomY }]);
    await touch("touchEnd", []);
    await expect(page.locator(".map-room[aria-pressed=true]")).toHaveCount(1);
  } else {
    await page.mouse.move(x, y);
    await page.mouse.down();
    await page.mouse.move(x + 65, y + 10, { steps: 4 });
    await page.mouse.up();
    await expect(map).not.toHaveAttribute("viewBox", fit);
    await page.mouse.move(x, 6);
    await page.mouse.wheel(0, -100);
  }

  await expect.poll(async () => Number((await map.getAttribute("viewBox"))?.split(" ")[2])).toBeLessThan(fitWidth);
  const adjustedView = (await map.getAttribute("viewBox"))!;
  const room3 = page.getByRole("button", { name: "CISC Room 3", exact: true });
  await room3.press("Enter");
  await expect(room3).toHaveAttribute("aria-pressed", "true");
  await expect(map).toHaveAttribute("viewBox", adjustedView);

  const week = page.getByRole("complementary", { name: "Weekly schedule" });
  const venue = week.getByRole("combobox", { name: "Find a venue" });
  const floor = page.getByRole("combobox", { name: "Building floor" });
  await venue.selectOption({ label: "CISC Laboratory 26" });
  await expect(floor).toHaveValue("1");
  await expect(week.getByRole("heading", { name: "CISC Laboratory 26", exact: true })).toBeVisible();
  await expect(map).toHaveAttribute("viewBox", adjustedView);
  await floor.selectOption("0");
  await expect(floor).toHaveValue("0");
  await expect(map).toHaveAttribute("viewBox", adjustedView);
  await venue.selectOption({ label: "Conference Room" });
  await expect(map).toHaveAttribute("viewBox", adjustedView);

  await page.getByRole("button", { name: "Fit Center" }).click();
  await expect(map).toHaveAttribute("viewBox", fit);
  await expect(conference).toHaveAttribute("aria-pressed", "true");
});

test("legacy staff link and manifest lead to the public map", async ({ request }) => {
  const staff = await request.get("/staff", { maxRedirects: 0 });
  expect(staff.status()).toBe(302);
  expect(new URL(staff.headers().location, staff.url()).pathname).toBe("/explore");
  expect(new URL(staff.headers().location, staff.url()).search).toBe("");
  const manifest = await request.get("/manifest.webmanifest");
  expect(manifest.ok()).toBe(true);
  expect((await manifest.json()).start_url).toBe("/explore");
});

test("the map opens by default, About opens Welcome, and the map works with the offline retry", async ({ page, context }) => {
  await page.goto("/", { waitUntil: "domcontentloaded" });
  await expect(page.getByRole("main", { name: "CISC building map" })).toBeVisible();
  await page.getByRole("link", { name: "About SchedFlow", exact: true }).click();
  await expect(page).toHaveURL(/\/welcome$/);
  await expect(page.getByRole("heading", { name: "Find your way around CISC." })).toBeVisible();
  await expect(page).toHaveTitle("Welcome to CISC Schedflow · CMU");
  await expect(page.locator(".welcome-page")).toHaveAttribute("data-animation-engine", "gsap");
  await expect(page.locator('a[href*="signin"], a[href="/staff"]')).toHaveCount(0);
  const roomStep = page.getByRole("button", { name: "Select a room", exact: true });
  await roomStep.click();
  await expect(roomStep).toHaveAttribute("aria-current", "step");
  await expect(page.locator("#demo-title")).toHaveText("Select a room");
  await page.getByRole("link", { name: "Explore CISC Schedflow" }).click();
  await expect(page).toHaveURL(/\/explore$/);
  await expect(page).toHaveTitle("Building explorer - CISC SchedFlow");
  await page.evaluate(async () => { await navigator.serviceWorker.ready; });
  await page.reload();
  await expect(page.getByRole("main", { name: "CISC building map" })).toBeVisible();
  await expect.poll(() => page.evaluate(() => Boolean(navigator.serviceWorker.controller))).toBe(true);
  await context.setOffline(true);
  await page.reload();
  await expect(page.getByRole("heading", { name: "You’re offline" })).toBeVisible();
  await expect(page.getByRole("link", { name: "Try again" })).toHaveAttribute("href", "/explore");
  await context.setOffline(false);
  await page.getByRole("link", { name: "Try again" }).click();
  await expect(page.getByRole("main", { name: "CISC building map" })).toBeVisible();
});
