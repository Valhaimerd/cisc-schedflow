import { expect, test } from "./workspace-test";
import { buildLoadingCard, openExternal } from "./external-card-helpers";

test("both builder catalogs preview on hover and add on double-click", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();

  async function previewAndAdd(builderName: string, name: string, fact: string) {
    const builder = page.getByRole("region", { name: builderName, exact: true });
    await expect(builder.getByText("Hover for details. Double-click or press Enter to add.")).toHaveCount(builderName === "Faculty Loading Cards" ? 0 : 1);
    const row = builder.getByRole("article", { name, exact: true });
    const card = row.getByRole("button", { name, exact: true });
    const preview = page.getByRole("tooltip");
    await expect(row.getByRole("button", { name: /More details|^Add/ })).toHaveCount(0);
    const bounds = (await card.boundingBox())!;
    await page.clock.pauseAt(await page.evaluate(() => Date.now() + 100));
    await page.mouse.move(bounds.x + bounds.width / 2, bounds.y + bounds.height / 2);
    await page.clock.runFor(599);
    await expect(preview).toBeHidden();
    await page.clock.runFor(1);
    expect(await preview.isVisible()).toBe(true);
    await page.clock.resume();
    await expect(preview.getByText(fact, { exact: true })).toBeVisible();
    expect((await preview.boundingBox())!.x).toBeGreaterThan((await builder.boundingBox())!.x + (await builder.boundingBox())!.width);
    await preview.hover();
    await expect(preview).toBeVisible();
    await page.keyboard.press("Escape");
    await expect(preview).toBeHidden();
    await expect(builder).toBeVisible();
    await card.click();
    await expect(card).toHaveAttribute("aria-pressed", "false");
    await card.dblclick();
    await expect(card).toHaveAttribute("aria-pressed", "true");
    await expect(card).toHaveCSS("background-color", "rgb(255, 255, 255)");
    await expect(card).toHaveCSS("border-top-style", "dashed");
    await builder.getByRole("button", { name: `Remove ${name}`, exact: true }).click();
    await expect(card).toHaveAttribute("aria-pressed", "false");
  }

  await previewAndAdd("Faculty Loading Cards", "Alex Reyes", "Teaching focus");
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await previewAndAdd("Assessment Card Builder", "BSIT 1A", "Students");
});

test("workspace dropdown menus keep their control styling and keyboard selection", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor filters require a wide viewport.");
  await page.goto("/explore");
  const floor = page.getByRole("combobox", { name: "Building floor", exact: true });
  await expect(floor).toHaveCSS("align-items", "center");
  await floor.focus();
  await floor.press("Space");
  expect(await floor.evaluate((select) => {
    const trigger = getComputedStyle(select);
    const menu = getComputedStyle(select, "::picker(select)");
    return {
      open: select.matches(":open"),
      appearance: menu.appearance,
      matchingRadius: menu.borderRadius === trigger.borderRadius,
      matchingType: menu.fontSize === trigger.fontSize && menu.fontWeight === trigger.fontWeight,
    };
  })).toEqual({ open: true, appearance: "base-select", matchingRadius: true, matchingType: true });
  await page.keyboard.press("ArrowDown");
  await page.keyboard.press("Enter");
  await expect(floor).toHaveValue("1");

  await page.getByRole("switch", { name: "Editor mode" }).click();
  const loaded = page.getByRole("button", { name: "Loaded Faculty Cards", exact: true });
  await loaded.click();
  const section = page.getByRole("combobox", { name: "Filter loaded cards by section" });
  await expect(section).toHaveCSS("align-items", "center");
  await section.click();
  await expect(section).toHaveCSS("appearance", "base-select");
  await page.keyboard.press("Escape");
  await expect(loaded).toHaveAttribute("aria-expanded", "true");
  await expect(section).toBeFocused();
  await section.click();
  await page.getByRole("option", { name: "BSIT 1A", exact: true }).click();
  await expect(section).toHaveValue("BSIT 1A");
});

test("tablet taps preview then add catalog cards in both schedules", async ({ browser, baseURL, isMobile }) => {
  test.skip(isMobile, "Checks touch on a supported editor viewport.");
  const tablet = await browser.newPage({ baseURL, hasTouch: true, isMobile: true, viewport: { width: 900, height: 768 } });
  try {
    await tablet.clock.install({ time: new Date("2026-11-29T12:00:00+08:00") });
    await tablet.goto("/explore");
    await tablet.getByRole("switch", { name: "Editor mode" }).tap();
    await tablet.getByRole("button", { name: "Faculty Loading Cards", exact: true }).tap();

    for (const name of ["Alex Reyes", "BSIT 1A"]) {
      const catalog = tablet.getByRole("region", { name: "Component catalog", exact: true });
      const card = catalog.getByRole("button", { name, exact: true });
      const preview = tablet.getByRole("tooltip");
      const hint = catalog.getByText("Tap for details. Tap the same card again to add.");
      if (name === "Alex Reyes") await expect(hint).toHaveCount(0);
      else await expect(hint).toBeVisible();
      await card.tap();
      await expect(preview).toBeVisible();
      await expect(card).toHaveAttribute("aria-pressed", "false");
      const panel = (await preview.boundingBox())!;
      expect(panel.x + panel.width).toBeLessThanOrEqual(900);
      expect(panel.y + panel.height).toBeLessThanOrEqual(768);
      await card.tap();
      await expect(card).toHaveAttribute("aria-pressed", "true");
      await expect(preview).toBeHidden();
      if (name === "Alex Reyes") await tablet.getByRole("button", { name: "Reserved Schedule", exact: true }).tap();
    }
  } finally {
    await tablet.close();
  }
});

test("catalog cards share title-only sizing and built cards preview toward the map", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.setViewportSize({ width: 1920, height: 1080 });
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  const preview = page.getByRole("tooltip");
  const catalog = page.getByRole("region", { name: "Component catalog", exact: true });

  async function checkCatalogTitle(name: string, detail: string) {
    const card = catalog.getByRole("button", { name, exact: true });
    await expect(card).toHaveText(name);
    await expect(card).toHaveCSS("min-height", "58px");
    await expect(card).toHaveCSS("padding", "9px 10px");
    await expect(card).toHaveCSS("font-size", "13px");
    await card.hover();
    await expect(preview.getByText(detail, { exact: true })).toBeVisible();
    await page.keyboard.press("Escape");
  }

  async function checkBuiltPreview(name: string, personField: string) {
    const panel = page.getByRole("region", { name, exact: true });
    if (!(await panel.isVisible())) await page.getByRole("button", { name, exact: true }).click();
    const card = panel.locator(".built-card").first();
    await expect(card).toBeVisible();
    await expect(card.locator(":scope > *")).toHaveCount(3);
    await expect(card.locator(".built-card-code")).toHaveCSS("font-size", "13px");
    await expect(card.locator(".built-card-status")).toHaveCSS("font-size", "13px");
    await expect(card.locator("strong")).toHaveCSS("font-size", "14px");
    const cardBounds = (await card.boundingBox())!;
    expect(cardBounds.height).toBeCloseTo(cardBounds.width, 0);
    const title = (await card.locator("strong").textContent())!.trim();
    await card.hover();
    await expect(preview.getByText(title, { exact: true })).toBeVisible();
    for (const field of [personField, "Section", "Venue", "Duration", "Placement"]) {
      await expect(preview.getByText(field, { exact: true })).toBeVisible();
    }
    const bounds = (await preview.boundingBox())!;
    expect(bounds.x + bounds.width).toBeLessThan((await panel.boundingBox())!.x);
    await expect(card).toHaveAttribute("aria-pressed", "false");
    await page.keyboard.press("Escape");
    await expect(preview).toBeHidden();
    await expect(panel).toBeVisible();
    await card.click();
    await expect(card).toHaveAttribute("aria-pressed", "true");
    await page.keyboard.press("Tab");
    await page.keyboard.press("Shift+Tab");
    await expect(card).toBeFocused();
    await expect(preview.getByText(personField, { exact: true })).toBeVisible();
    await page.keyboard.press("Escape");
  }

  await checkCatalogTitle("Alex Reyes", "Teaching focus");
  const facultyBuilder = page.getByRole("region", { name: "Faculty Loading Cards", exact: true });
  await facultyBuilder.getByRole("button", { name: "Subject", exact: true }).click();
  await checkCatalogTitle("Understanding the Self", "Subject code");
  await facultyBuilder.getByRole("button", { name: "Section", exact: true }).click();
  await checkCatalogTitle("BSIT 1A", "Year level");
  await checkBuiltPreview("Loaded Faculty Cards", "Faculty");

  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  const examBuilder = page.getByRole("region", { name: "Assessment Card Builder", exact: true });
  await checkCatalogTitle("BSIT 1A", "Students");
  await examBuilder.getByRole("button", { name: "Subject", exact: true }).click();
  const examSubject = catalog.getByRole("button").first();
  await checkCatalogTitle((await examSubject.textContent())!.trim(), "Subject code");
  await checkBuiltPreview("Built Assessment Card", "Proctor");
});

test("the class and assessment builders share catalog and built-card layouts", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.setViewportSize({ width: 1920, height: 1080 });
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  await page.getByRole("button", { name: "Loaded Faculty Cards", exact: true }).click();

  async function layout(builderName: string, itemName: string, builtName: string) {
    const builder = page.getByRole("region", { name: builderName, exact: true });
    const item = builder.getByRole("article", { name: itemName, exact: true });
    const trigger = item.getByRole("button", { name: itemName, exact: true });
    expect(await trigger.boundingBox()).toEqual(await item.boundingBox());
    await expect(trigger).toHaveCSS("min-height", "58px");

    const built = page.getByRole("region", { name: builtName, exact: true });
    const tile = built.locator(".built-card").first();
    const bounds = (await tile.boundingBox())!;
    const status = (await tile.locator(".built-card-status").boundingBox())!;
    const footer = (await built.getByRole("button", { name: "Edit", exact: true }).boundingBox())!;
    return { bounds, statusY: status.y - bounds.y, footer };
  }

  const classes = await layout("Faculty Loading Cards", "Alex Reyes", "Loaded Faculty Cards");
  const draft = page.getByRole("region", { name: "Draft card", exact: true });
  const faculty = draft.getByRole("textbox", { name: "Faculty", exact: true });
  const subject = draft.getByRole("textbox", { name: "Subject", exact: true });
  const section = draft.getByRole("textbox", { name: "Section", exact: true });
  const venue = draft.getByRole("textbox", { name: "Venue", exact: true });
  const slot = draft.getByRole("group", { name: "Faculty", exact: true });
  const facultyBox = (await faculty.boundingBox())!;
  const subjectBox = (await subject.boundingBox())!;
  expect(subjectBox.y).toBe(facultyBox.y);
  expect(subjectBox.width).toBe(facultyBox.width);
  expect((await section.boundingBox())!.y).toBeGreaterThan(facultyBox.y);
  expect((await venue.boundingBox())!.y).toBe((await section.boundingBox())!.y);
  await expect(draft).toHaveCSS("padding", "12px");
  await expect(slot).toHaveCSS("border-top-style", "dashed");
  await expect(venue.locator("..")).toHaveCSS("border-top-style", "solid");

  await subject.fill("Special Topics");
  const total = draft.getByRole("combobox", { name: "Total time", exact: true });
  expect((await section.boundingBox())!.width).toBeGreaterThan(facultyBox.width);
  expect((await total.boundingBox())!.y).toBe((await venue.boundingBox())!.y);
  expect((await total.boundingBox())!.x).toBeGreaterThan((await venue.boundingBox())!.x);

  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  const assessments = await layout("Assessment Card Builder", "BSIT 1A", "Built Assessment Card");
  expect(assessments.bounds).toEqual(classes.bounds);
  expect(assessments.statusY).toBe(classes.statusY);
  expect(assessments.footer).toEqual(classes.footer);

  const examDraft = page.getByRole("region", { name: "Assessment card components", exact: true });
  const type = examDraft.getByRole("combobox", { name: "Assessment Type", exact: true });
  const examSection = examDraft.getByRole("textbox", { name: "Section", exact: true });
  await expect(examDraft).toHaveCSS("padding", "12px");
  await expect(type).toHaveCSS("min-height", "36px");
  expect((await type.boundingBox())!.width).toBe(facultyBox.width);
  expect((await type.boundingBox())!.y).toBe((await examSection.boundingBox())!.y);

  await page.setViewportSize({ width: 900, height: 768 });
  expect((await examSection.boundingBox())!.y).toBeGreaterThan((await type.boundingBox())!.y);
  await expect(examDraft.getByRole("button", { name: "Save assessment card", exact: true })).toBeInViewport();
  const fields = examDraft.getByRole("group", { name: "Assessment card fields", exact: true });
  expect(await fields.evaluate((element) => element.scrollHeight > element.clientHeight)).toBe(true);
});

test("registrar can see an off-map commitment in the section timetable", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const dialog = await openExternal(page);
  const floor = page.getByRole("combobox", { name: "Building floor" });
  const map = page.locator(".floor-canvas");
  const viewBox = await map.getAttribute("viewBox");
  await dialog.getByRole("searchbox", { name: "Search entries" }).fill("BSCE 2A");
  await dialog.getByRole("button", { name: "BSCE 2A", exact: true }).click();
  await expect(dialog.getByRole("button", { name: /Computer Fundamentals and Programming, Tuesday 1:00 PM–4:00 PM, Science Building/ })).toBeVisible();
  await page.keyboard.press("Escape");
  await expect(dialog).toBeHidden();
  await expect(page.getByRole("button", { name: "Schedule Builder", exact: true })).toBeFocused();
  await expect(floor).toHaveValue("0");
  await expect(map).toHaveAttribute("viewBox", viewBox!);
});

test("weekly schedule opens in the guest view with room and section browsing", async ({ page, isMobile }) => {
  await page.goto("/explore");
  await page.getByRole("button", { name: "Weekly schedule" }).click();
  const week = page.getByRole("complementary", { name: "Weekly schedule" });
  await expect(week.getByRole("combobox", { name: "Preview as" })).toHaveCount(0);
  await expect(week.getByRole("button", { name: "My schedule", exact: true })).toHaveCount(0);
  const pe = week.getByRole("button", { name: /PATH-Fit I.*Wednesday 3:00 PM–5:00 PM, Tennis Yard/ });
  await week.getByRole("button", { name: "Section", exact: true }).click({ timeout: 4000 });
  const sectionPicker = week.getByRole("combobox", { name: "Find a section" });
  await expect(sectionPicker.getByRole("option", { name: /^BS Biology\b/i })).toHaveCount(0);
  await sectionPicker.selectOption("BSIT 1A");
  await expect(week.getByRole("button", { name: /Introduction to Computing/ })).toHaveCount(2);
  await expect(pe).toBeVisible();
  if (isMobile) {
    await pe.scrollIntoViewIfNeeded();
    expect(await week.evaluate((element) => element.scrollTop)).toBeGreaterThan(0);
  }
  await pe.click();
  const details = page.getByRole("complementary", { name: "Schedule details" });
  await expect(details.getByText("Tennis Yard", { exact: true })).toBeVisible();
  await expect(details.getByText("Wednesday", { exact: true })).toBeVisible();
  await expect(week).toBeVisible();
  await pe.click();
  await expect(details).toBeHidden();
  await week.getByRole("button", { name: "Room / Venue", exact: true }).click();
  const venue = week.getByRole("combobox", { name: "Find a venue" });
  await expect(venue.getByRole("option", { name: "Tennis Yard" })).toHaveCount(1);
  await expect(venue.getByRole("option", { name: "Science Building · Room 204" })).toHaveCount(1);
  await venue.selectOption({ label: "Tennis Yard" });
  await expect(pe).toHaveCount(1);
  await expect(week.getByRole("button", { name: "Room / Venue", exact: true })).toHaveAttribute("aria-pressed", "true");
  await venue.selectOption({ label: "CISC Laboratory 25" });
  await expect(week.getByRole("button", { name: /Computer Programming 1, Lab/ })).toBeVisible();
  await expect(page.getByRole("combobox", { name: "Building floor" })).toHaveValue("1");
  await expect(page.getByRole("button", { name: "CISC Laboratory 25", exact: true })).toHaveAttribute("aria-pressed", "true");
  await expect(week.getByLabel("Choose a date")).toHaveCount(0);
});

test("a placed loaded card is shared by the external editor and Weekly schedule", async ({ page, isMobile }) => {
  test.skip(isMobile, "Placement requires the registrar editor.");
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await buildLoadingCard(page, { subject: "Partner Fitness", venue: "Tennis Yard" });
  const editor = await openExternal(page, "BSIT 2A");
  const premade = editor.getByRole("region", { name: "Premade cards" });
  const card = premade.getByRole("button", { name: /Partner Fitness/ });
  const grid = editor.getByRole("region", { name: "Monday to Sunday timetable" });
  await card.press("Enter");
  await grid.press("Enter");
  const booking = grid.getByRole("button", { name: /Partner Fitness, Monday 7:00 AM–8:00 AM/ });
  await expect(booking).toHaveCount(1);
  await page.keyboard.press("Escape");

  const toggle = page.getByRole("button", { name: "Weekly schedule" });
  if (await toggle.getAttribute("aria-expanded") === "false") await toggle.click();
  const week = page.getByRole("complementary", { name: "Weekly schedule" });
  await week.getByRole("button", { name: "Section", exact: true }).click();
  await week.getByRole("combobox", { name: "Find a section" }).selectOption("BSIT 2A");
  const visibleBooking = week.getByRole("button", { name: /Partner Fitness, Monday 7:00 AM–8:00 AM, Tennis Yard/ });
  await expect(visibleBooking).toHaveCount(1);
  await week.getByRole("button", { name: "Room / Venue" }).click();
  await week.getByRole("combobox", { name: "Find a venue" }).selectOption("tennis-yard");
  await expect(visibleBooking).toHaveCount(1);

  await openExternal(page, "BSIT 2A");
  await booking.dragTo(grid.locator(".week-column").nth(1), { targetPosition: { x: 20, y: 1 } });
  const moved = /Partner Fitness, Tuesday 7:00 AM–8:00 AM, Tennis Yard/;
  await expect(grid.getByRole("button", { name: moved })).toHaveCount(1);
  await page.keyboard.press("Escape");
  await expect(week.getByRole("combobox", { name: "Find a venue" })).toHaveValue("tennis-yard");
  await expect(week.getByRole("button", { name: moved })).toHaveCount(1);
  await expect(visibleBooking).toHaveCount(0);

  await openExternal(page, "BSIT 2A");
  await grid.getByRole("button", { name: moved }).click();
  await editor.getByRole("button", { name: "Unplace booking", exact: true }).click();
  await expect(card).toHaveAttribute("draggable", "true");
  await page.keyboard.press("Escape");
  await expect(week.getByRole("button", { name: moved })).toHaveCount(0);
});

test("Schedule Builder opens the current room editor for classes and assessments", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.setViewportSize({ width: 900, height: 768 });
  await page.goto("/explore");
  const trigger = page.getByRole("button", { name: "Schedule Builder", exact: true });
  await expect(trigger).toHaveCount(0);
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await expect(trigger).toHaveCount(1);
  await expect(page.getByRole("button", { name: /^(Internal|External) Schedule$/ })).toHaveCount(0);
  await trigger.press("Enter", { timeout: 5000 });
  const dialog = page.getByRole("dialog", { name: "Room schedule editor" });
  const close = dialog.getByRole("button", { name: "Close editor" });
  await expect(dialog.getByRole("heading", { name: "CISC Room 3", exact: true })).toBeVisible();
  await expect(dialog.getByLabel("Exam week", { exact: true })).toHaveCount(0);
  const scope = page.getByRole("group", { name: "Schedule scope" });
  const internalScope = scope.getByRole("button", { name: "Internal", exact: true });
  const externalScope = scope.getByRole("button", { name: "External", exact: true });
  const openDialog = (await dialog.elementHandle())!;
  await expect(internalScope).toHaveAttribute("aria-pressed", "true");
  await externalScope.press("Enter");
  const externalDialog = page.getByRole("dialog", { name: "External Schedule" });
  await expect(externalDialog.getByRole("complementary", { name: "CISC resources" }).getByRole("button", { name: "BSIT 1A", exact: true })).toBeVisible();
  await expect(externalScope).toBeFocused();
  await expect(externalScope).toHaveAttribute("aria-pressed", "true");
  expect(await externalDialog.evaluate((element, original) => element === original && (element as HTMLDialogElement).open, openDialog)).toBe(true);
  await internalScope.press("Space");
  await expect(dialog.getByRole("heading", { name: "CISC Room 3", exact: true })).toBeVisible();
  await expect(internalScope).toBeFocused();
  const scopeBounds = (await scope.boundingBox())!;
  const closeBounds = (await close.boundingBox())!;
  expect(closeBounds.y + closeBounds.height).toBeLessThan(scopeBounds.y);
  await page.mouse.click(2, 2);
  await expect(dialog).toBeHidden();
  await expect(trigger).toBeFocused();

  const requirements = (await page.getByRole("button", { name: "Faculty requirements", exact: true }).boundingBox())!;
  const term = (await page.getByRole("group", { name: "Schedule term" }).boundingBox())!;
  const launcher = (await trigger.boundingBox())!;
  expect(requirements.x + requirements.width).toBeLessThan(launcher.x);
  expect(launcher.y + launcher.height).toBeLessThan(term.y);

  await page.getByRole("combobox", { name: "Building floor" }).selectOption("1");
  const mapRoom = page.getByRole("button", { name: "CISC Laboratory 25", exact: true });
  await mapRoom.press("Enter");
  await expect(page.getByRole("complementary", { name: "Weekly schedule" }).getByRole("heading", { name: "CISC Laboratory 25" })).toBeVisible();
  await trigger.click();
  await expect(internalScope).toHaveAttribute("aria-pressed", "true");
  await expect(dialog.getByRole("heading", { name: "CISC Laboratory 25", exact: true })).toBeVisible();
  await externalScope.click();
  await page.keyboard.press("Escape");
  await expect(externalDialog).toBeHidden();
  await expect(trigger).toBeFocused();
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await expect(trigger).toHaveCount(1);
  await expect(page.getByRole("button", { name: /^(Internal|External) Schedule$/ })).toHaveCount(0);
  await trigger.click();
  await expect(dialog.getByRole("heading", { name: "CISC Laboratory 25", exact: true })).toBeVisible();
  await expect(dialog.getByLabel("Exam week", { exact: true })).toBeVisible();
  await close.click();
  await expect(trigger).toBeFocused();
});

test("map rooms and card builders share the left panel in both editor schedules", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.setViewportSize({ width: 900, height: 768 });
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const weeklyToggle = page.getByRole("button", { name: "Weekly schedule", exact: true });
  const week = page.getByRole("complementary", { name: "Weekly schedule" });

  for (const { mode, builder, room, booking } of [
    { mode: "Class Schedule", builder: "Faculty Loading Cards", room: "CISC Room 3", booking: /Introduction to Computing, Monday/ },
    { mode: "Reserved Schedule", builder: "Assessment Card Builder", room: "CISC Laboratory 11", booking: /Introduction to Computing, Lab practical, Friday/ },
  ]) {
    await page.getByRole("button", { name: mode, exact: true }).click();
    const builderToggle = page.getByRole("button", { name: builder, exact: true });
    const builderPanel = page.getByRole("region", { name: builder, exact: true });
    await expect(weeklyToggle).toBeVisible();
    await expect(page.getByRole("button", { name: "Fit Center" })).toBeInViewport({ ratio: 1 });
    await expect(page.locator(".right-panel-slot button")).toBeInViewport({ ratio: 1 });
    const weeklyBounds = (await weeklyToggle.boundingBox())!;
    const builderBounds = (await builderToggle.boundingBox())!;
    expect(builderBounds.x + builderBounds.width).toBeLessThan(weeklyBounds.x);
    expect(weeklyBounds.y).toBe(builderBounds.y);

    await builderToggle.click();
    await page.getByRole("button", { name: room, exact: true }).press("Enter");
    await expect(builderPanel).toBeHidden();
    await expect(weeklyToggle).toHaveAttribute("aria-expanded", "true");
    await expect(week.getByRole("heading", { name: room, exact: true })).toBeVisible();
    await expect(week.getByRole("button", { name: "Room / Venue", exact: true })).toHaveAttribute("aria-pressed", "true");
    await expect(week.getByRole("button", { name: "Section", exact: true })).toBeVisible();
    await expect(week.getByRole("button", { name: booking })).toBeVisible();
    await expect(page.getByRole("dialog")).toBeHidden();

    await builderToggle.click();
    await expect(week).toBeHidden();
    await expect(builderPanel).toBeVisible();
    await weeklyToggle.press("Enter");
    await expect(builderPanel).toBeHidden();
    await week.getByRole("button", { name: booking }).press("Escape");
    await expect(week).toBeHidden();
    await expect(weeklyToggle).toBeFocused();
  }
});

test("class and assessment external editors fit on a supported tablet", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.setViewportSize({ width: 900, height: 768 });
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const trigger = page.getByRole("button", { name: "Schedule Builder", exact: true });
  const term = page.getByRole("group", { name: "Schedule term" });
  const triggerBounds = (await trigger.boundingBox())!;
  expect(triggerBounds.y + triggerBounds.height).toBeLessThan((await term.boundingBox())!.y);
  await trigger.press("Enter");
  const externalScope = page.getByRole("group", { name: "Schedule scope" }).getByRole("button", { name: "External", exact: true });
  await externalScope.press("Enter");
  const dialog = page.getByRole("dialog", { name: "External Schedule" });
  await expect(dialog.getByRole("button", { name: "External", exact: true })).toHaveAttribute("aria-pressed", "true");
  await expect(externalScope).toBeFocused();
  await expect(dialog.getByRole("button", { name: "Schedule assistant", exact: true })).toHaveCount(0);
  const directory = dialog.getByRole("complementary", { name: "CISC resources" });
  const filter = (await directory.getByRole("combobox", { name: "Filter by entry type" }).boundingBox())!;
  const search = (await directory.getByRole("searchbox", { name: "Search entries" }).boundingBox())!;
  expect(filter.x + filter.width).toBeLessThanOrEqual(search.x);
  expect(filter.y).toBeCloseTo(search.y, 0);
  await expect(directory.getByRole("button", { name: "BSIT 1A", exact: true })).toBeVisible();
  await expect(dialog.getByRole("region", { name: "Premade cards" })).toBeVisible();
  await dialog.getByRole("group", { name: "Schedule scope" }).getByRole("button", { name: "Section", exact: true }).click();
  const internalDialog = page.getByRole("dialog", { name: "Room schedule editor" });
  await internalDialog.getByRole("region", { name: "Sections" }).getByRole("button", { name: "BSIT 1A", exact: true }).click();
  await expect(internalDialog.getByRole("heading", { name: "BSIT 1A", exact: true })).toBeVisible();
  await internalDialog.getByRole("group", { name: "Editor panels" }).getByRole("button", { name: "Rooms", exact: true }).click();
  await internalDialog.getByRole("region", { name: "Filter by venue" }).getByRole("button", { name: "External", exact: true }).click();
  await expect(internalDialog.getByRole("region", { name: "Monday to Sunday timetable" }).getByRole("button", { name: /PATH-Fit I.*Tennis Yard/ })).toBeVisible();
  await internalDialog.getByRole("button", { name: "Close editor" }).click();
  await expect(trigger).toBeFocused();
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await trigger.press("Enter");
  await externalScope.press("Enter");
  await expect(dialog.getByRole("complementary", { name: "Assessment sections" }).getByRole("button", { name: "BSCE 2A", exact: true })).toBeVisible();
  await expect(dialog.getByRole("combobox", { name: "Filter by entry type" })).toHaveCount(0);
  await expect(dialog.getByRole("group", { name: "Exam week navigation" })).toBeInViewport({ ratio: 1 });
  const examWeek = dialog.getByLabel("Exam week", { exact: true });
  await examWeek.fill("2026-12-03");
  await expect(examWeek).toHaveValue("2026-11-30");
});

test("section and faculty timetables use only their booked rooms and keep the shared editor open", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click();
  const editor = page.getByRole("dialog", { name: "Room schedule editor" });
  const scope = editor.getByRole("group", { name: "Schedule scope" });
  const grid = editor.getByRole("region", { name: "Monday to Sunday timetable" });
  const venues = editor.getByRole("region", { name: "Filter by venue" });
  const internal = grid.getByRole("button", { name: /Introduction to Computing, Monday.*CISC Room 3/ });
  const external = grid.getByRole("button", { name: /PATH-Fit I.*Tennis Yard/ });

  await scope.getByRole("button", { name: "Section", exact: true }).click();
  await editor.getByRole("region", { name: "Sections" }).getByRole("button", { name: "BSIT 1A", exact: true }).click();
  const library = editor.getByRole("region", { name: "Premade cards" });
  const lecture = library.getByRole("button", { name: /ITCC43, Introduction to Computing,/ });
  await expect(lecture).toHaveAttribute("draggable", "false");
  await expect(internal).toHaveAttribute("draggable", "false");
  await expect(library.getByRole("group", { name: "Card splitting and merging" })).toHaveCount(0);
  await expect(editor.getByRole("group", { name: "Schedule editing locks" })).toHaveCount(0);
  await lecture.press("Enter");
  await expect(grid.locator(".week-drop-column")).toHaveCount(0);
  await expect(library.getByRole("button", { name: /Computer Programming/ })).toHaveCount(0);
  await expect(internal).toBeVisible();
  await expect(external).toBeVisible();
  await expect(venues.getByRole("button", { name: "Conference Room" })).toHaveCount(0);
  await venues.getByRole("button", { name: "CISC Room 3", exact: true }).click();
  await expect(internal).toBeVisible();
  await expect(external).toHaveCount(0);
  await venues.getByRole("button", { name: "External", exact: true }).click();
  await expect(internal).toHaveCount(0);
  await external.click();
  const details = editor.getByRole("region", { name: "Card details" });
  await expect(details.getByText("Tennis Yard", { exact: true })).toBeVisible();
  await venues.getByRole("button", { name: "All venues", exact: true }).click();
  await expect(internal).toBeVisible();

  await scope.getByRole("button", { name: "Faculty", exact: true }).press("Enter");
  await expect(scope.getByRole("button", { name: "Faculty", exact: true })).toBeFocused();
  await editor.getByRole("region", { name: "Faculty" }).getByRole("button", { name: "Alex Reyes", exact: true }).click();
  await expect(internal).toHaveAttribute("draggable", "false");
  await internal.press("Space");
  await expect(grid.locator(".week-drop-column")).toHaveCount(0);
  await expect(details.getByRole("heading", { name: "Introduction to Computing", exact: true })).toBeVisible();
  await expect(details.getByRole("button", { name: /Move placement/ })).toHaveCount(0);
  await expect(details.getByRole("button", { name: /Locate placement/ })).toBeVisible();
  await expect(external).toHaveCount(0);
  await scope.getByRole("button", { name: "Section", exact: true }).click();
  await expect(editor.getByRole("heading", { name: "BSIT 1A", exact: true })).toBeVisible();
  await expect(external).toBeVisible();
  await scope.getByRole("button", { name: "Internal", exact: true }).click();
  await expect(internal).toHaveAttribute("draggable", "true");
});

test("internal and external calendars share column widths and keep scope on the title row", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click();
  const scope = page.getByRole("group", { name: "Schedule scope" });
  const lock = page.getByRole("button", { name: "Schedule lock" });
  const sourceLock = page.getByRole("button", { name: "Lock external sources", exact: true });
  const center = page.locator("dialog[open] .editor-calendar");
  const column = await center.boundingBox();
  const title = (await center.getByRole("heading", { name: "CISC Room 3", exact: true }).boundingBox())!;
  const toggle = (await scope.boundingBox())!;
  const lockBox = (await lock.boundingBox())!;
  const sourceBox = (await sourceLock.boundingBox())!;
  expect(toggle.y + toggle.height / 2).toBeCloseTo(title.y + title.height / 2, 0);
  expect(toggle.x).toBeGreaterThan(title.x);
  expect(lockBox.y + lockBox.height).toBeLessThanOrEqual(toggle.y);
  expect(toggle.x + toggle.width).toBeCloseTo(lockBox.x + lockBox.width, 0);
  expect(sourceBox.y).toBeCloseTo(lockBox.y, 0);
  expect(sourceBox.x + sourceBox.width).toBeLessThan(lockBox.x);
  await scope.getByRole("button", { name: "External", exact: true }).press("Enter");
  await expect(scope.getByRole("button", { name: "External", exact: true })).toBeFocused();
  expect(await center.boundingBox()).toEqual(column);
  expect(await scope.boundingBox()).toEqual(toggle);
  expect(await lock.boundingBox()).toEqual(lockBox);
  expect(await sourceLock.boundingBox()).toEqual(sourceBox);
});
