import { academicTermPicker, expect, test } from "./workspace-test";

test("theme preference follows the device and persists after a manual switch", async ({ page, isMobile }) => {
  await page.emulateMedia({ colorScheme: "dark" });
  await page.goto("/explore");
  const light = page.getByRole("button", { name: "Switch to light mode" });
  const dark = page.getByRole("button", { name: "Switch to dark mode" });
  const gecko = page.getByRole("button", { name: "Tiko the gecko" });
  const root = page.locator("html");
  await expect(light).toBeVisible();
  await expect(light.locator("svg")).toHaveAttribute("data-icon", "sun");
  await expect(gecko).toBeDisabled();
  await expect(gecko.locator("svg")).toHaveAttribute("stroke", "currentColor");
  await page.emulateMedia({ colorScheme: "light" });
  await expect(dark).toBeVisible();
  await page.emulateMedia({ colorScheme: "dark" });
  if (isMobile) await light.tap();
  else await light.press("Space");
  await expect(root).toHaveAttribute("data-theme", "light");
  if (!isMobile) await expect(dark).toBeFocused();
  await expect(dark.locator("svg")).toHaveAttribute("data-icon", "moon");
  await expect(dark.locator("xpath=preceding-sibling::*[1]")).toHaveText("About SchedFlow");
  await expect(dark.locator("xpath=following-sibling::*[1]")).toHaveAccessibleName("Tiko the gecko");
  await expect(gecko).toHaveCSS("color", await dark.evaluate(button => getComputedStyle(button).color));
  await page.route("**/build/assets/*.js", (route) => route.abort());
  await page.reload();
  await expect(root).toHaveAttribute("data-theme", "light");
  await expect(root).toHaveCSS("color-scheme", "light");
  await page.unroute("**/build/assets/*.js");
  await page.reload();
  await expect(root).toHaveAttribute("data-theme", "light");
  await page.getByRole("link", { name: "About SchedFlow" }).click();
  await expect(page).toHaveURL(/\/welcome$/);
  await expect(root).toHaveCSS("color-scheme", "light");
  await page.getByRole("link", { name: "Explore CISC Schedflow" }).click();
  await expect(dark).toBeVisible();
  if (isMobile) {
    await page.setViewportSize({ width: 320, height: 680 });
    await expect(dark).toBeInViewport();
    await expect(gecko).toBeInViewport();
    await expect(academicTermPicker(page)).toBeInViewport();
    await page.setViewportSize({ width: 760, height: 360 });
    await expect(dark).toBeInViewport();
    await expect(page.getByRole("switch", { name: "Editor mode" })).toHaveCount(0);
  }
});

test("theme preference works for the current page when storage is denied", async ({ page }) => {
  await page.emulateMedia({ colorScheme: "light" });
  await page.addInitScript(() => {
    Object.defineProperty(window, "localStorage", { get() { throw new DOMException("Storage disabled", "SecurityError"); } });
  });
  await page.goto("/explore");
  await page.getByRole("button", { name: "Switch to dark mode" }).click();
  await expect(page.locator("html")).toHaveCSS("color-scheme", "dark");
  await expect(page.locator('meta[name="theme-color"]')).toHaveAttribute("content", "#151617");
});

test("floor outlines and theme changes preserve the selected timetable", async ({ page, isMobile }) => {
  await page.emulateMedia({ colorScheme: "light" });
  await page.goto("/explore");
  const map = page.locator(".floor-canvas");
  const shapes = map.locator(".floor-plan-outline");
  await expect(shapes).toHaveCSS("fill", "rgb(41, 76, 61)");
  const ground = map.getByRole("button", { name: "CISC Room 3", exact: true });
  await ground.press("Enter");
  await expect(ground).toHaveAttribute("aria-pressed", "true");
  const weekly = page.getByRole("complementary", { name: "Weekly schedule" });
  await expect(weekly.getByRole("heading", { name: "CISC Room 3" })).toBeVisible();
  if (!isMobile) {
    const initialView = await map.getAttribute("viewBox");
    await map.hover({ position: { x: 1050, y: 420 } });
    await page.mouse.wheel(0, -180);
    await expect(map).not.toHaveAttribute("viewBox", initialView!);
  }
  const view = await map.getAttribute("viewBox");
  await page.getByRole("button", { name: "Switch to dark mode" }).click();
  await expect(ground).toHaveAttribute("aria-pressed", "true");
  await expect(map).toHaveAttribute("viewBox", view!);
  await expect(shapes).toHaveCSS("fill", "rgb(217, 221, 219)");
  await expect(ground.locator("rect").first()).toHaveCSS("stroke", "rgb(243, 198, 78)");
  await expect(weekly.getByRole("heading", { name: "CISC Room 3" })).toBeVisible();
  await page.getByRole("combobox", { name: "Building floor" }).selectOption({ label: "Second floor" });
  await expect(map.locator("mask image")).toHaveAttribute("href", "/floor-plans/second-floor-walls.png");
  const lab = map.getByRole("button", { name: "CISC Laboratory 26", exact: true });
  await lab.press("Space");
  await expect(lab).toHaveAttribute("aria-pressed", "true");
  await expect(weekly.getByRole("heading", { name: "CISC Laboratory 26" })).toBeVisible();
  if (!isMobile) {
    await map.click({ position: { x: 1350, y: 720 } });
    await expect(lab).toHaveAttribute("aria-pressed", "false");
  }
});

test("theme switch preserves the inline draft and applies to editor dialogs on a tablet", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editing requires the wide workspace.");
  await page.setViewportSize({ width: 940, height: 768 });
  await page.emulateMedia({ colorScheme: "light" });
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();
  const openBuilder = page.getByRole("button", { name: "Faculty Loading Cards", exact: true });
  if (await openBuilder.getAttribute("aria-expanded") === "false") await openBuilder.click();
  const builder = page.getByRole("region", { name: "Faculty Loading Cards", exact: true });
  const input = builder.getByRole("textbox", { name: "Faculty", exact: true });
  await input.fill("Theme fixture");
  const requests: string[] = [];
  page.on("request", (request) => {
    if (new URL(request.url()).pathname.startsWith("/schedules/")) requests.push(request.url());
  });
  await page.getByRole("button", { name: "Switch to dark mode" }).click();
  await expect(input).toHaveValue("Theme fixture");
  await expect(builder).toHaveCSS("background-color", "rgb(36, 37, 38)");
  expect(requests).toEqual([]);
  await page.getByRole("button", { name: "Class Builder", exact: true }).click();
  const classBuilder = page.getByRole("dialog", { name: "Class Builder", exact: true });
  await expect(classBuilder.getByRole("region", { name: "Sections", exact: true })).toHaveCSS("background-color", "rgb(36, 37, 38)");
  await classBuilder.getByRole("button", { name: "Close Class Builder" }).click();
  await page.getByRole("button", { name: "Schedule Builder", exact: true }).click();
  const scheduleBuilder = page.getByRole("dialog", { name: "Room schedule editor" });
  await expect(scheduleBuilder.locator(".editor-calendar")).toHaveCSS("background-color", "rgb(36, 37, 38)");
  await expect(scheduleBuilder.getByRole("region", { name: "Monday to Sunday timetable" })).toBeVisible();
});

test("Dark palette applies to the workspace, Welcome, and the offline page", async ({ page, context }) => {
  await page.emulateMedia({ colorScheme: "light" });
  await page.goto("/explore");
  await page.getByRole("button", { name: "Switch to dark mode" }).click();
  const map = page.getByRole("main", { name: "CISC building map" });
  await expect(map).toHaveCSS("background-color", "rgb(21, 22, 23)");
  await page.getByRole("button", { name: "Log in", exact: true }).click();
  const login = page.getByRole("dialog", { name: "Log in", exact: true });
  await expect(login).toHaveCSS("background-color", "rgb(36, 37, 38)");
  await login.getByRole("button", { name: "Close", exact: true }).click();
  await page.getByRole("link", { name: "About SchedFlow" }).click();
  await expect(page.locator(".welcome-page")).toHaveCSS("background-color", "rgb(21, 22, 23)");
  await page.getByRole("link", { name: "Explore CISC Schedflow" }).click();
  await page.evaluate(async () => { await navigator.serviceWorker.ready; });
  await page.reload();
  await expect.poll(() => page.evaluate(() => Boolean(navigator.serviceWorker.controller))).toBe(true);
  await context.setOffline(true);
  await page.reload();
  await expect(page.getByRole("heading", { name: "You’re offline" })).toBeVisible();
  await expect(page.locator("body")).toHaveCSS("background-color", "rgb(21, 22, 23)");
});
