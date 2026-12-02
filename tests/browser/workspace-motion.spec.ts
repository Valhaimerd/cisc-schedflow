import { expect, test } from "./workspace-test";

test("weekly schedule details animate on selection and dismissal", async ({ page }) => {
  await page.emulateMedia({ reducedMotion: "no-preference" });
  await page.goto("/explore");
  await page.getByRole("button", { name: "Weekly schedule", exact: true }).click();
  const weekly = page.getByRole("complementary", { name: "Weekly schedule" });
  await weekly.getByRole("combobox", { name: "Find a venue" }).selectOption({ label: "CISC Room 3" });

  const block = weekly.getByRole("button", { name: /Introduction to Computing, Monday/ });
  const details = page.getByRole("complementary", { name: "Schedule details" });
  await block.click();
  await expect.poll(() => details.evaluate((panel) => panel.getAnimations().length), {
    intervals: [16, 25, 40],
  }).toBeGreaterThan(0);
  await expect(details).toHaveCSS("opacity", "1");

  await details.getByRole("heading").press("Escape");
  await expect(block).toBeFocused();
  const leaving = page.locator(".details-panel.schedule-details-leave-active");
  await expect(leaving).toHaveAttribute("inert", "");
  await expect(leaving).toHaveCount(0);

  await page.emulateMedia({ reducedMotion: "reduce" });
  await block.press("Enter");
  await expect(details).toBeVisible();
  await expect(details).toHaveCSS("transition-duration", "0s");
});

test("workspace motion follows timetable switches, scroll input, and dialog dismissal", async ({ page, isMobile }) => {
  test.skip(isMobile, "The test exercises the registrar's editing workspace.");
  await page.emulateMedia({ reducedMotion: "no-preference" });
  await page.goto("/explore");

  const workspace = page.getByRole("main", { name: "CISC building map" });
  await expect(workspace.locator(".canvas-heading")).toHaveCSS("animation-name", "workspace-heading-in");
  await expect(workspace.locator(".canvas-footer")).toHaveCSS("animation-name", "workspace-footer-in");

  await workspace.getByRole("button", { name: "CISC Room 3", exact: true }).click();
  const weekly = workspace.getByRole("complementary", { name: "Weekly schedule" });
  const timetable = weekly.getByRole("region", { name: "Monday to Sunday timetable" });
  const venue = weekly.getByRole("combobox", { name: "Find a venue" });
  await venue.click();
  await expect(weekly.locator("select:open")).toHaveCount(1);
  await expect(venue).toHaveCSS("appearance", "base-select");
  await page.mouse.click(5, 5);
  await expect(weekly.locator("select:open")).toHaveCount(0);
  await venue.selectOption({ label: "CISC Room 2" });
  expect(await timetable.evaluate((el) => el.getAnimations().some((animation) => animation.id === "workspace-timetable"))).toBe(true);

  await workspace.getByRole("switch", { name: "Editor mode" }).click();
  await workspace.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  await workspace.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  const assessment = workspace.getByRole("region", { name: "Assessment Card Builder", exact: true });
  expect(await assessment.evaluate((el) => el.getAnimations().some((animation) => animation.id === "workspace-panel-switch"))).toBe(true);

  await workspace.getByRole("button", { name: "Class Schedule", exact: true }).click();
  await workspace.getByRole("button", { name: "Class Builder", exact: true }).click();
  const builder = page.getByRole("dialog", { name: "Class Builder", exact: true });
  const subjects = builder.locator(".class-subject-results");
  await subjects.hover();
  await page.mouse.wheel(0, 400);
  await expect(subjects).toHaveClass(/lenis/);
  await expect.poll(() => subjects.evaluate((el) => el.scrollTop)).toBeGreaterThan(0);

  await builder.getByRole("button", { name: "Add BSIT First year section" }).click();
  const added = builder.getByRole("spinbutton", { name: "Students in BSIT 1D" });
  await expect(added).toBeVisible();
  await expect.poll(() => added.evaluate((el) => el.closest("label")!.getAnimations().length), {
    intervals: [16, 25, 40],
  }).toBeGreaterThan(0);

  await builder.getByRole("button", { name: "Remove BSIT First year section" }).click();
  await expect(added).toHaveCount(0);
  await builder.getByRole("button", { name: "Add program", exact: true }).click();
  const program = page.getByRole("dialog", { name: "Add program", exact: true });
  await program.getByRole("textbox", { name: "Program code" }).fill("BSCM");
  await program.getByRole("textbox", { name: "Program name" }).fill("Computing Management");
  await program.getByRole("button", { name: "Save program" }).click();
  const programPicker = builder.getByRole("combobox", { name: "Other program" });
  await expect(programPicker).toHaveValue("BSCM · Computing Management");
  await expect(builder.getByRole("checkbox", { name: "BSCM First year" })).toBeVisible();
  await programPicker.click();
  const programMenu = builder.getByRole("listbox").locator("..");
  await expect.poll(() => programMenu.evaluate((el) => el.getAnimations().length), {
    intervals: [16, 25, 40],
  }).toBeGreaterThan(0);
  await programPicker.press("Escape");
  await expect(programPicker).toHaveAttribute("aria-expanded", "false");
  await expect(builder).toBeVisible();

  await builder.getByRole("button", { name: "Close Class Builder" }).click();
  const closing = page.locator("dialog.class-builder-dialog:not([open])");
  expect(await closing.evaluate((el) => el.getAnimations().length)).toBeGreaterThan(0);
  await expect(closing).toHaveCount(0);

  const schedule = workspace.getByRole("button", { name: "Schedule Builder", exact: true });
  await schedule.click();
  const editor = page.getByRole("dialog", { name: "Room schedule editor" });
  const grid = editor.getByRole("region", { name: "Monday to Sunday timetable" });
  await editor.getByRole("region", { name: "Rooms", exact: true }).getByRole("button", { name: "CISC Room 3", exact: true }).click();
  expect(await grid.evaluate((el) => el.getAnimations().some((animation) => animation.id === "workspace-timetable"))).toBe(true);
  await page.keyboard.press("Escape");
  const closingEditor = page.locator("dialog.schedule-editor-dialog:not([open])");
  expect(await closingEditor.evaluate((el) => el.getAnimations().length)).toBeGreaterThan(0);
  await expect(schedule).toBeFocused();

  await page.emulateMedia({ reducedMotion: "reduce" });
  await expect(workspace.locator(".canvas-heading")).toHaveCSS("animation-name", "none");
  await workspace.getByRole("button", { name: "Class Builder", exact: true }).click();
  await subjects.hover();
  await page.mouse.wheel(0, 400);
  await expect.poll(() => subjects.evaluate((el) => el.scrollTop)).toBeGreaterThan(0);
  await expect(subjects).not.toHaveClass(/lenis/);
});

test("both schedule builders animate scope, catalog, and draft changes", async ({ page, isMobile }) => {
  test.skip(isMobile, "The test exercises the registrar's editing workspace.");
  await page.emulateMedia({ reducedMotion: "no-preference" });
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();

  for (const [mode, panelName, fieldName] of [
    ["Class Schedule", "Faculty Loading Cards", "Section"],
    ["Reserved Schedule", "Assessment Card Builder", "Section component"],
  ]) {
    await page.getByRole("button", { name: mode, exact: true }).click();
    const toggle = page.getByRole("button", { name: panelName, exact: true });
    await toggle.click();
    const panel = page.getByRole("region", { name: panelName, exact: true });
    const catalog = panel.getByRole("region", { name: "Component catalog" });
    await panel.getByRole("button", { name: "Subject", exact: true }).click();
    expect(await catalog.evaluate((element) =>
      element.getAnimations().some((animation) => animation.id === "workspace-catalog-switch"))).toBe(true);

    await panel.getByRole("button", { name: "Section", exact: true }).click();
    const field = panel.getByRole("group", { name: fieldName, exact: true });
    await catalog.getByRole("article", { name: "BSIT 1A", exact: true }).dragTo(field);
    const selected = field.getByText("BSIT 1A", { exact: true });
    expect(await selected.evaluate((element) =>
      element.getAnimations().some((animation) => animation.id === "workspace-draft-add"))).toBe(true);
    await field.getByRole("button", { name: "Remove BSIT 1A", exact: true }).click();
    expect(await field.getByRole("textbox").evaluate((element) =>
      element.getAnimations().some((animation) => animation.id === "workspace-draft-remove"))).toBe(true);

    await toggle.click();
    await expect(panel).toBeHidden();
    await page.getByRole("button", { name: "Schedule Builder", exact: true }).click();
    const editor = page.getByRole("dialog");
    for (const scope of ["External", "Section", "Faculty", "Internal"]) {
      const tab = editor.getByRole("group", { name: "Schedule scope" }).getByRole("button", { name: scope, exact: true });
      await tab.click();
      expect(await editor.locator(".editor-content").evaluate((element) =>
        element.getAnimations().some((animation) => animation.id === "workspace-editor-switch"))).toBe(true);
      await expect(tab).toBeFocused();
    }
    await editor.getByRole("button", { name: "Close editor", exact: true }).click();
    await expect(editor).toBeHidden();
  }

  await page.emulateMedia({ reducedMotion: "reduce" });
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click();
  const editor = page.getByRole("dialog");
  await editor.getByRole("group", { name: "Schedule scope" }).getByRole("button", { name: "External", exact: true }).click();
  expect(await editor.locator(".editor-content").evaluate((element) => element.getAnimations().length)).toBe(0);
});

test("phone swipes scroll the weekly panel through Lenis", async ({ page, isMobile }) => {
  test.skip(!isMobile, "The test exercises the phone's touch viewport.");
  await page.emulateMedia({ reducedMotion: "no-preference" });
  await page.goto("/explore");
  await page.getByRole("button", { name: "Weekly schedule", exact: true }).tap();
  const weekly = page.getByRole("complementary", { name: "Weekly schedule" });
  await weekly.getByRole("combobox", { name: "Find a venue" }).selectOption({ label: "CISC Room 3" });
  const bounds = (await weekly.boundingBox())!;
  const x = bounds.x + bounds.width / 2;
  const y = bounds.y + bounds.height * 0.8;
  const touch = await page.context().newCDPSession(page);
  await touch.send("Input.dispatchTouchEvent", { type: "touchStart", touchPoints: [{ x, y }] });
  for (const distance of [16, 32, 48, 64]) {
    await touch.send("Input.dispatchTouchEvent", { type: "touchMove", touchPoints: [{ x, y: y - distance }] });
  }
  await touch.send("Input.dispatchTouchEvent", { type: "touchEnd", touchPoints: [] });
  await expect(weekly).toHaveClass(/lenis/);
  await expect.poll(() => weekly.evaluate((el) => el.scrollTop)).toBeGreaterThan(0);
});
