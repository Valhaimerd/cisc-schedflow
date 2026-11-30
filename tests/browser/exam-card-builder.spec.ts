import { expect, test } from "./workspace-test";
import { buildExamCard, openAssessmentVenue, openExternalAssessment } from "./exam-builder-workflow";
import { openExternal } from "./external-card-helpers";

test("assemble a partner subject in a CISC room and choose a CISC proctor", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Assessment Card Builder", exact: true }).click({ timeout: 4000 });
  const builder = page.getByRole("region", { name: "Assessment Card Builder" });
  const duration = builder.getByRole("combobox", { name: "Duration", exact: true });
  await expect(duration.getByRole("option")).toHaveText(["1:00", "1:30", "2:00", "2:30", "3:00"]);
  const venue = builder.getByRole("textbox", { name: "Venue", exact: true });
  await expect(venue).toBeEditable();
  await expect(builder.getByRole("checkbox", { name: "Record confirmed external time" })).toHaveCount(0);
  const venueSlot = await builder.getByRole("group", { name: "Venue component" }).boundingBox();
  const durationSlot = await duration.locator("..").boundingBox();
  expect(venueSlot).not.toBeNull();
  expect(durationSlot).not.toBeNull();
  expect(durationSlot!.y).toBe(venueSlot!.y);
  expect(durationSlot!.width).toBeCloseTo(venueSlot!.width, 0);
  expect(durationSlot!.x).toBeGreaterThan(venueSlot!.x);
  await expect(builder.getByRole("button", { name: "Venue", exact: true })).toHaveCount(0);
  await expect(venue).toHaveAttribute("placeholder", "Internal by Default");
  await expect(builder.getByRole("button", { name: "Internal", exact: true })).toHaveCount(0);
  await expect(venue).toBeEmpty();
  await builder.getByRole("button", { name: "Section", exact: true }).click();
  await expect(builder.getByRole("button", { name: /^(Exam|Practical|Quiz|Removal exam)$/ })).toHaveCount(0);
  const assessmentType = builder.getByRole("combobox", { name: "Assessment Type", exact: true });
  await expect(assessmentType.getByRole("option")).toHaveText(["Assessment Type", "Exam", "Practical", "Quiz", "Removal exam"]);
  await assessmentType.selectOption("Removal exam");
  await builder.getByRole("button", { name: "BSACCY 1A", exact: true }).dblclick();
  await builder.getByRole("button", { name: "Subject", exact: true }).click();
  await builder.getByRole("button", { name: "Business Logic", exact: true }).dblclick();
  await builder.getByRole("button", { name: "Proctor", exact: true }).click();
  for (const name of ["Alex Reyes", "Jamie Lim", "Morgan Cruz", "Sam Flores"])
    await expect(builder.getByRole("button", { name, exact: true })).toBeVisible();
  await expect(builder.getByRole("button", { name: "Avery Santos", exact: true })).toHaveCount(0);
  await builder.getByRole("button", { name: "Jamie Lim", exact: true }).dblclick();
  await expect(builder.getByRole("textbox", { name: "Proctor", exact: true })).toHaveCount(0);
  await duration.selectOption("90");
  await builder.getByRole("button", { name: "Save assessment card" }).click();
  const plans = page.getByRole("region", { name: "Built Assessment Card" });
  const exam = plans.getByRole("button", { name: /Business Logic removal exam/ });
  await expect(exam).toContainText("Jamie Lim");
  await expect(exam).toContainText("1h 30m");
  const editor = await openAssessmentVenue(page, "CISC Room 1");
  const grid = editor.getByRole("region", { name: "Monday to Sunday timetable" });
  await editor.getByRole("button", { name: /Business Logic removal exam.*BSACCY 1A/ }).dragTo(grid.locator(".week-column").nth(3), { targetPosition: { x: 20, y: 1 } });
  await grid.getByRole("button", { name: /Business Logic removal exam.*Thursday 7:00 AM/ }).click();
  await expect(editor.getByRole("combobox", { name: "Proctor", exact: true })).toHaveValue("Jamie Lim");
});

test("a typed off-site venue routes a partner assessment to External Schedule", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Assessment Card Builder", exact: true }).click({ timeout: 4000 });
  const builder = page.getByRole("region", { name: "Assessment Card Builder" });
  await builder.getByRole("combobox", { name: "Assessment Type", exact: true }).selectOption("Quiz");
  const section = builder.getByRole("textbox", { name: "Section", exact: true });
  await section.fill("BSACCY 1A");
  const subject = builder.getByRole("textbox", { name: "Subject", exact: true });
  await subject.fill("GEE 22");
  const venue = builder.getByLabel("Venue", { exact: true });
  await venue.fill("Physics Annex");
  await expect(builder.getByRole("group", { name: "Venue component" }).getByText("External", { exact: true })).toBeVisible();
  const proctor = builder.getByLabel("Proctor", { exact: true });
  await proctor.fill("Taylor Aquino");
  const save = builder.getByRole("button", { name: "Save assessment card", exact: true });
  await expect(save).toBeEnabled({ timeout: 4000 });
  await save.click();
  const plan = page.getByRole("region", { name: "Built Assessment Card" });
  const exam = plan.getByRole("button", { name: /Business Logic quiz/ });
  await expect(exam).toContainText("Taylor Aquino");
  const editor = await openExternalAssessment(page, "BSACCY 1A");
  const grid = editor.getByRole("region", { name: "Monday to Sunday timetable" });
  await editor.getByRole("button", { name: /Business Logic quiz.*BSACCY 1A/ }).dragTo(grid.locator(".week-column").first(), { targetPosition: { x: 20, y: 1 } });
  await grid.getByRole("button", { name: /Business Logic quiz.*Physics Annex/ }).click();
  const details = editor.getByRole("region", { name: "Booking details" });
  await expect(details).toContainText("Taylor Aquino");
  await details.getByRole("button", { name: "Unplace booking" }).click();
  await editor.getByRole("button", { name: "Close External Schedule" }).click();
  await plan.getByRole("button", { name: "Edit", exact: true }).click();
  await expect(venue).toHaveValue("Physics Annex");
  await venue.clear();
  await proctor.clear();
  await save.click();

  await openExternal(page);
  const resources = editor.getByRole("complementary", { name: "Assessment sections" });
  await expect(resources.getByRole("button", { name: "BSACCY 1A", exact: true })).toHaveCount(0);
  await expect(resources.getByRole("button", { name: "BSCE 2A", exact: true })).toBeVisible();
  await editor.getByRole("button", { name: "Close External Schedule" }).click();
  const internal = await openAssessmentVenue(page, "CISC Room 2");
  await expect(internal.getByRole("button", { name: /Business Logic quiz.*BSACCY 1A/ })).toBeVisible();
});

test("typed assessment input accepts only placed pairs and blocks duplicate types", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Assessment Card Builder", exact: true }).click();
  const builder = page.getByRole("region", { name: "Assessment Card Builder" });
  const save = builder.getByRole("button", { name: "Save assessment card" });
  const type = builder.getByRole("combobox", { name: "Assessment Type", exact: true });
  const section = builder.getByRole("textbox", { name: "Section", exact: true });
  const subject = builder.getByRole("textbox", { name: "Subject", exact: true });

  await type.selectOption("Exam");
  await section.fill("BSIT 2B");
  await expect(builder.getByRole("alert")).toContainText("Choose a section with a placed class");
  await section.fill("bsit  1a");
  await subject.fill("ITCC 41");
  await expect(builder.getByRole("alert")).toContainText("for the selected section");
  await expect(save).toBeDisabled();
  await subject.fill("ITCC43");
  await expect(builder.getByRole("alert")).toHaveText("This card already exists");
  await expect(save).toBeDisabled();

  await type.selectOption("Quiz");
  await expect(save).toBeEnabled();
  await save.click();
  const plan = page.getByRole("region", { name: "Built Assessment Card" });
  await expect(plan.getByRole("button", { name: /ITCC43.*Introduction to Computing quiz.*BSIT 1A.*Unplaced/ })).toBeVisible();
  await plan.getByRole("button", { name: "Edit", exact: true }).click();
  await builder.getByRole("button", { name: "Remove Introduction to Computing", exact: true }).click();
  await expect(subject).toBeFocused();
  await subject.fill("ITCC43");
  await save.click();
  await expect(plan.getByRole("button", { name: /Introduction to Computing quiz.*BSIT 1A/ })).toHaveCount(1);
});

test("a placed partner lab is available once and only for a Practical", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Assessment Card Builder", exact: true }).click();
  const builder = page.getByRole("region", { name: "Assessment Card Builder" });
  await builder.getByRole("button", { name: "BSACCY 1A", exact: true }).press("Enter");
  await builder.getByRole("button", { name: "Subject", exact: true }).click();
  const lab = builder.getByRole("button", { name: "Business Logic, Lab", exact: true });
  await expect(lab).toHaveCount(0);
  await builder.getByRole("combobox", { name: "Assessment Type", exact: true }).selectOption("Practical");
  await expect(lab).toHaveCount(1);
  await lab.press("Enter");
  const save = builder.getByRole("button", { name: "Save assessment card" });
  await expect(save).toBeEnabled();
  await save.click();
  await expect(page.getByRole("region", { name: "Built Assessment Card" }).getByRole("button", { name: /GEE22A.*Business Logic, Lab practical.*BSACCY 1A/ })).toBeVisible();
});

test("unplacing a class removes the pair and blocks placement of an existing assessment draft", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const mode = (name: string) => page.getByRole("button", { name, exact: true });
  const builder = page.getByRole("region", { name: "Assessment Card Builder" });
  const openAssessmentBuilder = async () => {
    const button = mode("Assessment Card Builder");
    if (await button.getAttribute("aria-expanded") !== "true") await button.click();
  };
  await mode("Reserved Schedule").click();
  await openAssessmentBuilder();
  await buildExamCard(builder, { subject: "PE 31", section: "BSIT 1A", type: "Quiz", outside: true, room: "Tennis Yard" });

  await mode("Class Schedule").click();
  const classEditor = await openExternal(page, "BSIT 1A");
  const classGrid = classEditor.getByRole("region", { name: "Monday to Sunday timetable" });
  await classGrid.getByRole("button", { name: /PE 31.*Wednesday.*Tennis Yard/ }).click();
  await classEditor.getByRole("button", { name: "Unplace booking", exact: true }).click();
  await classEditor.getByRole("button", { name: "Close External Schedule" }).click();

  await mode("Reserved Schedule").click();
  await openAssessmentBuilder();
  await builder.getByRole("button", { name: "Subject", exact: true }).click();
  await expect(builder.getByRole("button", { name: /PATH-Fit I/ })).toHaveCount(0);
  const examEditor = await openExternalAssessment(page, "BSIT 1A");
  const examGrid = examEditor.getByRole("region", { name: "Monday to Sunday timetable" });
  await expect(examGrid.getByRole("button", { name: /PE 31.*practical.*Saturday/ })).toBeVisible();
  await examEditor.getByRole("region", { name: "Premade cards" }).getByRole("button", { name: /PE 31.*quiz/ }).press("Enter");
  await examGrid.press("Enter");
  await expect(examEditor.getByRole("status")).toContainText("with a placed class and an active instructor");
  await expect(examGrid.getByRole("button", { name: /PE 31.*quiz/ })).toHaveCount(0);
  await examEditor.getByRole("button", { name: "Close External Schedule" }).click();

  await mode("Class Schedule").click();
  await openExternal(page, "BSIT 1A");
  await classEditor.getByRole("region", { name: "Premade cards" }).getByRole("button", { name: /^PE 31/ }).press("Enter");
  await classGrid.press("Enter");
  await expect(classGrid.getByRole("button", { name: /PE 31.*Monday.*Tennis Yard/ })).toBeVisible();
  await classEditor.getByRole("button", { name: "Close External Schedule" }).click();

  await mode("Reserved Schedule").click();
  await openAssessmentBuilder();
  await builder.getByRole("button", { name: "Subject", exact: true }).click();
  await expect(builder.getByRole("button", { name: /PATH-Fit I/ })).toHaveCount(1);
  await openExternalAssessment(page, "BSIT 1A");
  await examEditor.getByRole("region", { name: "Premade cards" }).getByRole("button", { name: /PE 31.*quiz/ }).press("Enter");
  await examGrid.press("ArrowRight");
  await examGrid.press("Enter");
  await expect(examGrid.getByRole("button", { name: /PE 31.*quiz.*Tuesday 7:00 AM/ })).toBeVisible();
});

test("Reserved Schedule replaces legacy data with assessments for placed class pairs", async ({ page, isMobile }) => {
  test.skip(isMobile);
  await page.goto("/explore");
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await page.getByRole("switch", { name: "Editor mode" }).click();
  await page.getByRole("button", { name: "Built Assessment Card", exact: true }).click();
  const built = page.getByRole("region", { name: "Built Assessment Card" });
  await expect(built.getByRole("button", { name: /ITCC43.*Introduction to Computing exam.*BSIT 1A.*Placed/ })).toBeVisible();
  await expect(built.getByRole("button", { name: /Applied Mathematics Exam|Lab Practical/ })).toHaveCount(0);
  await expect(built.locator('.built-card[data-placement="placed"]')).toHaveCount(8);

  await page.getByRole("button", { name: "Assessment Card Builder", exact: true }).click();
  const builder = page.getByRole("region", { name: "Assessment Card Builder" });
  const list = builder.getByRole("region", { name: "Component catalog" });
  await expect(list.getByRole("button", { name: "BSIS 2A", exact: true })).toHaveCount(0);
  await expect(list.getByRole("button", { name: "BSIT 2B", exact: true })).toHaveCount(0);
  await builder.getByRole("button", { name: "Subject", exact: true }).click();
  const programming = list.getByRole("button", { name: "Computer Programming 1", exact: true });
  await expect(programming).toHaveCount(1);
  await programming.press("Enter");
  await builder.getByRole("button", { name: "Section", exact: true }).click();
  await expect(list.getByRole("button")).toHaveText([/BSIT 1B/, /BSIT 1C/]);

  await builder.getByRole("button", { name: "Clear", exact: true }).click();
  await list.getByRole("button", { name: "BSIT 1A", exact: true }).press("Enter");
  await builder.getByRole("button", { name: "Subject", exact: true }).click();
  await expect(list.getByRole("button")).toHaveText([/Introduction to Computing/, /PATH-Fit I/]);
  await page.getByRole("combobox", { name: "Semester", exact: true }).selectOption("2");
  await expect(list.getByText(/Place a class with an active instructor/)).toBeVisible();
  await expect(built.locator(".built-card")).toHaveCount(0);
});
