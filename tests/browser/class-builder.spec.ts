import { expect, test } from "./workspace-test";
import { choosePreviewProgram, openExternal } from "./external-card-helpers";

test("Class Schedule starts with placed catalog cards and eligible partner sections", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Loaded Faculty Cards", exact: true }).click();
  const loaded = page.getByRole("region", { name: "Loaded Faculty Cards", exact: true });
  await expect(loaded.getByRole("button", { name: /ITCC43.*Introduction to Computing Alex Reyes BSIT 1A.*Placed$/ })).toBeVisible();
  await expect(loaded.getByRole("button", { name: /Computer Programming 1 Sam Flores BSIT 1[BC].*Placed$/ })).toHaveCount(2);
  await expect(loaded.getByRole("button", { name: /PE 31.*Riley Dizon BSIT 1A Tennis Yard Placed$/ })).toBeVisible();
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click();
  const schedule = page.getByRole("dialog", { name: "Room schedule editor" });
  await expect(schedule.getByRole("region", { name: "Premade cards" }).getByRole("button", { name: /ITCC43, Introduction to Computing,.*Alex Reyes/ })).toBeVisible();
  await expect(schedule.getByRole("button", { name: /ITCC43, Introduction to Computing, Monday 9:00 AM–11:00 AM, CISC Room 3/ })).toBeVisible();
  await page.getByRole("group", { name: "Schedule scope" }).getByRole("button", { name: "External", exact: true }).click();
  const external = page.getByRole("dialog", { name: "External Schedule", exact: true });
  const directory = external.getByRole("complementary", { name: "CISC resources" });
  const externalGrid = external.getByRole("region", { name: "Monday to Sunday timetable" });
  await directory.getByRole("button", { name: "BSIT 1A", exact: true }).click();
  await expect(externalGrid.getByRole("button", { name: /PE 31, PATH-Fit I.*Tennis Yard/ })).toBeVisible();
  await directory.getByRole("button", { name: "Jamie Lim", exact: true }).click();
  await expect(externalGrid.getByRole("button", { name: /ESC31, Computer Fundamentals and Programming,.*Science Building/ })).toBeVisible();
  await external.getByRole("button", { name: "Close External Schedule" }).click();

  await page.getByRole("button", { name: "Class Builder", exact: true }).click();
  const setup = page.getByRole("dialog", { name: "Class Builder" });
  await choosePreviewProgram(setup, "BSAM");
  const deleteProgram = setup.getByRole("button", { name: "Delete program", exact: true });
  await expect(setup.getByRole("checkbox", { name: "BSAM Fourth year" })).toBeChecked();
  await expect(setup.getByRole("spinbutton", { name: "Students in BSAM 4A" })).toBeEmpty();
  await expect(setup.getByRole("checkbox", { name: "BSAM First year" })).not.toBeChecked();
  await expect(setup.getByRole("article", { name: "Understanding the Self" })).toContainText("3 units");
  await expect(setup.getByRole("article", { name: "Desktop Publishing and Web Design" })).toHaveCount(0);
  await expect(setup.getByRole("article", { name: "Introduction to Computing" })).toHaveCount(0);
  await setup.getByRole("combobox", { name: "Other program" }).fill("BSIS");
  await expect(setup.getByRole("status")).toHaveText("No programs match.");
  await choosePreviewProgram(setup, "BSACCY");
  await expect(deleteProgram).toBeDisabled();
  await expect(setup.getByText(/BSACCY 1A is used by a built card/)).toBeVisible();
  await expect(setup.getByRole("spinbutton", { name: "Students in BSACCY 1A" })).toBeEmpty();
  await setup.getByRole("checkbox", { name: "BSACCY Second year" }).check();
  await setup.getByRole("button", { name: "Add BSACCY Second year section" }).click();
  await setup.getByRole("spinbutton", { name: "Students in BSACCY 2A" }).fill("32");
  await setup.getByRole("button", { name: "Close Class Builder" }).click();

  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  const catalog = page.getByRole("region", { name: "Component catalog" });
  await page.getByRole("button", { name: "Subject", exact: true }).click();
  const source = page.getByRole("combobox", { name: "Catalog source" });
  const search = page.getByRole("searchbox", { name: "Search catalog" });
  await source.selectOption("internal");
  await search.fill("ITCC43");
  await expect(catalog.getByRole("button", { name: "Introduction to Computing", exact: true })).toBeVisible();
  await search.fill("IT 111");
  await expect(page.getByText("No catalog matches for this draft.")).toBeVisible();
  await search.fill("GEE 22");
  await expect(catalog.getByRole("button", { name: "Business Logic", exact: true })).toBeVisible();
  await search.fill("GEC 11");
  await expect(page.getByRole("button", { name: /Understanding the Self/ })).toHaveCount(0);
  await source.selectOption("external");
  await expect(page.getByRole("button", { name: /Understanding the Self/ })).toBeVisible();
  await search.fill("");
  await page.getByRole("button", { name: "Section", exact: true }).click();
  for (const name of ["BSAM 4A", "ABHIST 1A", "BSACCY 1A", "BSACCY 2A"]) {
    await expect(catalog.getByRole("button", { name, exact: true })).toHaveCSS("background-color", "rgb(231, 239, 251)");
  }
  await search.fill("BSACCY 2A");
  await catalog.getByRole("button", { name: "BSACCY 2A", exact: true }).hover();
  await expect(page.getByRole("tooltip").getByText("32", { exact: true })).toBeVisible();
  await search.hover();
  await search.fill("");
  await expect(catalog.getByRole("button", { name: "BSIT 1A", exact: true })).toHaveCount(0);
  await source.selectOption("internal");
  await expect(catalog.getByRole("button", { name: "BSIT 1A", exact: true })).toHaveCSS("background-color", "rgb(247, 249, 245)");
  await expect(catalog.getByRole("button", { name: "BSACCY 2A", exact: true })).toHaveCount(0);
  await page.getByRole("combobox", { name: "Semester", exact: true }).selectOption("2");
  await expect(loaded.getByText("No loaded cards yet.")).toBeVisible();
});

test("Add program validates in a modal and returns focus to Class Builder", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Class Builder", exact: true }).click();
  const builder = page.getByRole("dialog", { name: "Class Builder", exact: true });
  const add = builder.getByRole("button", { name: "Add program", exact: true });
  const modal = page.getByRole("dialog", { name: "Add program", exact: true });
  const code = modal.getByRole("textbox", { name: "Program code" });
  const name = modal.getByRole("textbox", { name: "Program name" });

  await add.press("Enter");
  await expect(modal).toBeVisible();
  await expect(code).toBeFocused();
  await code.fill("bsit");
  await name.fill("Example program");
  await modal.getByRole("button", { name: "Save program" }).click();
  await expect(modal.getByRole("alert")).toHaveText("That program code already exists.");
  await expect(name).toHaveValue("Example program");
  await page.keyboard.press("Escape");
  await expect(modal).toBeHidden();
  await expect(add).toBeFocused();

  await add.press("Enter");
  await expect(code).toBeEmpty();
  await code.fill("bsdemo");
  await name.fill("Example program");
  await name.press("Enter");
  await expect(modal).toBeHidden();
  await expect(add).toBeFocused();
  await expect(builder.getByRole("combobox", { name: "Other program" })).toHaveValue("BSDEMO · Example program");
  await builder.getByRole("button", { name: "Delete program", exact: true }).click();
  await expect(builder.getByRole("combobox", { name: "Other program" })).toBeEmpty();
});

test("program setup is term-scoped and preserves section identity", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const toggle = page.getByRole("button", { name: "Class Builder", exact: true });
  await toggle.click();
  const dialog = page.getByRole("dialog", { name: "Class Builder" });
  await expect(dialog.getByRole("spinbutton", { name: "Students in BSIT 1C" })).toBeVisible();
  await expect(dialog.getByRole("spinbutton", { name: "Students in BSIT 1D" })).toHaveCount(0);
  const picker = dialog.getByRole("combobox", { name: "Other program" });
  await picker.fill("civil engineering");
  await expect(dialog.getByRole("option")).toHaveText("BSCE · BS Civil Engineering");
  await picker.press("ArrowDown");
  await picker.press("Enter");
  await expect(picker).toHaveValue("BSCE · BS Civil Engineering");
  const secondYear = dialog.getByRole("checkbox", { name: "BSCE Second year" });
  const yearPosition = await secondYear.boundingBox();
  await picker.click();
  await expect(dialog.getByRole("listbox", { name: "Programs" })).toBeVisible();
  expect((await secondYear.boundingBox())?.y).toBe(yearPosition?.y);
  expect((await dialog.getByRole("spinbutton", { name: "Students in BSIT 1A" }).boundingBox())?.width).toBeGreaterThan(95);
  await picker.press("Escape");
  await picker.fill("no matching program");
  await expect(dialog.getByRole("status")).toHaveText("No programs match.");
  await picker.press("Escape");
  await expect(picker).toHaveValue("BSCE · BS Civil Engineering");
  await expect(secondYear).toBeChecked();
  await dialog.getByRole("button", { name: "Add BSCE Second year section" }).click();
  const first = dialog.getByRole("spinbutton", { name: "Students in BSCE 2A" });
  const second = dialog.getByRole("spinbutton", { name: "Students in BSCE 2B" });
  await expect(first).toBeEmpty();
  await first.fill("0");
  await expect(second).toBeEmpty();
  await dialog.getByRole("button", { name: "Remove BSCE Second year section" }).click();
  await expect(second).toHaveCount(0);
  await expect(dialog.getByRole("button", { name: "Save sections" })).toHaveCount(0);
  await expect(first).toHaveValue("0");
  await dialog.getByRole("searchbox", { name: "Search subjects" }).fill("GEE22");
  await page.keyboard.press("Escape");
  await expect(dialog).toHaveCount(0);
  await toggle.click();
  await choosePreviewProgram(dialog, "BSCE");
  await expect(first).toHaveValue("0");
  await dialog.getByRole("button", { name: "Close Class Builder" }).click();
  await page.getByRole("combobox", { name: "Semester" }).selectOption("2");
  await toggle.click();
  await choosePreviewProgram(dialog, "BSCE");
  await expect(dialog.getByRole("checkbox", { name: "BSCE Second year" })).not.toBeChecked();
});

test("custom subjects use a three-unit lab rule without an offering form", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Class Builder", exact: true }).click();
  const dialog = page.getByRole("dialog", { name: "Class Builder" });
  const units = dialog.getByRole("spinbutton", { name: "Units", exact: true });
  const lab = dialog.getByRole("checkbox", { name: "Has Laboratory" });
  for (const value of ["1.5", "2", "2.5", "3.5"]) {
    await units.fill(value);
    await expect(lab).toBeDisabled();
  }
  await units.fill("3");
  await lab.check();
  await units.fill("2.5");
  await expect(lab).not.toBeChecked();
  await units.fill("3");
  await lab.check();
  await dialog.getByRole("textbox", { name: "Subject name" }).fill("Applied Workshop");
  await dialog.getByRole("textbox", { name: "Subject code" }).fill("AW 101");
  await dialog.getByRole("button", { name: "Save subject" }).click();
  const customSubject = dialog.getByRole("button", { name: "Edit Applied Workshop" });
  await expect(customSubject).toContainText("Required lab");
  await expect(customSubject).toHaveCSS("background-color", "rgb(231, 239, 251)");
  const [nameField, codeField, unitsField, labField, editAction] = await Promise.all([
    dialog.getByRole("textbox", { name: "Subject name" }).boundingBox(),
    dialog.getByRole("textbox", { name: "Subject code" }).boundingBox(), units.boundingBox(), lab.boundingBox(),
    dialog.getByRole("button", { name: "Edit subject", exact: true }).boundingBox(),
  ]);
  expect(nameField?.y).toBe(codeField?.y);
  expect(unitsField?.y).toBe(codeField?.y);
  expect(labField!.y).toBeGreaterThan(unitsField!.y);
  expect(labField!.y).toBeLessThan(editAction!.y + editAction!.height);
  await expect(lab).toBeChecked();
  await expect(lab).toBeEnabled();
  await expect(dialog.getByText("Teaching ownership", { exact: true })).toHaveCount(0);
  await expect(dialog.getByRole("heading", { name: "Offerings", exact: true })).toHaveCount(0);
  await dialog.getByRole("searchbox", { name: "Search subjects" }).fill("GEC 11");
  const externalSubject = dialog.getByRole("article", { name: "Understanding the Self", exact: true });
  await expect(externalSubject.getByText("Edit", { exact: true })).toHaveCount(0);
  await expect(externalSubject.getByText("GEC 11", { exact: true })).toBeVisible();
  await externalSubject.getByText("Understanding the Self", { exact: true }).click();
  await expect(dialog.getByRole("textbox", { name: "Subject name" })).toBeFocused();
  await expect(lab).not.toBeChecked();
  await expect(lab).toBeDisabled();

  await dialog.getByRole("button", { name: "Close Class Builder" }).click();
  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  const loading = page.getByRole("region", { name: "Faculty Loading Cards", exact: true });
  await loading.getByRole("button", { name: "Alex Reyes", exact: true }).dblclick();
  await loading.getByRole("button", { name: "Subject", exact: true }).click();
  const source = loading.getByRole("combobox", { name: "Catalog source" });
  const workshop = loading.getByRole("button", { name: "Applied Workshop", exact: true });
  await source.selectOption("internal");
  await expect(workshop).toHaveCount(0);
  await source.selectOption("external");
  await expect(workshop).toHaveCSS("background-color", "rgb(231, 239, 251)");
  await workshop.dblclick();
  await loading.getByRole("textbox", { name: "Section", exact: true }).fill("BSIT 1C");
  await loading.getByRole("textbox", { name: "Lab 1 instructor" }).fill("Riley Dizon");
  await loading.getByRole("textbox", { name: "Lab 2 instructor" }).fill("Alex Reyes");
  await loading.getByRole("button", { name: "Build", exact: true }).click();
  const cards = page.getByRole("region", { name: "Loaded Faculty Cards", exact: true });
  await expect(cards.getByRole("button", { name: /Applied Workshop.*Alex Reyes.*BSIT 1C/ }).first()).toContainText("2h");
  await expect(cards.getByRole("button", { name: /Applied Workshop, Lab.*Riley Dizon/ })).toContainText("3h");
});

test("Class Builder manages section headcounts and reusable subjects for the selected term", async ({ page, isMobile }) => {
  test.skip(isMobile, "Registrar tools require a wide editor viewport.");
  await page.goto("/explore");
  await expect(page.getByRole("button", { name: "Class Builder", exact: true })).toHaveCount(0);
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const toggle = page.getByRole("button", { name: "Class Builder", exact: true });
  const builder = page.getByRole("dialog", { name: "Class Builder", exact: true });
  await toggle.click();
  await expect(builder).toHaveAccessibleDescription("First semester · 2026–2027");
  const addSection = builder.getByRole("button", { name: "Add BSIT First year section" });
  const removeSection = builder.getByRole("button", { name: "Remove BSIT First year section" });
  await addSection.click();
  await expect(builder.getByRole("spinbutton", { name: "Students in BSIT 1D" })).toBeEmpty();
  await builder.getByRole("textbox", { name: "Subject name" }).fill("Movement Skills");
  await builder.getByRole("textbox", { name: "Subject code" }).fill("PE 190");
  await builder.getByRole("spinbutton", { name: "Units", exact: true }).fill("1.5");
  await builder.getByRole("button", { name: "Save subject" }).click();
  await expect(builder.getByRole("article", { name: "Movement Skills" })).toContainText("1.5 units");
  await builder.getByRole("button", { name: "Close Class Builder" }).click();
  await expect(toggle).toBeFocused();

  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  const loading = page.getByRole("region", { name: "Faculty Loading Cards", exact: true });
  await loading.getByRole("button", { name: "Section", exact: true }).click();
  await loading.getByRole("button", { name: "BSIT 1D", exact: true }).dblclick();
  await loading.getByRole("button", { name: "Subject", exact: true }).click();
  await loading.getByRole("button", { name: "Movement Skills", exact: true }).dblclick();
  await loading.getByRole("textbox", { name: "Faculty", exact: true }).fill("Riley Dizon");
  await loading.getByRole("textbox", { name: "Venue", exact: true }).fill("Tennis Yard");
  await loading.getByRole("button", { name: "Build", exact: true }).click();
  const loaded = page.getByRole("region", { name: "Loaded Faculty Cards", exact: true });
  await expect(loaded.getByRole("button", { name: /Movement Skills.*BSIT 1D/ })).toContainText("1h 30m");

  const external = await openExternal(page, "BSIT 1D");
  await external.getByRole("region", { name: "Premade cards" }).getByRole("button", { name: /Movement Skills/ }).press("Enter");
  const grid = external.getByRole("region", { name: "Monday to Sunday timetable" });
  await grid.press("Enter");
  const booking = grid.getByRole("button", { name: /Movement Skills, Monday 7:00 AM–8:30 AM, Tennis Yard/ });
  await booking.click();
  await expect(external.getByText("BSIT 1D · —", { exact: true })).toBeVisible();
  await external.getByRole("button", { name: "Close External Schedule" }).click();

  await toggle.click();
  await builder.getByRole("spinbutton", { name: "Students in BSIT 1D" }).fill("34");
  await removeSection.click();
  const protection = builder.getByRole("alert").filter({ hasText: "BSIT 1D" });
  await expect(protection).toContainText("built card");
  await builder.getByRole("button", { name: "Close Class Builder" }).click();
  await expect(protection).toBeFocused();
  await addSection.click();
  await builder.getByRole("button", { name: "Close Class Builder" }).click();

  await openExternal(page, "BSIT 1D");
  await booking.click();
  await expect(external.getByText("BSIT 1D · 34 students", { exact: true })).toBeVisible();
  await external.getByRole("button", { name: "Close External Schedule" }).click();
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  const exams = page.getByRole("region", { name: "Assessment Card Builder", exact: true });
  const examToggle = page.getByRole("button", { name: "Assessment Card Builder", exact: true });
  if (await examToggle.getAttribute("aria-expanded") === "false") await examToggle.click();
  await exams.getByRole("button", { name: "BSIT 1D", exact: true }).dblclick();
  await exams.getByRole("button", { name: "Subject", exact: true }).click();
  await exams.getByRole("button", { name: "Movement Skills", exact: true }).dblclick();
  await exams.getByRole("combobox", { name: "Assessment Type", exact: true }).selectOption("Exam");
  const saveAssessment = exams.getByRole("button", { name: "Save assessment card" });
  await saveAssessment.click();
  await expect(page.getByRole("region", { name: "Built Assessment Card" }).getByRole("button", { name: /Movement Skills exam.*BSIT 1D/ })).toBeVisible();

  await page.getByRole("button", { name: "Class Schedule", exact: true }).click();
  await toggle.click();
  await builder.getByRole("button", { name: "Edit Movement Skills", exact: true }).click();
  await builder.getByRole("button", { name: "Delete", exact: true }).click();
  await expect(builder.getByRole("alert")).toHaveText("This subject is used by a card or booking in this term or a later term.");
  await expect(builder.getByRole("button", { name: "Edit Movement Skills", exact: true })).toBeVisible();
  await page.keyboard.press("Escape");

  await page.getByRole("combobox", { name: "Semester" }).selectOption("2");
  await toggle.click();
  await expect(builder.getByRole("spinbutton", { name: "Students in BSIT 1D" })).toHaveCount(0);
  await expect(builder.getByRole("button", { name: "Edit Movement Skills" })).toHaveCount(1);
});

test("Class Builder protects duplicate codes and keeps curriculum eligibility", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Class Builder", exact: true }).click();
  const builder = page.getByRole("dialog", { name: "Class Builder" });
  await builder.getByRole("textbox", { name: "Subject name" }).fill("Duplicate test");
  await builder.getByRole("textbox", { name: "Subject code" }).fill("pe31");
  await builder.getByRole("spinbutton", { name: "Units", exact: true }).fill("2");
  await builder.getByRole("button", { name: "Save subject" }).click();
  await expect(builder.getByRole("alert")).toHaveText(/subject code already exists/);

  await builder.getByRole("button", { name: "Edit Understanding the Self" }).click();
  await expect(builder.getByRole("textbox", { name: "Subject code" })).toHaveValue("GEC 11");
  await page.keyboard.press("Escape");

  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  const loading = page.getByRole("region", { name: "Faculty Loading Cards", exact: true });
  await loading.getByRole("button", { name: "Subject", exact: true }).click();
  const subject = loading.getByRole("button", { name: "Understanding the Self", exact: true });
  await subject.hover();
  await expect(page.getByRole("tooltip").getByText("External subject", { exact: true })).toBeVisible();
  await subject.dblclick();
  await loading.getByRole("button", { name: "Section", exact: true }).click();
  await expect(loading.getByRole("article")).toHaveCount(3);
  await expect(loading.getByRole("button", { name: "BSIT 1C", exact: true })).toBeVisible();
});

test("Class Builder lists documented courses and deletes unused custom subjects from the selected term", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const toggle = page.getByRole("button", { name: "Class Builder", exact: true });
  const builder = page.getByRole("dialog", { name: "Class Builder", exact: true });
  const search = builder.getByRole("searchbox", { name: "Search subjects" });
  const name = builder.getByRole("textbox", { name: "Subject name" });
  const semester = page.getByRole("combobox", { name: "Semester" });
  await toggle.click();
  await search.fill("GEC 11");
  await expect(builder.getByRole("button", { name: "Edit Understanding the Self", exact: true })).toBeVisible();
  for (const missingCode of ["ITCC43", "IT 111", "add101", "IT Elective 1"]) {
    await search.fill(missingCode);
    await expect(builder.getByText("No subjects match your search.")).toBeVisible();
  }
  await search.clear();
  await name.fill("Studio Practices");
  await builder.getByRole("textbox", { name: "Subject code" }).fill("SP 10");
  await builder.getByRole("spinbutton", { name: "Units", exact: true }).fill("3");
  await builder.getByRole("checkbox", { name: "Has Laboratory" }).check();
  await builder.getByRole("button", { name: "Save subject", exact: true }).click();
  await expect(builder.getByRole("button", { name: "New subject", exact: true })).toHaveCount(0);
  await name.fill("Unsaved name");
  await builder.getByRole("button", { name: "Cancel", exact: true }).click();
  await expect(name).toBeEmpty();
  await builder.getByRole("button", { name: "Edit Studio Practices", exact: true }).click();
  await name.fill("Studio Methods");
  await builder.getByRole("button", { name: "Edit subject", exact: true }).click();
  const studio = builder.getByRole("button", { name: "Edit Studio Methods", exact: true });
  await expect(studio).toBeVisible();
  await page.keyboard.press("Escape");

  await semester.selectOption("2");
  await toggle.click();
  await studio.click();
  await builder.getByRole("button", { name: "Delete", exact: true }).click();
  await expect(studio).toHaveCount(0);
  await expect(name).toBeEmpty();
  await builder.getByRole("button", { name: "Edit Understanding the Self", exact: true }).click();
  await expect(builder.getByRole("button", { name: "Delete", exact: true })).toHaveCount(0);
  await page.keyboard.press("Escape");

  await semester.selectOption("3");
  await toggle.click();
  await expect(studio).toHaveCount(0);
  await page.keyboard.press("Escape");
  await semester.selectOption("1");
  await toggle.click();
  await expect(studio).toBeVisible();
});
