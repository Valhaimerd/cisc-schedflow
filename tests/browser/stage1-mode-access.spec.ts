import { type Page } from "@playwright/test";
import { expect, test } from "./workspace-test";
import type { PreviewCard, ScheduledEntry } from "../../resources/js/explore/preview-schedule";
import type { ClassCatalog } from "../../resources/js/explore/class-builder";
import { buildExamCard, openExternalAssessment } from "./exam-builder-workflow";

async function openLiveWorkspace(page: Page, schedule = { cards: [] as PreviewCard[], entries: [] as ScheduledEntry[], instructors: [] as string[] }, catalog?: Partial<ClassCatalog>,
  proposal?: { id: string; version: number }) {
  const current = { year: 2026, semester: 1 };
  const term = { ...current, id: "test-term", startsOn: "2026-08-01", endsOn: "2026-12-31", confirmed: true, closed: false, canFinalize: false };
  let registrar = false;
  let sessionExpired = false;
  const snapshot = (revision = 1) => ({
    term, revision, cards: schedule.cards, entries: schedule.entries, ...(proposal ? { proposal } : {}),
    suspensions: [], nonTeachingDates: [], locked: false, externalLocked: false,
    setup: { counts: [3, 3, 3, 3], headcounts: [], offerings: [] },
    catalog: { authoritative: true, sections: [], subjects: [], references: [], faculty: [], instructors: schedule.instructors,
      programCodes: ["BSIT"], defaults: [], offerings: [], ...catalog },
  });

  await page.route("**/explore", async (route) => {
    const response = await route.fetch();
    const body = (await response.text()).replace('"liveScheduling":false', '"liveScheduling":true');
    await route.fulfill({ response, body });
  });
  await page.route("**/schedules/terms", (route) => route.fulfill({ json: { current, terms: [term], registrar: registrar && !sessionExpired } }));
  await page.route("**/schedules/session", (route) => {
    registrar = route.request().method() === "POST";
    return route.fulfill({ json: { registrar, csrfToken: "fixture-token" } });
  });
  await page.route("**/schedules/terms/*/editor", (route) => sessionExpired
    ? route.fulfill({ status: 401, json: { message: "Sign in with the registrar account." } })
    : route.fulfill({ json: snapshot() }));
  await page.route("**/schedules/terms/*/versions", (route) => route.fulfill({ json: {
    termId: term.id, publicAvailable: true, releaseId: "guest-release", registrar: registrar && !sessionExpired,
    ...(registrar && !sessionExpired ? { editor: { revision: 1, term, ...(proposal ? { proposal } : {}) } } : {}),
  } }));
  await page.route("**/schedules/terms/*/weekly?*", (route) => route.fulfill({ json: { termId: term.id, releaseId: "guest-release", entries: [
    { id: "published-class", mode: "schedule", roomId: "g1", subject: "Published Class", label: "IT 101", section: "BSIT 1A", day: 0, start: 8, end: 9 },
  ] } }));
  await page.goto("/explore");
  await expect(page.getByRole("button", { name: "Log in", exact: true })).toBeVisible();

  return { snapshot, expireSession: () => { sessionExpired = true; } };
}

test("a standard class card starts unassigned and opens its required lab in the editor", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  const faculty = { id: "teacher", kind: "faculty" as const, name: "Fixture Instructor", programs: ["BSIT"], focus: "" };
  const subject = { id: "curriculum:it51", kind: "subject" as const, code: "IT51", name: "Computer Architecture",
    programs: ["BSIT"], units: 3, minutes: 120, labMinutes: 180, labComponentId: "curriculum:it51a" };
  const section = { id: "bsit2a", kind: "section" as const, name: "BSIT 2A", programs: ["BSIT"], year: 2,
    yearLevel: "Second year", students: null, subjectIds: [subject.id] };
  const card: PreviewCard = { id: "standard-fixture", mode: "schedule", standardTemplate: true, label: subject.code, subject: subject.name,
    subjectId: subject.id, section: section.name, sectionId: section.id, instructor: "", parts: [120], students: null,
    requiredLabComponentIds: [subject.labComponentId], components: { faculty: "", subject: subject.id, section: section.id } };
  const lab: PreviewCard = { id: "fixture-linked-lab", mode: "schedule", standardTemplate: true, label: "IT51A",
    subject: "Computer Architecture, Lab", subjectId: subject.id, componentId: subject.labComponentId, section: section.name,
    sectionId: section.id, instructor: "", parts: [180], students: null,
    components: card.components, lab: { lectureId: card.id, groupId: "fixture-linked-lab", baseSection: section.name } };
  const schedule = { cards: [card, lab], entries: [] as ScheduledEntry[], instructors: [faculty.name] };
  await openLiveWorkspace(page, schedule, { subjects: [subject], references: [subject], sections: [section], faculty: [faculty] });
  await signIn(page);
  await page.getByRole("button", { name: "Loaded Faculty Cards", exact: true }).click();
  const loaded = page.getByRole("region", { name: "Loaded Faculty Cards", exact: true });
  await expect(loaded.getByRole("button", { name: /IT51A.*BSIT 2A.*Internal.*Needs faculty/ })).toBeVisible();
  await loaded.getByRole("button", { name: /^IT51 2h Computer Architecture .*Needs faculty/ }).click();
  await loaded.getByRole("button", { name: "Edit group", exact: true }).click();
  const left = page.getByRole("region", { name: "Faculty Loading Cards", exact: true });
  await expect(left.getByRole("button", { name: "Target Lab 1 instructor" })).toBeVisible();
  await expect(left.getByRole("button", { name: "Edit", exact: true })).toBeDisabled();
  await left.getByRole("button", { name: "Faculty", exact: true }).click();
  const instructor = left.getByRole("region", { name: "Component catalog" }).getByRole("button", { name: faculty.name });
  await instructor.press("Enter");
  await expect(left.getByRole("button", { name: "Edit", exact: true })).toBeDisabled();
  await expect(left.getByText("Assign an instructor to every lab before completing the class.")).toBeVisible();
  await left.getByRole("button", { name: "Target Lab 1 instructor" }).click();
  await instructor.press("Enter");
  await expect(left.getByRole("button", { name: "Edit", exact: true })).toBeEnabled();
});

test("class card groups show sweeps during saves and removals", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.emulateMedia({ reducedMotion: "no-preference" });
  const faculty = { id: "teacher", kind: "faculty" as const, name: "Fixture Instructor", programs: ["BSIT"], focus: "" };
  const subject = { id: "curriculum:it51", kind: "subject" as const, code: "IT51", name: "Computer Architecture",
    programs: ["BSIT"], units: 3, minutes: 120, labMinutes: 180, labComponentId: "curriculum:it51a" };
  const lab = { id: subject.labComponentId, kind: "subject" as const, code: "IT51A", name: "Computer Architecture, Lab",
    programs: subject.programs, units: 0, minutes: 180, parentSubjectId: subject.id };
  const section = { id: "bsit2a", kind: "section" as const, name: "BSIT 2A", programs: ["BSIT"],
    year: 2, yearLevel: "Second year", students: null, subjectIds: [subject.id] };
  const existing: PreviewCard = { id: "existing", mode: "schedule", subject: "Existing Class", label: "IT 101",
    section: section.name, instructor: faculty.name, parts: [60], components: { subject: "existing", section: section.id, faculty: faculty.id } };
  const schedule = { cards: [existing], entries: [] as ScheduledEntry[], instructors: [faculty.name] };
  const { snapshot } = await openLiveWorkspace(page, schedule, { subjects: [subject], references: [subject, lab], sections: [section], faculty: [faculty] });
  const responses = Array.from({ length: 4 }, () => Promise.withResolvers<void>());
  const writes: PreviewCard[][] = [];
  await page.route("**/schedules/terms/*/commands", async (route) => {
    const attempt = writes.length;
    const { input } = route.request().postDataJSON() as { input: { cards: PreviewCard[] } };
    writes.push(input.cards);
    await responses[attempt].promise;
    if (attempt === 0) await route.fulfill({ status: 422, json: { message: "The class card could not be saved." } });
    else if (attempt === 2) await route.fulfill({ status: 503, json: { message: "The group could not be removed." } });
    else {
      schedule.cards = input.cards;
      await route.fulfill({ json: snapshot(attempt === 1 ? 2 : 3) });
    }
  });

  await signIn(page);
  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  const left = page.getByRole("region", { name: "Faculty Loading Cards" });
  const catalog = left.getByRole("region", { name: "Component catalog" });
  const instructor = catalog.getByRole("button", { name: faculty.name, exact: true });
  await instructor.press("Enter");
  await left.getByRole("button", { name: "Subject", exact: true }).click();
  await catalog.getByRole("button", { name: subject.name, exact: true }).press("Enter");
  await left.getByRole("textbox", { name: "Section", exact: true }).fill(section.name);
  await left.getByRole("button", { name: "Faculty", exact: true }).click();
  for (const group of [1, 2]) {
    await left.getByRole("button", { name: `Target Lab ${group} instructor` }).press("Enter");
    await instructor.press("Enter");
  }

  const build = left.getByRole("button", { name: "Build", exact: true });
  const right = page.getByRole("region", { name: "Loaded Faculty Cards" });
  const pending = right.locator(".built-card[aria-busy='true']");
  await build.click();
  await expect(build).toHaveAttribute("aria-busy", "true");
  await expect(build).toBeDisabled();
  await expect(build.locator(".card-save-spinner")).not.toHaveCSS("animation-name", "none");
  await expect(pending).toHaveCount(3);
  await expect(pending.nth(2)).toContainText("Computer Architecture, Labx");
  await expect(pending.first().locator("strong")).toHaveCSS("filter", /blur/);
  for (const tile of await pending.all()) {
    await expect(tile).toBeDisabled();
    await expect(tile).toHaveAttribute("data-pending", "save");
    await expect(tile.locator(".card-save-spinner")).toBeVisible();
  }
  await expect(right.getByRole("button", { name: /Existing Class/ })).toBeEnabled();
  await build.press("Enter");
  expect(writes).toHaveLength(1);
  responses[0].resolve();
  await expect(left.getByRole("alert")).toHaveText("The class card could not be saved.");
  await expect(pending).toHaveCount(0);
  await expect(build).toBeEnabled();

  await page.setViewportSize({ width: 1024, height: 820 });
  await page.emulateMedia({ reducedMotion: "reduce" });
  await build.click();
  await expect(pending).toHaveCount(3);
  await expect(pending.first().locator(".card-save-spinner")).toHaveCSS("animation-name", "none");
  expect(writes[1]).toEqual(writes[0]);
  responses[1].resolve();
  await expect(pending).toHaveCount(0);
  await expect(right.getByRole("button", { name: /Computer Architecture.*Unplaced/ })).toHaveCount(3);
  await expect(right.getByRole("button", { name: /Computer Architecture/, pressed: true })).toBeFocused();
  await expect(left.getByRole("alert")).toHaveCount(0);

  await page.emulateMedia({ reducedMotion: "no-preference" });
  const remove = right.getByRole("button", { name: "Remove group", exact: true });
  await remove.click();
  await expect(remove).toBeDisabled();
  await expect(remove.locator(".card-save-spinner")).toBeVisible();
  await expect(right.locator('.built-card[data-pending="remove"]')).toHaveCount(3);
  await expect(right.getByRole("button", { name: /Existing Class/ })).not.toHaveAttribute("aria-busy", "true");
  await remove.press("Enter");
  expect(writes).toHaveLength(3);
  responses[2].resolve();
  await expect(right.getByRole("alert")).toHaveText("The group could not be removed.");
  await expect(pending).toHaveCount(0);
  await expect(right.getByRole("button", { name: /Computer Architecture.*Unplaced/ })).toHaveCount(3);
  await remove.click();
  await expect(pending).toHaveCount(3);
  responses[3].resolve();
  await expect(right.getByRole("button", { name: /Computer Architecture/ })).toHaveCount(0);
  await expect(right.getByRole("button", { name: /Existing Class/ })).toBeFocused();
});

test("Reserved Schedule shows pending sweeps when saving and removing an assessment", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  const classCard: PreviewCard = { id: "source", mode: "schedule", subject: "Fixture Class", subjectId: "fixture-subject", sectionId: "bsit1a",
    label: "IT 101", section: "BSIT 1A", instructor: "Fixture Instructor", parts: [60],
    components: { subject: "fixture-subject", section: "bsit1a", faculty: "" } };
  const placement: ScheduledEntry = { ...classCard, id: "booking", cardId: classCard.id, part: 0, roomId: "g1", day: 0, start: 8, end: 9 };
  const schedule = { cards: [classCard], entries: [placement], instructors: [classCard.instructor] };
  const { snapshot } = await openLiveWorkspace(page, schedule);
  const saveResponse = Promise.withResolvers<void>();
  const removeResponse = Promise.withResolvers<void>();
  let writes = 0;
  await page.route("**/schedules/terms/*/commands", async (route) => {
    const { input } = route.request().postDataJSON() as { input: { cards: PreviewCard[] } };
    const attempt = ++writes;
    await (attempt === 1 ? saveResponse : removeResponse).promise;
    schedule.cards = input.cards;
    await route.fulfill({ json: snapshot(attempt + 1) });
  });

  await signIn(page);
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await page.getByRole("button", { name: "Assessment Card Builder", exact: true }).click();
  const maker = page.getByRole("region", { name: "Assessment Card Builder", exact: true });
  const built = page.getByRole("region", { name: "Built Assessment Card", exact: true });
  const save = maker.getByRole("button", { name: "Save assessment card", exact: true });
  await buildExamCard(maker, { subject: classCard.label, section: classCard.section });
  await expect(save).toBeDisabled();
  await expect(save.locator(".card-save-spinner")).toBeVisible();
  const tile = built.getByRole("button", { name: /Fixture Class/ });
  await expect(tile).toHaveAttribute("data-pending", "save");
  await expect(tile.locator(".card-save-spinner")).toBeVisible();
  saveResponse.resolve();
  await expect(tile).toBeEnabled();
  await expect(tile).toContainText("Unplaced");

  const remove = built.getByRole("button", { name: "Remove", exact: true });
  await remove.click();
  await expect(remove).toBeDisabled();
  await expect(remove.locator(".card-save-spinner")).toBeVisible();
  await expect(tile).toHaveAttribute("data-pending", "remove");
  await expect(tile.locator(".card-save-spinner")).toBeVisible();
  removeResponse.resolve();
  await expect(tile).toHaveCount(0);
  await expect(built.getByText("No assessment cards yet.")).toBeVisible();
  expect(writes).toBe(2);
});

test("Class Builder closes unchanged or reverted sections and shows a saving overlay for edits", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  const { snapshot } = await openLiveWorkspace(page);
  const reply = Promise.withResolvers<void>();
  const writes: unknown[] = [];
  await page.route("**/schedules/terms/*/commands", async (route) => {
    const command = route.request().postDataJSON();
    writes.push(command);
    if (command.input.headcounts.bsit1a !== 24) {
      await route.fulfill({ status: 422, json: { message: "Unexpected empty save." } });
      return;
    }
    await reply.promise;
    if (writes.length === 1) await route.fulfill({ status: 503, json: { message: "The sections could not be saved." } });
    else {
      const updated = snapshot(2);
      await route.fulfill({ json: { ...updated, setup: { ...updated.setup, ...command.input } } });
    }
  });
  await signIn(page);
  const launcher = page.getByRole("button", { name: "Class Builder", exact: true });
  const dialog = page.getByRole("dialog", { name: "Class Builder", exact: true });
  const close = dialog.getByRole("button", { name: "Close Class Builder" });
  const students = dialog.getByRole("spinbutton", { name: "Students in BSIT 1A" });
  await launcher.click();
  await page.mouse.click(5, 5);
  await expect(dialog).toBeHidden();
  expect(writes).toHaveLength(0);

  await launcher.click();
  await students.fill("24");
  await students.clear();
  await dialog.getByRole("button", { name: "Add BSIT First year section" }).click();
  await dialog.getByRole("button", { name: "Remove BSIT First year section" }).click();
  await page.keyboard.press("Escape");
  await expect(dialog).toBeHidden();
  expect(writes).toHaveLength(0);

  await launcher.click();
  await students.fill("24");
  await page.mouse.click(5, 5);
  const loading = dialog.getByRole("status").filter({ hasText: "Saving…" });
  await expect(loading).toBeVisible();
  await expect(loading.locator(".card-save-spinner")).toBeVisible();
  await expect(dialog.locator(".builder-saving-overlay")).toHaveCSS("backdrop-filter", "blur(4px)");
  const [modal, card] = await Promise.all([dialog.boundingBox(), loading.boundingBox()]);
  expect(card!.x + card!.width / 2).toBeCloseTo(modal!.x + modal!.width / 2, 0);
  expect(card!.y + card!.height / 2).toBeCloseTo(modal!.y + modal!.height / 2, 0);
  await page.mouse.click(5, 5);
  await page.keyboard.press("Escape");
  await expect(loading).toBeVisible();
  await expect.poll(() => writes.length).toBe(1);
  reply.resolve();
  await expect(dialog.getByRole("alert")).toHaveText("The sections could not be saved.");
  await expect(loading).toHaveCount(0);
  await expect(students).toHaveValue("24");
  await close.click();
  await expect(dialog).toBeHidden();
  await expect(launcher).toBeFocused();
  expect(writes).toHaveLength(2);
  expect(writes[1]).toEqual(writes[0]);
});

for (const pending of [false, true]) {
  test(pending ? "Class Schedule Builder saves the pending version on close and can retry a failed save"
    : "Schedule Builder saves multiple drags on close and lets the registrar retry a failed save", async ({ page, isMobile }) => {
    test.skip(isMobile, "Editor mode requires a wide viewport.");
    const card: PreviewCard = { id: "class", mode: "schedule", subject: "Fixture Class", label: "IT 101", section: "BSIT 1A", instructor: "Fixture Instructor", parts: [60] };
    const entry: ScheduledEntry = { ...card, id: "booking", cardId: card.id, part: 0, roomId: "g1", day: 0, start: 7, end: 8 };
    const schedule = { cards: [card], entries: [entry], instructors: [card.instructor] };
    const proposal = pending ? { id: "1e928b20-4e09-4e51-8236-37ec133b3542", version: 1 } : undefined;
    const { snapshot } = await openLiveWorkspace(page, schedule, undefined, proposal);
    const firstReply = Promise.withResolvers<void>();
    const writes: { action: string; expectedRevision: number; proposal?: { id: string; version: number }; input: { entries: ScheduledEntry[] } }[] = [];
    await page.route("**/schedules/terms/*/commands", async (route) => {
      const command = route.request().postDataJSON();
      writes.push(command);
      if (writes.length === 1) {
        await firstReply.promise;
        await route.fulfill({ status: 503, json: { message: "Unable to save right now." } });
        return;
      }
      schedule.entries = command.input.entries;
      if (proposal) proposal.version++;
      await route.fulfill({ json: snapshot(proposal ? 1 : 2) });
    });
    await signIn(page);
    const launcher = page.getByRole("button", { name: "Schedule Builder", exact: true });
    await launcher.click();
    const editor = page.getByRole("dialog", { name: "Room schedule editor" });
    const grid = editor.getByRole("region", { name: "Monday to Sunday timetable" });
    const booking = grid.getByRole("button", { name: /Fixture Class/ });
    const close = editor.getByRole("button", { name: "Close editor", exact: true });
    await booking.dragTo(grid.locator(".week-column").nth(1), { targetPosition: { x: 20, y: 1 } });
    await expect(booking).toHaveAccessibleName(/Tuesday 7:00 AM/);
    await booking.dragTo(grid.locator(".week-column").nth(0), { targetPosition: { x: 20, y: 1 } });
    await expect(booking).toHaveAccessibleName(/Monday 7:00 AM/);
    await close.click();
    await expect(editor).toBeHidden();
    expect(writes).toHaveLength(0);

    await launcher.click();
    await booking.dragTo(grid.locator(".week-column").nth(1), { targetPosition: { x: 20, y: 1 } });
    expect(writes).toHaveLength(0);
    await expect(booking).toHaveAccessibleName(/Tuesday 7:00 AM/);
    await booking.dragTo(grid.locator(".week-column").nth(2), { targetPosition: { x: 20, y: 1 } });
    await expect(booking).toHaveAccessibleName(/Wednesday 7:00 AM/);
    expect(writes).toHaveLength(0);

    await close.click();
    const loading = editor.getByRole("status").filter({ hasText: "Saving…" });
    await expect(loading).toBeVisible();
    await expect(loading.locator(".card-save-spinner")).toBeVisible();
    await page.mouse.click(5, 5);
    await expect(loading).toBeVisible();
    firstReply.resolve();
    await expect(editor.getByRole("alert")).toHaveText("Unable to save right now.");
    await expect(loading).toHaveCount(0);
    await expect(booking).toHaveAccessibleName(/Wednesday 7:00 AM/);
    expect(writes).toHaveLength(1);
    expect(writes[0]).toMatchObject({ action: "schedule", expectedRevision: 1, input: { entries: [{ id: "booking", day: 2, start: 7 }] } });
    expect(writes[0].proposal).toEqual(proposal ? { id: proposal.id, version: 1 } : undefined);
    await editor.press("Escape");
    await expect(editor).toBeHidden();
    await expect(launcher).toBeFocused();
    expect(writes).toHaveLength(2);
    expect(writes[1]).toEqual(writes[0]);
    await launcher.click();
    await expect(booking).toHaveAccessibleName(/Wednesday 7:00 AM/);
    await editor.getByRole("button", { name: "Close editor", exact: true }).click();
    expect(writes).toHaveLength(2);
  });
}

for (const pending of [false, true]) {
  test(pending ? "External Reserved Schedule closes untouched and saves a dated booking to the pending proposal"
    : "External Reserved Schedule saves the new date and lock together when closed", async ({ page, isMobile }) => {
    test.skip(isMobile, "Editor mode requires a wide viewport.");
    const card: PreviewCard = { id: "class", mode: "schedule", subject: "Fixture Class", subjectId: "fixture-subject",
      sectionId: "bsit1a", label: "IT 101", section: "BSIT 1A", instructor: "Fixture Instructor", parts: [60],
      components: { subject: "fixture-subject", section: "bsit1a", faculty: "" } };
    const quiz: PreviewCard = { ...card, id: "quiz", mode: "exam", subject: "Fixture Quiz", assessmentType: "Quiz",
      examVenue: { id: "physics-annex", name: "Physics Annex" } };
    const classEntry: ScheduledEntry = { ...card, id: "class-booking", cardId: card.id, part: 0, roomId: "g1", day: 0, start: 8, end: 9 };
    const quizEntry: ScheduledEntry = { ...quiz, id: "quiz-booking", cardId: quiz.id, part: 0, roomId: "physics-annex",
      roomLabel: "Physics Annex", source: "partner", externalStatus: "confirmed", date: "2026-11-30", day: 0, start: 10, end: 11 };
    const schedule = { cards: [card, quiz], entries: [classEntry, quizEntry], instructors: [card.instructor] };
    const proposal = pending ? { id: "c4317348-97f9-443d-90d9-433dbe687289", version: 1 } : undefined;
    const { snapshot } = await openLiveWorkspace(page, schedule, undefined, proposal);
    const reply = Promise.withResolvers<void>();
    const writes: unknown[] = [];
    await page.route("**/schedules/terms/*/commands", async (route) => {
      const command = route.request().postDataJSON();
      writes.push(command);
      await reply.promise;
      const input = pending ? command.input : command.input.changes[0].input;
      schedule.entries = input.entries;
      if (proposal) proposal.version++;
      await route.fulfill({ json: { ...snapshot(proposal ? 1 : 2), locked: !pending } });
    });

    await signIn(page);
    await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
    const clean = await openExternalAssessment(page, "BSIT 1A");
    await clean.getByRole("button", { name: "Close External Schedule" }).click();
    await expect(clean).toBeHidden();
    expect(writes).toHaveLength(0);
    const editor = await openExternalAssessment(page, "BSIT 1A");
    const grid = editor.getByRole("region", { name: "Monday to Sunday timetable" });
    const booking = grid.getByRole("button", { name: /Fixture Quiz/ });
    await booking.dragTo(grid.locator(".week-column").nth(2), { targetPosition: { x: 20, y: 1 } });
    await expect(booking).toHaveAccessibleName(/Wednesday 7:00 AM/);
    const lock = editor.getByRole("button", { name: "Schedule lock", exact: true });
    if (pending) {
      await expect(lock).toBeDisabled();
    } else {
      await lock.click();
      await expect(booking).toHaveAttribute("draggable", "false");
    }
    expect(writes).toHaveLength(0);
    await editor.getByRole("button", { name: "Close External Schedule", exact: true }).click();
    await expect(editor.getByRole("status").filter({ hasText: "Saving…" }).locator(".card-save-spinner")).toBeVisible();
    reply.resolve();
    await expect(editor).toBeHidden();
    expect(writes).toHaveLength(1);
    const entries = [{ id: "class-booking", start: 8 }, { id: "quiz-booking", date: "2026-12-02", start: 7, roomId: "physics-annex" }];
    if (proposal) {
      expect(writes[0]).toMatchObject({ action: "schedule", expectedRevision: 1, proposal: { id: proposal.id, version: 1 }, input: { entries } });
      const reopened = await openExternalAssessment(page, "BSIT 1A");
      await expect(reopened.getByRole("region", { name: "Monday to Sunday timetable" })
        .getByRole("button", { name: /Fixture Quiz/ })).toHaveAccessibleName(/Wednesday 7:00 AM/);
      await reopened.getByRole("button", { name: "Close External Schedule" }).click();
      expect(writes).toHaveLength(1);
    } else {
      expect(writes[0]).toMatchObject({ action: "schedule-builder", expectedRevision: 1, input: { changes: [
        { action: "schedule", input: { entries } },
        { action: "lock", input: { locked: true } },
      ] } });
    }
  });
}

async function signIn(page: Page) {
  await page.getByRole("button", { name: "Log in", exact: true }).click();
  const dialog = page.getByRole("dialog", { name: "Log in", exact: true });
  const email = dialog.getByLabel("Email", { exact: true });
  await expect(email).toBeFocused();
  await email.fill("registrar1@cisc.schedflow");
  await dialog.getByLabel("Password", { exact: true }).fill("fixture-password");
  const request = page.waitForRequest((request) => request.method() === "POST" && request.url().endsWith("/schedules/session"));
  await dialog.getByRole("button", { name: "Log in", exact: true }).click();
  expect((await request).postDataJSON()).toMatchObject({ email: "registrar1@cisc.schedflow" });
}

test("the registrar can identify an existing assessment whose class was previously deleted", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  const quiz: PreviewCard = { id: "orphan", mode: "exam", subject: "Research Methods quiz", assessmentType: "Quiz",
    subjectId: "curriculum:it95", label: "IT 95", sectionId: "bsit3a", section: "BSIT 3A", instructor: "Fixture Instructor", parts: [60] };
  const entry: ScheduledEntry = { ...quiz, id: "quiz-booking", cardId: quiz.id, part: 0, roomId: "g1", day: 2,
    date: "2026-12-02", start: 10, end: 11 };
  await openLiveWorkspace(page, { cards: [quiz], entries: [entry], instructors: [quiz.instructor] });
  await signIn(page);
  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await page.getByRole("button", { name: "Built Assessment Card", exact: true }).click();
  const built = page.getByRole("region", { name: "Built Assessment Card" });
  await built.getByRole("button", { name: /Research Methods quiz.*Placed/ }).click();
  await expect(built.getByText("This assessment needs a matching placed class.", { exact: false })).toBeVisible();
  await expect(built.getByRole("button", { name: "Remove", exact: true })).toBeDisabled();
  await expect(built.getByRole("button", { name: "Locate", exact: true })).toBeEnabled();
});

for (const reserved of [false, true]) {
  test(`A refreshed pending proposal protects an open ${reserved ? "assessment" : "class group"} form`, async ({ page, isMobile }) => {
    test.skip(isMobile, "Editor mode requires a wide viewport.");
    const faculty = { id: "teacher", kind: "faculty" as const, name: "Fixture Instructor", programs: ["BSIT"], focus: "" };
    const subject = { id: "curriculum:it51", kind: "subject" as const, code: "IT51", name: "Computer Architecture",
      programs: ["BSIT"], units: 3, minutes: 120, labMinutes: 180, labComponentId: "curriculum:it51a" };
    const section = { id: "bsit2a", kind: "section" as const, name: "BSIT 2A", programs: ["BSIT"], year: 2,
      yearLevel: "Second year", students: null, subjectIds: [subject.id] };
    const lecture: PreviewCard = { id: "lecture", mode: "schedule", label: subject.code, subject: subject.name,
      subjectId: subject.id, section: section.name, sectionId: section.id, instructor: faculty.name, parts: [120],
      requiredLabComponentIds: [subject.labComponentId], components: { faculty: faculty.id, subject: subject.id, section: section.id } };
    const lab: PreviewCard = { ...lecture, id: "lab", label: "IT51A", subject: "Computer Architecture, Lab", parts: [180],
      componentId: subject.labComponentId, lab: { lectureId: lecture.id, groupId: "lab", baseSection: section.name } };
    const quiz: PreviewCard = { ...lecture, id: "quiz", mode: "exam", subject: "Computer Architecture quiz",
      examSubject: subject.name, assessmentType: "Quiz", parts: [60] };
    const classBooking: ScheduledEntry = { ...lecture, id: "class-booking", cardId: lecture.id, part: 0, roomId: "g1", day: 0, start: 8, end: 10 };
    const schedule = { cards: reserved ? [lecture, quiz] : [lecture, lab], entries: reserved ? [classBooking] : [], instructors: [faculty.name] };
    const proposal = { id: "card-proposal", version: 1 };
    const { snapshot } = await openLiveWorkspace(page, schedule, { subjects: [subject], references: [subject], sections: [section], faculty: [faculty] }, proposal);
    const writes: unknown[] = [];
    await page.route("**/schedules/terms/*/commands", route => {
      writes.push(route.request().postDataJSON());
      return route.fulfill({ json: snapshot() });
    });
    await signIn(page);
    if (reserved) await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
    const builtName = reserved ? "Built Assessment Card" : "Loaded Faculty Cards";
    await page.getByRole("button", { name: builtName, exact: true }).click();
    const built = page.getByRole("region", { name: builtName, exact: true });
    await built.getByRole("button", { name: reserved ? /Computer Architecture quiz/ : /^IT51 2h/ }).click();
    await built.getByRole("button", { name: reserved ? "Edit" : "Edit group", exact: true }).click();
    const builder = page.getByRole("region", { name: reserved ? "Assessment Card Builder" : "Faculty Loading Cards", exact: true });
    const save = builder.getByRole("button", { name: reserved ? "Save assessment card" : "Edit", exact: true });
    const venue = builder.getByRole("textbox", { name: "Venue", exact: true });
    await venue.fill("Science Annex");
    await expect(save).toBeEnabled();

    schedule.cards = reserved
      ? [lecture, { ...quiz, subject: "Computer Architecture revised quiz" }]
      : [lecture, { ...lab, label: "IT51A-UPDATED" }];
    proposal.version++;
    await page.clock.setFixedTime(Date.now() + 61_000);
    await page.evaluate(() => window.dispatchEvent(new Event("focus")));
    await expect(built.getByRole("button", { name: reserved ? /Computer Architecture revised quiz/ : /IT51A-UPDATED/ })).toBeVisible();
    await expect(builder.getByRole("alert")).toHaveText(reserved
      ? "This assessment changed while you were editing. Reopen it to use the latest details."
      : "This class group changed while you were editing. Reopen it to use the latest details.");
    await expect(venue).toHaveValue("Science Annex");
    await expect(save).toBeDisabled();
    expect(writes).toHaveLength(0);

    await built.getByRole("button", { name: reserved ? "Edit" : "Edit group", exact: true }).click();
    await expect(venue).toHaveValue("");
    await venue.fill("Science Annex");
    await expect(save).toBeEnabled();
  });
}

test("Class Builder writes section edits to the pending version and reopens the catalog", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  const { snapshot } = await openLiveWorkspace(page);
  const proposal = { id: "catalog-proposal", version: 1 };
  const writes: { proposal: typeof proposal; expectedRevision: number; action: string }[] = [];
  const before = {
    ...snapshot(),
    setup: { ...snapshot().setup, programs: [{ code: "BSA", name: "BS Agriculture", years: [1, 1, 0, 0], enabledYears: [1, 2] }] },
  };
  let candidate = before;
  await page.route("**/schedules/terms/*/editor", route => route.fulfill({ json: { ...candidate, proposal } }));
  await page.route("**/schedules/terms/*/versions", route => route.fulfill({ json: {
    termId: before.term.id, publicAvailable: true, releaseId: "guest-release", registrar: true, editor: { term: before.term, revision: 1, proposal },
  } }));
  await page.route("**/schedules/terms/*/commands", route => {
    const command = route.request().postDataJSON();
    writes.push(command);
    candidate = {
      ...candidate, setup: command.input,
      catalog: { ...candidate.catalog, sections: [{
        id: "bsa1b", name: "BSA 1B", kind: "section", programs: ["BSA"], year: 1,
        yearLevel: "First year", students: command.input.headcounts.bsa1b, subjectIds: [],
      }] },
    };
    proposal.version++;
    return route.fulfill({ json: { ...candidate, proposal } });
  });

  await signIn(page);
  await page.getByRole("button", { name: "Class Builder", exact: true }).click();
  const dialog = page.getByRole("dialog", { name: "Class Builder", exact: true });
  await dialog.getByRole("combobox", { name: "Other program" }).click();
  await dialog.getByRole("option", { name: "BSA · BS Agriculture", exact: true }).click();
  await dialog.getByRole("button", { name: "Add BSA First year section" }).click();
  const students = dialog.getByRole("spinbutton", { name: "Students in BSA 1B" });
  await expect(students).toHaveValue("");
  await students.fill("0");
  await dialog.getByRole("button", { name: "Close Class Builder" }).click();
  await expect(dialog).toBeHidden();
  expect(writes).toHaveLength(1);
  expect(writes[0]).toMatchObject({ action: "sections", expectedRevision: 1, proposal: { id: proposal.id, version: 1 } });

  await page.getByRole("button", { name: "Faculty Loading Cards", exact: true }).click();
  const faculty = page.getByRole("region", { name: "Faculty Loading Cards" });
  await faculty.getByRole("button", { name: "Section", exact: true }).click();
  await expect(faculty.getByRole("button", { name: /BSA 1B/ })).toBeVisible();
});

test("public timetable is available without a workspace mode switch", async ({ page }) => {
  await openLiveWorkspace(page);
  await page.getByRole("button", { name: "CISC Room 3", exact: true }).click();
  await expect(page.getByRole("complementary", { name: "Weekly schedule" }).getByRole("button", { name: /Published Class/ })).toBeVisible();
  await expect(page.getByRole("switch", { name: "View Mode / Editor Mode" })).toHaveCount(0);
  await expect(page.getByRole("button", { name: "Schedule Builder" })).toHaveCount(0);
  await expect(page.getByRole("button", { name: "Publish", exact: true })).toHaveCount(0);
});

test.describe("registrar mode after a refresh", () => {
  // Navigation must reach the live-workspace fixture on every reload.
  test.use({ serviceWorkers: "block" });

  test("refresh restores the registrar’s chosen mode only while the session is valid", async ({ page, isMobile }) => {
    test.skip(isMobile, "Editor mode requires a wide viewport.");
    const workspace = await openLiveWorkspace(page);
    const mode = page.getByRole("switch", { name: "View Mode / Editor Mode" });
    const builder = page.getByRole("button", { name: "Schedule Builder", exact: true });
    const cardBuilder = page.getByRole("button", { name: "Class Builder", exact: true });
    const publish = page.getByRole("button", { name: "Publish", exact: true });
    let draftReads = 0;
    page.on("request", request => { if (request.url().endsWith("/editor")) draftReads++; });

    await signIn(page);
    await expect(builder).toBeEnabled();
    await page.reload();
    await expect(mode).toBeChecked();
    await expect(builder).toBeEnabled();
    await expect(cardBuilder).toBeEnabled();
    await expect(publish).toBeEnabled();

    await mode.click();
    await expect(mode).not.toBeChecked();
    let previousReads = draftReads;
    await page.reload();
    await expect(mode).toBeEnabled();
    await expect(mode).not.toBeChecked();
    await expect(builder).toHaveCount(0);
    expect(draftReads).toBe(previousReads);

    await mode.click();
    await expect(builder).toBeEnabled();
    workspace.expireSession();
    previousReads = draftReads;
    await page.reload();
    await expect(page.getByRole("button", { name: "Import / Export", exact: true })).toBeEnabled();
    await expect(mode).toHaveCount(0);
    await expect(builder).toHaveCount(0);
    expect(draftReads).toBe(previousReads);
  });
});

test("the registrar reviews the saved revision before publishing or clearing edits", async ({ page, isMobile }) => {
  test.skip(isMobile);
  const { snapshot } = await openLiveWorkspace(page);
  let revision = 4;
  const writes: unknown[] = [];
  const initialReview = Promise.withResolvers<void>();
  const before = { id: "class", mode: "schedule", section: "BSIT 3A", subject: "Research Methods", label: "IT 95",
    roomId: "g1", roomLabel: "CISC Room 3", day: 0, start: 10, end: 13 };
  const after = { ...before, start: 11, end: 14 };
  await page.route("**/schedules/terms/*/release", async (route) => {
    if (route.request().method() === "GET") {
      await initialReview.promise;
      return route.fulfill({ json: {
        revision, published: { id: "release-3", revision: 3 }, changes: [{ before, after }], canClearEdits: true,
        hasScheduleEdits: true, unplacedCards: 0, blockers: [], entries: [after], termId: "test-term",
      } });
    }
    writes.push(route.request().postDataJSON());
    if (revision === 4) {
      revision++;
      return route.fulfill({ status: 409, json: { message: "This term changed after review." } });
    }
    return route.fulfill({ status: 201, json: { termId: "test-term", revision, releaseId: "release-5", created: true } });
  });
  await page.route("**/schedules/terms/*/commands", async (route) => {
    writes.push(route.request().postDataJSON());
    return route.fulfill({ json: snapshot(revision) });
  });
  await signIn(page);
  const publish = page.getByRole("button", { name: "Publish", exact: true });
  const review = page.getByRole("dialog", { name: "Review and publish" });
  const clear = page.getByRole("dialog", { name: "Clear unpublished edits?" });
  await publish.click();
  const loading = review.getByText("Loading the schedule review…", { exact: true });
  await expect(loading).toBeVisible();
  await page.mouse.click(5, 5);
  await expect(loading).toBeVisible();
  initialReview.resolve();
  await expect(review.getByText("Ready to publish", { exact: true })).toBeVisible();
  await page.mouse.click(5, 5);
  await expect(review).toBeHidden();
  await expect(publish).toBeFocused();
  await publish.click();
  await expect(review.getByText("Ready to publish", { exact: true })).toBeVisible();
  await expect(review.getByText("Currently public", { exact: true })).toBeVisible();
  await expect(review.getByText("After publishing", { exact: true })).toBeVisible();
  await expect(review.getByText(/10:00 AM.*1:00 PM/)).toBeVisible();
  await expect(review.getByText(/11:00 AM.*2:00 PM/)).toBeVisible();
  await review.getByRole("button", { name: "Clear edits", exact: true }).click();
  await expect(clear.getByText(/guest timetable stays the same/i)).toBeVisible();
  await expect(clear.getByRole("button", { name: "Confirm clear edits" })).toBeVisible();
  await page.mouse.click(5, 5);
  await expect(clear).toBeHidden();
  await expect(publish).toBeFocused();
  await publish.click();
  await review.getByRole("button", { name: "Clear edits", exact: true }).click();
  await clear.getByRole("button", { name: "Cancel", exact: true }).click();
  expect(writes).toHaveLength(0);
  await expect(review.getByRole("button", { name: "Confirm publish" })).toBeVisible();
  await review.getByRole("button", { name: "Confirm publish" }).click();
  await expect(review.getByRole("alert")).toContainText("This term changed after review.");
  await expect(review.getByText(/Draft revision 5/)).toBeVisible();
  await expect(review.getByText("Review updated", { exact: true })).toBeVisible();
  expect(writes).toHaveLength(1);
  await review.getByRole("button", { name: "Confirm publish" }).click();
  await expect(review).toBeHidden();
  await expect(page.getByText(/Published revision \d+/)).toHaveCount(0);
  await publish.click();
  await review.getByRole("button", { name: "Clear edits", exact: true }).click();
  await clear.getByRole("button", { name: "Confirm clear edits" }).click();
  await expect(clear).toBeHidden();
  expect(writes).toEqual([
    { expectedRevision: 4 }, { expectedRevision: 5 },
    { action: "clear-unpublished", expectedRevision: 5, input: { publishedReleaseId: "release-3" } },
  ]);
});

test("publish review explains server blockers, public removals, and private-only edits", async ({ page, isMobile }) => {
  test.skip(isMobile, "Publishing requires the registrar editor.");
  await page.setViewportSize({ width: 940, height: 768 });
  await page.emulateMedia({ colorScheme: "dark" });
  await openLiveWorkspace(page);
  const added = { id: "lecture", mode: "schedule", label: "IT51", subject: "Computer Architecture", section: "BSIT 2A",
    roomId: "g1", roomLabel: "CISC Room 3", day: 0, start: 8, end: 10 };
  const removed = { ...added, id: "old-class", label: "IT 95", subject: "Research Methods for IT" };
  const removedQuiz = { ...removed, id: "old-quiz", mode: "exam", subject: "Research Methods for IT quiz", date: "2026-12-02" };
  const changes = [{ before: null, after: added }, { before: removed, after: null }, { before: removedQuiz, after: null }];
  const blocker = "Place all parts of Computer Architecture for BSIT 2A, including any required labs.";
  const firstReview = Promise.withResolvers<void>();
  const blockedReview = Promise.withResolvers<void>();
  let reads = 0;
  let writes = 0;
  await page.route("**/schedules/terms/*/release", async (route) => {
    if (route.request().method() === "POST") {
      writes++;
      return route.fulfill({ status: 422, json: { message: blocker } });
    }
    reads++;
    if (reads === 1) await firstReview.promise;
    if (reads === 2) await blockedReview.promise;
    return route.fulfill({ json: {
      revision: 2, published: { id: "guest-release", revision: 1 },
      changes: reads >= 3 ? [] : changes, blockers: reads === 2 ? [blocker] : [],
      hasScheduleEdits: true, canClearEdits: true, unplacedCards: 1,
    } });
  });
  await signIn(page);
  const opener = page.getByRole("button", { name: "Publish", exact: true });
  await opener.click();
  const dialog = page.getByRole("dialog", { name: "Review and publish" });
  const publish = dialog.getByRole("button", { name: "Confirm publish" });
  await expect(dialog.getByText("Loading the schedule review…")).toBeVisible();
  await expect(publish).toBeDisabled();
  firstReview.resolve();
  await expect(dialog.getByText("1 added · 2 removed", { exact: true })).toBeVisible();
  const classRows = dialog.getByRole("list").filter({ hasText: "Computer Architecture" }).getByRole("listitem");
  await expect(classRows.first()).toContainText("Removed");
  await expect(dialog.getByText("December 2, 2026", { exact: false })).toBeVisible();
  await expect(dialog.getByText("Stays private", { exact: true })).toBeVisible();
  await publish.click();
  await expect(publish).toBeDisabled();
  blockedReview.resolve();
  await expect(dialog.getByText("Publishing blocked", { exact: true })).toBeVisible();
  await expect(dialog).toHaveCSS("background-color", "rgb(36, 37, 38)");
  await expect(dialog.getByRole("status").filter({ hasText: "Publishing blocked" })).toHaveCSS("background-color", "rgb(77, 48, 41)");
  await expect(dialog.getByText(blocker, { exact: true })).toBeVisible();
  await expect(publish).toBeDisabled();
  expect(writes).toBe(1);

  await page.keyboard.press("Escape");
  await expect(opener).toBeFocused();
  await opener.click();
  await expect(dialog.getByText("No guest timetable changes", { exact: true })).toBeVisible();
  await expect(dialog.getByText("Stays private", { exact: true })).toBeVisible();
  await expect(publish).toBeEnabled();
  expect(writes).toBe(1);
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
  await page.clock.fastForward(60_001);
  await expect(modeSwitch).toHaveCount(0);
  await expect(builder).toHaveCount(0);
});
