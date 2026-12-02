import { expect, test, type Page } from "@playwright/test";

import type { Message } from "../../resources/js/explore/tuki/use-tuki-history";
import { academicTermMenu, academicTermPicker } from "./workspace-test";

// The registrar fixture intercepts network requests, including full-page reloads.
test.use({ serviceWorkers: "block" });

const term = { id: "b916490e-7fb4-4b77-a147-16a4f24690eb", year: 2026, semester: 1, confirmed: true, closed: false, canFinalize: false, startsOn: "2026-08-01", endsOn: "2026-12-31" };
const first = "30b4107a-e1f6-4a99-aefa-f24a303783c5";

test("a request for a timetable file opens the native chooser", async ({ page }) => {
  const { chats } = await workspace(page);
  chats.get(first)!.messages[0].metadata.attachFile = true;
  await openTuki(page);
  const chooser = page.waitForEvent("filechooser");
  await page.getByRole("button", { name: "Choose a file" }).click();
  expect((await chooser).isMultiple()).toBe(true);
});

test("choosing another card grounds the next message in that card", async ({ page }) => {
  const { chats, requests } = await workspace(page);
  Object.assign(chats.get(first)!.messages[0].metadata, { view: "published", revision: 4,
    cardChoices: [{ id: "entry-one", label: "IT 95 · BSIT 3A" }] });
  await page.route("**/tuki/context?*", route => {
    expect(new URL(route.request().url()).searchParams.get("selection")).toBe("entry-one");
    return route.fulfill({ json: { revision: 4, selection: { id: "entry-one", label: "IT 95", section: "BSIT 3A" } } });
  });
  await openTuki(page);
  await page.getByRole("button", { name: "IT 95 · BSIT 3A" }).click();
  await expect(page.getByText("Selected · IT 95 · BSIT 3A")).toBeVisible();
  const composer = page.getByRole("textbox", { name: "Message Tuki" });
  await composer.fill("Who's teaching this one?");
  await composer.press("Enter");
  await expect.poll(() => requests[0]?.selection).toBe("entry-one");
});

test("the web-only registrar can chat while the file picker is unavailable", async ({ page }) => {
  const { requests } = await workspace(page, "registrar", [term], false);
  await openTuki(page);
  await expect(page.getByRole("button", { name: "Attach file" })).toHaveCount(0);
  const composer = page.getByRole("textbox", { name: "Message Tuki" });
  await composer.fill("Would Bea work here?");
  await composer.press("Enter");
  await expect.poll(() => requests[0]?.text).toBe("Would Bea work here?");
});

async function workspace(page: Page, role = "registrar", terms = [term], worker = true) {
  const chats = new Map([[first, { id: first, title: "Publication guidance", messages: [{ ordinal: 2, requestId: first, role: "assistant", content: "Publishing releases a reviewed timetable to guests.", metadata: {} }] as Message[] }]]);
  const requests: Record<string, string>[] = [];
  await page.route("**/explore", async route => {
    const response = await route.fetch();
    const body = (await response.text()).replace('"liveScheduling":false', '"liveScheduling":true').replace('"tukiEnabled":false', '"tukiEnabled":true')
      .replace('"tukiWorkerAvailable":true', '"tukiWorkerAvailable":' + worker);
    await route.fulfill({ response, body });
  });
  await page.route("**/schedules/terms", route => route.fulfill({ json: { current: term, terms, registrar: role === "registrar", faculty: role === "faculty" ? { id: "sample-faculty" } : null } }));
  await page.route("**/schedules/session", route => { role = "guest"; return route.fulfill({ json: { registrar: false, csrfToken: "new-token" } }); });
  await page.route("**/schedules/terms/*/versions", route => route.fulfill({ json: { registrar: role === "registrar", publicAvailable: true, releaseId: "fixture" } }));
  await page.route("**/schedules/terms/*/weekly?*", route => route.fulfill({ json: { termId: term.id, entries: [
    { id: "entry-one", mode: "schedule", roomId: "g1", subject: "First class", label: "IT 95", section: "BSIT 3A", day: 0, start: 8, end: 9 },
    { id: "entry-two", mode: "schedule", roomId: "g1", subject: "Second class", label: "IT 51", section: "BSIT 2A", day: 0, start: 10, end: 11 },
  ], releaseId: "fixture" } }));
  await page.route("**/schedules/terms/*/tuki/chats**", async route => {
    const request = route.request();
    const id = new URL(request.url()).pathname.split("/chats/")[1];
    if (id?.endsWith("/messages")) {
      const data = request.postDataJSON();
      requests.push(data);
      const chat = chats.get(id.split("/")[0])!;
      const replay = chat.messages.find(row => row.requestId === data.requestId && row.role === "assistant");
      if (replay) return route.fulfill({ json: { reply: replay } });
      const ordinal = (chat.messages.at(-1)?.ordinal ?? 0) + 1;
      const reply: Message = { ordinal: ordinal + 1, role: "assistant", requestId: data.requestId,
        content: "The selected class belongs to BSIT 3A. ".repeat(16).trim(),
        metadata: { source: "fixture", usage: { inputTokens: 19, outputTokens: 7, contextEstimate: 25, remainingQuota: null }, citations: ["Class card · IT 95"] } };
      chat.messages.push({ ordinal, role: "user", requestId: data.requestId, content: data.text, metadata: {} }, reply);
      return route.fulfill({ json: { reply } });
    }
    if (!id && request.method() === "GET") return route.fulfill({ json: { chats: [...chats.values()], hasMore: false } });
    if (request.method() === "POST") {
      const key = request.postDataJSON().id as string;
      if (!chats.has(key)) chats.set(key, { id: key, title: "New chat", messages: [] });
      return route.fulfill({ json: { chat: chats.get(key), messages: [], hasEarlier: false } });
    }
    const chat = chats.get(id ?? "")!;
    return route.fulfill({ json: { chat, messages: chat.messages, hasEarlier: false } });
  });
  await page.goto("/explore");
  return { chats, requests };
}

async function openTuki(page: Page) {
  const launcher = page.getByRole("button", { name: "Tuki launcher" });
  await expect(launcher).toBeVisible();
  if (await launcher.getAttribute("aria-expanded") === "false") await launcher.click();
  else await page.getByRole("button", { name: "Open Tuki chat" }).click();
}

test("minimizing Tuki reuses the first load and completed results", async ({ page }) => {
  const { chats } = await workspace(page);
  const reference = { id: first, status: "queued" } as const;
  chats.get(first)!.messages[0].metadata.intakeJob = reference;
  const reads = { list: 0, chat: 0, proposals: 0, job: 0 };
  page.on("request", request => {
    const path = new URL(request.url()).pathname;
    if (request.method() !== "GET") return;
    if (path.endsWith("/tuki/chats")) reads.list++;
    if (path.endsWith(`/tuki/chats/${first}`)) reads.chat++;
    if (path.endsWith("/tuki/proposals")) reads.proposals++;
    if (path.endsWith(`/intake-jobs/${first}`)) reads.job++;
  });
  const delay = Promise.withResolvers<void>();
  await page.route(`**/tuki/chats/${first}`, async route => {
    await delay.promise;
    await route.fallback();
  });
  await page.route("**/tuki/proposals", route => route.fulfill({ json: { pending: null, history: [] } }));
  await page.route(`**/intake-jobs/${first}`, route => route.fulfill({ json: { job: { ...reference, status: "ready" } } }));

  await expect(page.getByRole("button", { name: "Tuki launcher" })).toBeVisible();
  expect(reads).toEqual({ list: 0, chat: 0, proposals: 0, job: 0 });
  await openTuki(page);
  const panel = page.getByRole("region", { name: "Tuki chat" });
  await expect(panel.getByText("Loading conversation…")).toBeVisible();
  await expect.poll(() => reads.chat).toBe(1);
  await panel.getByRole("button", { name: "Minimize chat" }).click();
  await openTuki(page);
  delay.resolve();
  await expect(panel.getByText("File processing complete")).toBeVisible();
  await panel.getByRole("button", { name: "Minimize chat" }).click();
  await openTuki(page);
  await expect(panel.getByText("File processing complete")).toBeVisible();
  await expect(panel.getByRole("textbox", { name: "Message Tuki" })).toBeEnabled();
  expect(reads).toEqual({ list: 1, chat: 1, proposals: 1, job: 1 });
});

test("a workspace version update refreshes completed jobs in View Mode", async ({ page }) => {
  await page.clock.install();
  const { chats } = await workspace(page);
  const reference = { id: first, status: "queued" } as const;
  chats.get(first)!.messages[0].metadata.intakeJob = reference;
  let revision = 1;
  let jobReads = 0;
  await page.route("**/schedules/terms/*/versions", route => route.fulfill({ json: {
    termId: term.id, registrar: true, publicAvailable: true, releaseId: "fixture", editor: { term, revision },
  } }));
  await page.route("**/tuki/proposals", route => route.fulfill({ json: { pending: null, history: [] } }));
  await page.route(`**/intake-jobs/${first}`, route => {
    jobReads++;
    return route.fulfill({ json: { job: revision === 1 ? { ...reference, status: "ready" }
      : { ...reference, status: "stale", message: "The saved draft changed. Send the files again." } } });
  });
  await expect(page.getByRole("button", { name: "Tuki launcher" })).toBeVisible();
  const probe = page.waitForResponse("**/schedules/terms/*/versions");
  await page.clock.fastForward(61_000);
  await probe;
  await openTuki(page);
  const panel = page.getByRole("region", { name: "Tuki chat" });
  await expect(panel.getByText("File processing complete")).toBeVisible();
  await panel.getByRole("button", { name: "Minimize chat" }).click();
  revision = 2;
  const update = page.waitForResponse("**/schedules/terms/*/versions");
  await page.clock.fastForward(61_000);
  await update;
  expect(jobReads).toBe(1);
  await openTuki(page);
  await expect(panel.getByText("The saved draft changed. Send the files again.")).toBeVisible();
  expect(jobReads).toBe(2);
});

test("switching terms discards an unfinished Tuki load from the previous term", async ({ page }) => {
  const previous = { ...term, id: "previous", year: 2025, closed: true };
  await workspace(page, "registrar", [term, previous]);
  const delay = Promise.withResolvers<void>();
  await page.route(`**/terms/${term.id}/tuki/chats/${first}`, async route => {
    await delay.promise;
    await route.fallback();
  });
  await page.route("**/terms/previous/weekly?*", route => route.fulfill({ json: { termId: previous.id, entries: [], releaseId: "previous" } }));
  await page.route("**/terms/previous/tuki/chats?*", route => route.fulfill({ json: { chats: [{ id: first, title: "Previous term" }], hasMore: false } }));
  await page.route(`**/terms/previous/tuki/chats/${first}`, route => route.fulfill({ json: {
    chat: { id: first, title: "Previous term" }, hasEarlier: false,
    messages: [{ ordinal: 2, requestId: first, role: "assistant", content: "Previous term conversation.", metadata: {} }],
  } }));
  const detail = page.waitForRequest(`**/terms/${term.id}/tuki/chats/${first}`);
  await openTuki(page);
  await detail;
  const panel = page.getByRole("region", { name: "Tuki chat" });
  await panel.getByRole("button", { name: "Minimize chat" }).click();
  await academicTermPicker(page).press("Enter");
  const menu = academicTermMenu(page);
  await menu.getByRole("button", { name: "2025–2026", exact: true }).press("Enter");
  await menu.getByRole("button", { name: "First semester", exact: true }).press("Enter");
  await openTuki(page);
  await expect(panel.getByText("Previous term conversation.")).toBeVisible();
  delay.resolve();
  await expect(panel.getByText("Publishing releases a reviewed timetable to guests.")).toHaveCount(0);
});

test("Tuki opens in one click and collapses to a draggable bubble", async ({ page, isMobile }, info) => {
  if (isMobile) await page.setViewportSize({ width: 320, height: 680 });
  await workspace(page);
  const launcher = page.getByRole("button", { name: "Tuki launcher" });
  const bubble = page.getByRole("button", { name: "Open Tuki chat" });
  const panel = page.getByRole("region", { name: "Tuki chat" });
  await expect(launcher).toBeVisible();
  const anchor = (await launcher.boundingBox())!;
  expect(anchor.width).toBe(anchor.height);
  if (!isMobile) {
    await page.mouse.move(anchor.x + 20, anchor.y + 20);
    await page.mouse.down();
    await page.mouse.move(96, 210, { steps: 6 });
    await page.mouse.up();
    expect(await launcher.boundingBox()).toEqual(anchor);
    await expect(panel).toHaveCount(0);
  }
  await expect(bubble).toHaveCount(0);
  if (isMobile) await launcher.tap();
  else await launcher.press("Enter");
  await expect(launcher).toHaveAttribute("aria-expanded", "true");
  await expect(panel).toBeVisible();
  await expect(page.locator(".tuki-bubble")).toBeHidden();
  const selectedColor = await page.getByRole("button", { name: "Class Schedule", exact: true }).evaluate(el => getComputedStyle(el).backgroundColor);
  await expect(launcher).toHaveCSS("background-color", selectedColor);
  expect(await launcher.boundingBox()).toEqual(anchor);
  await page.screenshot({ path: info.outputPath("tuki-launcher.png"), scale: "css" });

  await expect(panel.getByText("Publishing releases a reviewed timetable to guests.")).toBeVisible();
  const heading = panel.getByRole("heading", { name: "Tuki", exact: true });
  const history = panel.getByRole("button", { name: "Chat history" });
  const minimize = panel.getByRole("button", { name: "Minimize chat" });
  await expect(panel.getByRole("button", { name: "Chat options" })).toHaveCount(0);
  await expect(panel.locator("header small")).toHaveCount(0);
  const historyBounds = (await history.boundingBox())!;
  expect((await minimize.boundingBox())!.x - historyBounds.x - historyBounds.width).toBe(8);
  const start = (await panel.boundingBox())!;
  const handle = (await heading.boundingBox())!;
  const map = page.locator(".floor-canvas");
  const mapView = await map.getAttribute("viewBox");
  if (isMobile) {
    expect(start.y + start.height).toBeLessThanOrEqual(anchor.y);
    await page.screenshot({ path: info.outputPath("tuki-opened.png"), scale: "css" });
    const touch = await page.context().newCDPSession(page);
    const point = { x: handle.x + 12, y: handle.y + 10 };
    await touch.send("Input.dispatchTouchEvent", { type: "touchStart", touchPoints: [point] });
    await touch.send("Input.dispatchTouchEvent", { type: "touchMove", touchPoints: [{ ...point, y: point.y + 35 }] });
    await touch.send("Input.dispatchTouchEvent", { type: "touchEnd", touchPoints: [] });
    await touch.detach();
    expect((await panel.boundingBox())!.y - start.y).toBeCloseTo(35);
  } else {
    await page.mouse.move(handle.x + 12, handle.y + 10);
    await page.mouse.down();
    await page.mouse.move(handle.x + 192, handle.y - 30, { steps: 6 });
    await page.mouse.up();
    const moved = (await panel.boundingBox())!;
    expect(moved.x - start.x).toBeCloseTo(180);
    expect(moved.y - start.y).toBeCloseTo(-40);
    await heading.press("ArrowRight");
    expect((await panel.boundingBox())!.x).toBeGreaterThan(moved.x);
  }
  await expect(map).toHaveAttribute("viewBox", mapView!);
  if (!isMobile) {
    await page.setViewportSize({ width: 940, height: 768 });
    await page.emulateMedia({ colorScheme: "dark" });
  }
  const bounds = (await panel.boundingBox())!;
  const viewport = page.viewportSize()!;
  expect(bounds.x).toBeGreaterThanOrEqual(0);
  expect(bounds.y).toBeGreaterThanOrEqual(0);
  expect(bounds.x + bounds.width).toBeLessThanOrEqual(viewport.width);
  expect(bounds.y + bounds.height).toBeLessThanOrEqual(viewport.height);
  await page.screenshot({ path: info.outputPath("tuki-panel.png"), scale: "css" });
  await minimize.click();
  await expect(bubble).toBeFocused();
  const collapsed = (await bubble.boundingBox())!;
  expect(collapsed.width).toBeGreaterThan(anchor.width);
  expect(collapsed.x).toBeCloseTo(bounds.x);
  expect(collapsed.y).toBeCloseTo(bounds.y);
  await bubble.click();
  await expect(panel).toBeVisible();
  await expect(page.locator(".tuki-bubble")).toBeHidden();
  expect(await panel.boundingBox()).toEqual(bounds);
  await panel.getByRole("heading", { name: "Tuki", exact: true }).press("Escape");
  await expect(panel).toBeHidden();
  await expect(bubble).toBeFocused();
  if (isMobile) {
    const touch = await page.context().newCDPSession(page);
    const point = { x: collapsed.x + 24, y: collapsed.y + 24 };
    await touch.send("Input.dispatchTouchEvent", { type: "touchStart", touchPoints: [point] });
    for (const dx of [12, 30, 50]) {
      await touch.send("Input.dispatchTouchEvent", { type: "touchMove", touchPoints: [{ ...point, x: point.x + dx }] });
    }
    await touch.send("Input.dispatchTouchEvent", { type: "touchEnd", touchPoints: [] });
    await touch.detach();
    await expect.poll(async () => (await bubble.boundingBox())!.x - collapsed.x).toBeCloseTo(50);
  } else {
    await page.mouse.move(collapsed.x + 25, collapsed.y + 25);
    await page.mouse.down();
    await page.mouse.move(collapsed.x + 105, collapsed.y + 55, { steps: 6 });
    await page.mouse.up();
    expect((await bubble.boundingBox())!.x - collapsed.x).toBeCloseTo(80);
    await bubble.press("ArrowUp");
    expect((await bubble.boundingBox())!.y).toBeLessThan(collapsed.y + 30);
  }
  await expect(panel).toBeHidden();
  await bubble.press("Escape");
  await expect(launcher).toBeFocused();
  await expect(launcher).toHaveAttribute("aria-expanded", "false");
});

test("Enter clears the composer and scrolls to Thinking while the reply is pending", async ({ page }) => {
  const { chats } = await workspace(page);
  chats.get(first)!.messages = Array.from({ length: 35 }, (_, i) => ({ ordinal: i + 1, requestId: first, role: "assistant", content: "Scheduling evidence " + i, metadata: {} }));
  const delay = Promise.withResolvers<void>();
  await page.route("**/tuki/chats/*/messages", async route => {
    await delay.promise;
    await route.fallback();
  });
  await openTuki(page);
  const chat = page.getByRole("region", { name: "Tuki chat" });
  const transcript = chat.getByLabel("Messages", { exact: true });
  const field = chat.getByRole("textbox", { name: "Message Tuki" });
  await transcript.evaluate(el => { el.scrollTop = 0; });
  await expect(transcript.getByText("Scheduling evidence 0", { exact: true })).toBeInViewport();
  await field.fill("What can you do?");
  await field.press("Enter");
  try {
    await expect(field).toHaveValue("", { timeout: 2000 });
    await expect(transcript.getByText("What can you do?", { exact: true })).toBeInViewport();
    await expect(transcript.getByText("Thinking…", { exact: true })).toBeInViewport();
    const activity = transcript.locator(".tuki-activity-pulse");
    await expect(activity).toHaveCSS("animation-name", "none");
    await page.emulateMedia({ reducedMotion: "no-preference" });
    await expect(activity).toHaveCSS("animation-name", "tuki-activity");
    await expect(transcript.locator("article.user")).toHaveCSS("animation-name", "tuki-message-arrive");
  } finally {
    delay.resolve();
  }
  await expect(chat.getByRole("status")).toContainText("BSIT 3A");
});

test("registrar can reopen Tuki with each chat's draft and reading position", async ({ page, isMobile }, info) => {
  if (isMobile) await page.setViewportSize({ width: 320, height: 680 });
  await workspace(page);
  const launch = page.getByRole("button", { name: "Tuki launcher" });
  const bubble = page.getByRole("button", { name: "Open Tuki chat" });
  await expect(launch).toBeVisible();
  await launch.press("Enter");
  const panel = page.getByRole("region", { name: "Tuki chat" });
  const input = panel.getByRole("textbox", { name: "Message Tuki" });
  await expect(panel.getByText("Publishing releases a reviewed timetable to guests.")).toBeVisible();
  if (!isMobile) await expect(input).toBeFocused();
  await input.fill("First draft");
  await panel.getByRole("button", { name: "Chat history" }).click();
  await panel.getByRole("button", { name: "New chat" }).click();
  await expect(input).toHaveValue("");
  await input.fill("Second draft");
  await panel.getByRole("button", { name: "Chat history" }).click();
  await panel.getByRole("button", { name: "Publication guidance" }).click();
  await expect(input).toHaveValue("First draft");
  await panel.getByRole("button", { name: "Minimize chat" }).click();
  await expect(bubble).toBeFocused();
  await bubble.press("Space");
  await expect(input).toHaveValue("First draft");
  await page.emulateMedia({ colorScheme: isMobile ? "light" : "dark" });
  await expect(input).toBeInViewport();
  await info.attach("Registrar chat", { body: await page.screenshot({ scale: "css" }), contentType: "image/png" });
  await panel.getByRole("button", { name: "Minimize chat" }).click();
  await page.getByRole("button", { name: "Registrar", exact: true }).click();
  await page.getByRole("button", { name: "Log out" }).click();
  await expect(launch).toHaveCount(0);
});

test("the transcript restores its reading position", async ({ page }) => {
  const { chats } = await workspace(page);
  const chat = chats.get(first)!;
  chat.messages = Array.from({ length: 35 }, (_, i) => ({ ordinal: i + 1, requestId: first, role: "assistant", content: "Scheduling evidence " + i, metadata: {} }));
  await openTuki(page);
  const transcript = page.getByLabel("Messages", { exact: true });
  await expect(transcript.getByText("Scheduling evidence 34", { exact: true })).toBeVisible();
  await transcript.evaluate(el => { el.scrollTop = 100; });
  await page.getByRole("button", { name: "Minimize chat" }).click();
  await openTuki(page);
  await expect.poll(() => transcript.evaluate(el => el.scrollTop)).toBe(100);
});

test("a proposal refresh during the Review request still opens the dialog", async ({ page }) => {
  await workspace(page);
  const pending = { id: first, termId: term.id, chatId: first, version: 2, status: "pending", baseRevision: 7,
    changes: [], adjustments: [], stale: false, closed: false, createdAt: "2026-11-30T03:00:00Z" };
  let version = pending.version;
  let reads = 0;
  const hold = Promise.withResolvers<void>();
  await page.route("**/tuki/proposals", async route => {
    reads += 1;
    const snapshot = { ...pending, version };
    if (reads === 2) await hold.promise;
    try {
      await route.fulfill({ json: { pending: snapshot, history: [] } });
    } catch {
      // The browser can cancel the held request when the new reply refreshes proposals.
    }
  });
  await page.route("**/tuki/chats/*/messages", route => {
    version += 1;
    return route.fulfill({ json: { reply: { ordinal: 4, requestId: route.request().postDataJSON().requestId,
      role: "assistant", content: "The updated proposal is ready.", metadata: { proposal: { id: pending.id, version } } } } });
  });
  await openTuki(page);
  const chat = page.getByRole("region", { name: "Tuki chat" });
  await chat.getByRole("button", { name: "Review", exact: true }).click();
  await expect.poll(() => reads).toBe(2);
  await chat.getByRole("textbox", { name: "Message Tuki" }).fill("Explain this card");
  await chat.getByRole("button", { name: "Send message" }).click();
  await expect.poll(() => reads).toBe(3);
  hold.resolve();
  await expect(page.getByRole("dialog", { name: "Review Tuki proposal" })).toBeVisible();
});

test("the registrar can inspect ranked section options and unconfirmed external coverage", async ({ page }, info) => {
  await workspace(page);
  const part = { cardId: "networking", part: 0, label: "IT 53", section: "BSIT 1A" };
  const fixed = { id: "pe", cardId: "pe31", part: 0, label: "PE 31", section: "BSIT 1A", roomLabel: "Tennis Yard" };
  await page.route("**/schedules/terms/*/tuki/chats/*/messages", async route => {
    const data = route.request().postDataJSON();
    expect(data.text).toBe("Suggest timetable options for BSIT 1A");
    await route.fulfill({ json: { reply: {
      ordinal: 4, requestId: data.requestId, role: "assistant", content: "Timetable options for BSIT 1A.",
      metadata: { planning: { section: "BSIT 1A", requestedParts: [part], fixed: [fixed], searchLimited: false,
        unknownExternal: [{ ...part, cardId: "other", label: "EXT 100", reason: "External timetable unavailable." }],
        options: [{ id: "first-plan", placed: 1, alreadyPlaced: 0, newlyPlaced: 1, outstanding: [],
          placements: ["IT 53 · BSIT 1A · Tuesday · 10:00 AM–12:00 PM · CISC Room 3"] },
        { id: "second-plan", placed: 0, alreadyPlaced: 0, newlyPlaced: 0, placements: [],
          outstanding: [{ ...part, reason: "No slot found." }] }] } },
    } } });
  });
  await openTuki(page);
  await page.getByRole("textbox", { name: "Message Tuki" }).fill("Suggest timetable options for BSIT 1A");
  await page.getByRole("button", { name: "Send message" }).click();
  const plans = page.getByLabel("Timetable options", { exact: true });
  await expect(plans.getByText(/Tuesday.*CISC Room 3/)).toBeVisible();
  await plans.getByText(/Option 2/).press("Enter");
  await expect(plans.getByText(/No slot found/)).toBeVisible();
  await plans.getByText(/Fixed commitments/).click();
  await expect(plans.getByText(/Tennis Yard/)).toBeVisible();
  await plans.getByText(/Unconfirmed external coverage/).click();
  await expect(plans.getByText(/External timetable unavailable/)).toBeVisible();
  await info.attach("Section options", { body: await page.screenshot({ scale: "css" }), contentType: "image/png" });
});

test("semester planning keeps a partial result until a proposal changes", async ({ page }) => {
  const { chats } = await workspace(page);
  let status = "running";
  let jobReads = 0;
  let proposalReads = 0;
  const reply = Promise.withResolvers<void>();
  const proposal = { id: first, termId: term.id, chatId: first, version: 1, status: "pending" };
  const part = { label: "IT 53A", cardId: "lab", part: 0, section: "BSIT 2A" };
  const queued = { id: first, kind: "semester", status: "queued" } as const;
  chats.get(first)!.messages.push({ ordinal: 4, requestId: first, role: "assistant",
    content: "Semester planning is queued.", metadata: { intakeJob: queued } });
  await page.route("**/tuki/proposals", route => {
    proposalReads++;
    return route.fulfill({ json: { pending: status === "stale" ? proposal : null, history: [] } });
  });
  await page.route("**/tuki/chats/*/messages", async route => {
    await reply.promise;
    status = "stale";
    await route.fulfill({ json: { reply: { ordinal: 6, requestId: route.request().postDataJSON().requestId,
      role: "assistant", content: "The proposal is ready.", metadata: { proposal: { id: proposal.id, version: proposal.version } } } } });
  });
  await page.route("**/tuki/chats/*/intake-jobs/*", route => {
    jobReads++;
    return route.fulfill({ json: { job: {
    ...queued, status, ...(status === "ready" ? { result: { section: null, fixed: [], unknownExternal: [], searchLimited: true,
      requestedParts: [part], options: [{ id: "partial", placed: 0, alreadyPlaced: 0, newlyPlaced: 0, placements: [],
        outstanding: [{ ...part, reason: "The search limit was reached." }] }] } } : {}),
    } } });
  });
  await openTuki(page);
  const chat = page.getByRole("region", { name: "Tuki chat" });
  await expect(chat.getByText("Checking timetable options…")).toBeVisible();
  status = "ready";
  await expect(chat.getByText("Semester planning complete")).toBeVisible();
  await chat.getByText(/Option 1/).click();
  await expect(chat.getByText(/IT 53A.*search limit was reached/)).toBeVisible();
  const loadedReads = jobReads;
  await chat.getByRole("button", { name: "Minimize chat" }).click();
  await openTuki(page);
  await expect(chat.getByText(/IT 53A.*search limit was reached/)).toBeVisible();
  expect(jobReads).toBe(loadedReads);

  await chat.getByRole("textbox", { name: "Message Tuki" }).fill("Stage the change");
  const sent = page.waitForRequest("**/tuki/chats/*/messages");
  await chat.getByRole("button", { name: "Send message" }).click();
  await sent;
  await chat.getByRole("button", { name: "Minimize chat" }).click();
  reply.resolve();
  await expect.poll(() => proposalReads).toBe(2);
  expect(jobReads).toBe(loadedReads);

  await openTuki(page);
  await expect(chat.getByText("The proposal is ready.", { exact: true })).toBeVisible();
  await expect(chat.getByText(/Ask for a new semester plan/)).toBeVisible();
  await expect(chat.getByText(/Option 1/)).toHaveCount(0);
  expect(jobReads).toBe(loadedReads + 1);
});

test("attachments stay in their own chat and a failed send preserves the file and retry identity", async ({ page, isMobile }, info) => {
  if (isMobile) await page.setViewportSize({ width: 320, height: 680 });
  const { requests } = await workspace(page);
  const note = { id: "2211507a-e1f6-4a99-aefa-f24a303783c5", name: "Registrar timetable draft and discussion notes.txt", type: "text/plain", size: 35 };
  const csv = { id: "3311507a-e1f6-4a99-aefa-f24a303783c5", name: "schedule.csv", type: "text/csv", size: 29 };
  let staged: (typeof note)[] = [];
  let sentText = "";
  let sendAttempts = 0;
  let savedRequestId = "";
  await page.route(`**/chats/${first}/attachments`, async route => {
    const post = route.request().postData() ?? "";
    const file = post.includes(note.name) ? note : csv;
    expect(route.request().headers()["content-type"]).toContain("multipart/form-data");
    staged = [...staged, file];
    await route.fulfill({ status: 201, json: { attachment: file } });
  });
  await page.route(`**/chats/${first}/attachments/${csv.id}`, async route => {
    expect(route.request().method()).toBe("DELETE");
    staged = staged.filter(file => file.id !== csv.id);
    await route.fulfill({ status: 204 });
  });
  await page.route(`**/chats/${first}`, route => route.fulfill({ json: { chat: { id: first, title: "Publication guidance" },
    messages: savedRequestId && sendAttempts > 1 ? [{ ordinal: 1, requestId: savedRequestId, role: "user", content: sentText, metadata: {}, attachments: [note] }] : [],
    hasEarlier: false, attachments: staged } }));
  await page.route(`**/chats/${first}/messages`, async route => {
    const data = route.request().postDataJSON();
    sendAttempts += 1;
    expect(data.attachmentIds).toEqual([note.id]);
    if (sendAttempts === 1) {
      savedRequestId = data.requestId;
      return route.fulfill({ status: 503, json: { message: "File processing interrupted. Try again." } });
    }
    expect(data.requestId).toBe(savedRequestId);
    sentText = data.text;
    staged = [];
    return route.fulfill({ json: { reply: { ordinal: 2, requestId: data.requestId, role: "assistant", content: "The file is ready for review.",
      metadata: { attachments: [note] } } } });
  });

  await openTuki(page);
  const panel = page.getByRole("region", { name: "Tuki chat" });
  const field = panel.getByRole("textbox", { name: "Message Tuki" });
  await field.fill("Check this file");
  const chooser = page.waitForEvent("filechooser");
  await panel.getByRole("button", { name: "Attach file" }).press("Enter");
  await (await chooser).setFiles({ name: note.name, mimeType: note.type, buffer: Buffer.from("This is private fictional evidence.") });
  const chips = panel.getByRole("list", { name: "Attached files" });
  await expect(chips.getByRole("link", { name: note.name })).toBeVisible();

  const drop = await page.evaluateHandle(() => {
    const data = new DataTransfer();
    data.items.add(new File(["name,room\nIT 95,Room 1"], "schedule.csv", { type: "text/csv" }));
    data.items.add(new File(["ignore"], "invalid.exe", { type: "application/octet-stream" }));
    return data;
  });
  const form = panel.locator("form");
  await form.dispatchEvent("dragenter", { dataTransfer: drop });
  await expect(panel.getByText("Drop PDF, TXT, or CSV files here")).toBeVisible();
  await form.dispatchEvent("drop", { dataTransfer: drop });
  await expect(chips.getByRole("link", { name: csv.name })).toBeVisible();
  await expect(chips.getByText("invalid.exe")).toBeVisible();
  await expect(chips.getByText("Choose a PDF, TXT, or CSV file.")).toBeVisible();
  await chips.getByRole("button", { name: "Remove invalid.exe" }).click();
  await chips.getByRole("button", { name: `Remove ${csv.name}` }).click();
  await expect(chips.getByText(csv.name)).toHaveCount(0);
  await expect(field).toHaveValue("Check this file");

  await panel.getByRole("button", { name: "Chat history" }).click();
  await panel.getByRole("button", { name: "New chat" }).click();
  await expect(chips).toHaveCount(0);
  await expect(field).toHaveValue("");
  await panel.getByRole("button", { name: "Chat history" }).click();
  await panel.getByRole("button", { name: "Publication guidance" }).click();
  await expect(chips.getByRole("link", { name: note.name })).toBeVisible();
  await expect(field).toHaveValue("Check this file");
  await expect(panel.getByRole("button", { name: "Send message" })).toBeInViewport();
  await expect(chips.getByRole("button", { name: `Remove ${note.name}` })).toBeInViewport();
  const screenshot = info.outputPath("attachment-composer.png");
  await page.screenshot({ path: screenshot, scale: "css" });
  await info.attach("Tuki attachment composer", { path: screenshot, contentType: "image/png" });

  await field.press("Enter");
  await expect(panel.getByRole("alert")).toContainText("File processing interrupted");
  await expect(field).toHaveValue("Check this file");
  await expect(chips.getByRole("link", { name: note.name })).toBeVisible();
  await field.press("Enter");
  await expect(panel.getByText("The file is ready for review.", { exact: true })).toBeVisible();
  await expect(chips).toHaveCount(0);
  await expect(panel.getByLabel("Messages").getByRole("link", { name: note.name })).toBeVisible();
  await panel.getByRole("button", { name: "Minimize chat" }).click();
  await openTuki(page);
  await expect(panel.getByLabel("Messages").getByRole("link", { name: note.name })).toBeVisible();
  await expect(chips).toHaveCount(0);
  expect(requests).toHaveLength(0);
});

test("file processing restores its progress after reopening and retries the same job", async ({ page }) => {
  const { chats, requests } = await workspace(page);
  const id = "5441507a-e1f6-4a99-aefa-f24a303783c5";
  chats.get(first)!.messages[0].metadata = { intakeJob: { id, status: "queued" } };
  let state = { id, status: "queued", progress: { completed: 0, total: 2 }, retryable: false, message: "",
    result: undefined as { files: { attachment: { id: string; name: string }; findings: { rowCount: number; message?: string } }[] } | undefined };
  let retries = 0;
  await page.route(`**/chats/${first}/intake-jobs/${id}`, route => route.fulfill({ json: { job: state } }));
  await page.route(`**/chats/${first}/intake-jobs/${id}/retry`, async route => {
    expect(route.request().method()).toBe("POST");
    retries += 1;
    state = { ...state, status: "running", progress: { completed: 1, total: 2 }, retryable: false, message: "" };
    await route.fulfill({ json: { job: state } });
  });
  await openTuki(page);
  const panel = page.getByRole("region", { name: "Tuki chat" });
  await expect(panel.getByText("Waiting to process files…", { exact: true })).toBeVisible();
  await panel.getByRole("button", { name: "Minimize chat" }).click();
  state = { ...state, status: "failed", retryable: true, message: "The worker stopped. Retry to continue." };
  await openTuki(page);
  await expect(panel.getByText(state.message, { exact: true })).toBeVisible();
  await panel.getByRole("button", { name: "Retry file processing" }).click();
  await expect(panel.getByText("Processing files · 1 of 2", { exact: true })).toBeVisible();
  state = { ...state, status: "ready", progress: { completed: 2, total: 2 }, result: { files: [
    { attachment: { id: "timetable", name: "timetable.pdf" }, findings: { rowCount: 1, message: "One venue needs review." } },
    { attachment: { id: "note", name: "note.txt" }, findings: { rowCount: 0, message: "No timetable rows found." } },
  ] } };
  await expect(panel.getByText("File processing complete", { exact: true })).toBeVisible();
  await expect(panel.getByRole("list", { name: "File findings" })).toContainText("One venue needs review.");
  await expect(panel.getByText("No timetable rows found.", { exact: true })).toBeVisible();
  await expect(panel.getByRole("button", { name: "Retry file processing" })).toHaveCount(0);
  expect(requests).toHaveLength(0);
  expect(retries).toBe(1);
  await page.reload();
  await openTuki(page);
  await expect(panel.getByText("File processing complete", { exact: true })).toBeVisible();
});

test("failed send preserves the draft and retry identity, IME and usage reflect the stored reply", async ({ page }) => {
  const { requests } = await workspace(page);
  await openTuki(page);
  const panel = page.getByRole("region", { name: "Tuki chat" });
  const field = panel.getByRole("textbox", { name: "Message Tuki" });
  await field.fill("Why is IT 95 linked?");
  await field.dispatchEvent("compositionstart");
  await field.dispatchEvent("keydown", { key: "Enter", isComposing: true });
  expect(requests).toHaveLength(0);
  await field.dispatchEvent("compositionend");
  let key: string | undefined;
  await page.route("**/chats/*/messages", async route => {
    key = route.request().postDataJSON().requestId;
    await route.fulfill({ status: 503, json: { message: "Provider interrupted. Retry this message." } });
  }, { times: 1 });
  await field.press("Enter");
  await expect(panel.getByRole("alert")).toContainText("Provider interrupted");
  await expect(field).toHaveValue("Why is IT 95 linked?");
  await panel.getByRole("button", { name: "Send message" }).click();
  await expect(field).toHaveValue("");
  await expect(panel.getByRole("button", { name: "Send message" })).toBeVisible();
  expect(requests[0].requestId).toBe(key);
  expect(requests[0].replyTo).toBe(first);
  expect(requests[0].view).toBe("published");
  await expect(panel.locator(".tuki-face")).toHaveAttribute("data-pose", "normal");
  await panel.getByRole("button", { name: "Usage" }).click();
  await expect(panel.getByText("Measured input · 19 tokens", { exact: true })).toBeVisible();
  await expect(panel.getByText("Estimated input · 25 tokens", { exact: true })).toBeVisible();
  await expect(panel.getByText("Provider allowance unavailable", { exact: true })).toBeVisible();
  await panel.getByRole("button", { name: "Usage" }).press("Escape");
  await expect(panel.getByRole("button", { name: "Usage" })).toBeFocused();
  await panel.getByRole("button", { name: "Minimize chat" }).click();
  await openTuki(page);
  await expect(panel.locator("article.user")).toHaveCount(1);
  await expect(panel.locator("article.assistant").last()).toContainText("BSIT 3A");
  await expect(panel.locator(".tuki-face")).toHaveAttribute("data-pose", "normal");
});

test("follow-ups refer to the displayed turn and retain that reference on recovery", async ({ page }) => {
  const { chats, requests } = await workspace(page);
  const field = page.getByRole("textbox", { name: "Message Tuki" });
  const send = page.getByRole("button", { name: "Send message" });
  await openTuki(page);
  await field.fill("Move it to Friday.");
  await field.press("Enter");
  await expect(send).toBeVisible();
  expect(requests[0].replyTo).toBe(first);
  await field.fill("Actually Tuesday.");
  await field.press("Enter");
  await expect(send).toBeVisible();
  expect(requests[1].replyTo).toBe(requests[0].requestId);

  const chat = chats.get(first)!;
  const interrupted = "cf983178-2c7d-4234-af7e-32a640fbacba";
  chat.messages.push({ ordinal: 7, requestId: interrupted, role: "user", content: "Use Wednesday instead.",
    metadata: { view: "published", replyTo: requests[1].requestId } });
  await page.reload();
  await openTuki(page);
  await expect(field).toHaveValue("Use Wednesday instead.");
  await field.press("Enter");
  await expect(send).toBeVisible();
  expect(requests[2]).toMatchObject({ requestId: interrupted, replyTo: requests[1].requestId });

  chat.messages.push({ ordinal: 10, requestId: "c333265f-c486-4fa6-982a-f72ffba5acfe", role: "user",
    content: "Still pending", metadata: { view: "published", replyTo: interrupted } });
  await page.reload();
  await openTuki(page);
  await expect(field).toHaveValue("Still pending");
  await field.fill("Check another slot.");
  await field.press("Enter");
  await expect(send).toBeVisible();
  expect(requests[3]).not.toHaveProperty("replyTo");
});

test("streamed text closes the mouth on stalls, skips future chunks and stops an interrupted request", async ({ page }) => {
  await page.emulateMedia({ reducedMotion: "no-preference" });
  await page.addInitScript(() => {
    const original = window.fetch;
    window.fetch = async (input, init) => {
      if (!String(input).endsWith("/messages")) return original(input, init);
      const requestId = JSON.parse(String(init?.body)).requestId;
      let content = "";
      const body = new ReadableStream({
        start(controller) {
          function frame(event: Event) {
            const text = (event as CustomEvent<string>).detail;
            let data;
            if (text === "[done]") data = { reply: { ordinal: 4, requestId, role: "assistant", content, metadata: {} } };
            else { content += text; data = { delta: text }; }
            controller.enqueue(new TextEncoder().encode(JSON.stringify(data) + "\n"));
            if (text === "[done]") { window.removeEventListener("tuki-chunk", frame); controller.close(); }
          }
          window.addEventListener("tuki-chunk", frame);
          init?.signal?.addEventListener("abort", () => {
            window.removeEventListener("tuki-chunk", frame);
            controller.error(new DOMException("Stopped", "AbortError"));
          }, { once: true });
        },
      });
      return new Response(body, { headers: { "Content-Type": "application/x-ndjson" } });
    };
  });
  await workspace(page);
  await page.evaluate(() => {
    document.addEventListener("transitionrun", event => {
      if (event.target instanceof HTMLElement && event.target.id === "tuki-chat" && event.propertyName === "transform") {
        event.target.dataset.motionObserved = "true";
      }
    });
  });
  const push = (chunk: string) => page.evaluate(s => window.dispatchEvent(new CustomEvent("tuki-chunk", { detail: s })), chunk);
  await openTuki(page);
  const panel = page.getByRole("region", { name: "Tuki chat" });
  await expect(panel).toHaveAttribute("data-motion-observed", "true");
  const input = panel.getByRole("textbox");
  const face = panel.locator(".tuki-face");
  await input.fill("Why is the quiz linked?");
  await input.press("Enter");
  await expect(panel.getByRole("button", { name: "Stop response" })).toBeVisible();
  await expect(face).toHaveAttribute("data-pose", "normal");
  await push("The quiz uses the placed class and section. ".repeat(6));
  await expect(face).toHaveAttribute("data-pose", "speaking");
  await expect(face).toHaveAttribute("data-pose", "normal");
  await expect(panel.getByRole("button", { name: "Show full reply" })).toBeVisible();
  await panel.getByRole("button", { name: "Show full reply" }).click();
  await push("The source is IT 95.");
  await expect(panel.locator("article.assistant").last()).toContainText("The source is IT 95.");
  await expect(face).toHaveAttribute("data-pose", "normal");
  await push("[done]");
  await expect(panel.getByRole("status")).toContainText("The source is IT 95.");
  await input.fill("Another question");
  await input.press("Enter");
  await push("Answer in progress. ".repeat(20));
  await panel.getByRole("button", { name: "Stop response" }).click();
  await expect(input).toHaveValue("Another question");
  await expect(face).toHaveAttribute("data-pose", "normal");
  await expect(panel.getByRole("status")).toContainText("Response stopped");
  await panel.getByRole("button", { name: "Minimize chat" }).click();
  await expect(panel).toBeHidden();
  await expect(page.getByRole("button", { name: "Open Tuki chat" })).toHaveCSS("animation-name", "tuki-bubble-arrive");
});

test("retry after selecting a different published class uses the new card and a new request", async ({ page }) => {
  const { requests } = await workspace(page);
  await page.getByRole("button", { name: "CISC Room 3", exact: true }).click();
  await page.locator('[data-entry-id="entry-one"]').click();
  await openTuki(page);
  const panel = page.getByRole("region", { name: "Tuki chat" });
  const field = panel.getByRole("textbox");
  await expect(panel.getByText("Selected · IT 95 · BSIT 3A")).toBeVisible();
  await field.fill("Explain this class");
  let firstRequest: Record<string, string> = {};
  await page.route("**/chats/*/messages", async route => {
    firstRequest = route.request().postDataJSON();
    await route.fulfill({ status: 503, json: { message: "Retry this message." } });
  }, { times: 1 });
  await field.press("Enter");
  await expect(panel.getByRole("alert")).toBeVisible();
  await panel.getByRole("button", { name: "Minimize chat" }).click();
  await page.locator('[data-entry-id="entry-two"]').click();
  await openTuki(page);
  await expect(panel.getByText("Selected · IT 51 · BSIT 2A")).toBeVisible();
  await field.press("Enter");
  await expect(field).toHaveValue("");
  await expect(panel.getByRole("button", { name: "Send message" })).toBeVisible();
  expect(firstRequest.selection).toBe("entry-one");
  expect(requests[0].selection).toBe("entry-two");
  expect(requests[0].requestId).not.toBe(firstRequest.requestId);
});

for (const role of ["guest", "faculty"]) {
  test(role + " cannot open Tuki", async ({ page }) => {
    await workspace(page, role);
    await expect(page.getByRole("button", { name: role === "guest" ? "Log in" : "Faculty", exact: true }).first()).toBeVisible();
    await expect(page.getByRole("button", { name: "Tuki launcher" })).toHaveCount(0);
  });
}
