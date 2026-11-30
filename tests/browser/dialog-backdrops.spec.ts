import { expect, test } from "./workspace-test";

test("the account dialog closes on the backdrop and returns focus", async ({ page, isMobile }) => {
  await page.goto("/explore");
  const login = page.getByRole("button", { name: "Log in", exact: true });
  const dialog = page.getByRole("dialog", { name: "Log in", exact: true });
  await login.click();
  await dialog.getByRole("heading", { name: "Log in" }).click();
  await expect(dialog).toBeVisible();
  if (isMobile) await page.touchscreen.tap(5, 5);
  else await page.mouse.click(5, 5);
  await expect(dialog).toBeHidden();
  await expect(login).toBeFocused();
});

test("editor dialogs dismiss only their own backdrop", async ({ page, isMobile }) => {
  test.skip(isMobile, "Editor mode requires a wide viewport.");
  await page.goto("/explore");
  await page.getByRole("switch", { name: "Editor mode" }).click();

  const launchBuilder = page.getByRole("button", { name: "Class Builder", exact: true });
  await launchBuilder.click();
  const builder = page.getByRole("dialog", { name: "Class Builder", exact: true });
  const addProgram = builder.getByRole("button", { name: "Add program", exact: true });
  await addProgram.click();
  const program = page.getByRole("dialog", { name: "Add program", exact: true });
  const bounds = (await program.boundingBox())!;
  await page.mouse.move(bounds.x + 4, bounds.y + 4);
  await page.mouse.down();
  await page.mouse.move(5, 5);
  await page.mouse.up();
  await expect(program).toBeVisible();

  await page.mouse.click(50, 50);
  await expect(program).toBeHidden();
  await expect(builder).toBeVisible();
  await expect(addProgram).toBeFocused();
  await page.mouse.click(5, 5);
  await expect(builder).toBeHidden();
  await expect(launchBuilder).toBeFocused();

  const finalize = page.getByRole("button", { name: "Finalize", exact: true });
  await finalize.click();
  await expect(page.getByRole("dialog", { name: "Finalize academic term" })).toBeVisible();
  await page.mouse.click(5, 5);
  await expect(page.getByRole("dialog", { name: "Finalize academic term" })).toBeHidden();
  await expect(finalize).toBeFocused();

  const launchEditor = page.getByRole("button", { name: "Schedule Builder", exact: true });
  await launchEditor.click();
  const internal = page.getByRole("dialog", { name: "Room schedule editor" });
  await expect(internal).toBeVisible();
  await page.mouse.click(5, 5);
  await expect(internal).toBeHidden();
  await expect(launchEditor).toBeFocused();

  await page.getByRole("button", { name: "Reserved Schedule", exact: true }).click();
  await launchEditor.click();
  await internal.getByRole("button", { name: "External", exact: true }).click();
  const external = page.getByRole("dialog", { name: "External Schedule", exact: true });
  await expect(external).toBeVisible();
  await page.mouse.click(5, 5);
  await expect(external).toBeHidden();
  await expect(launchEditor).toBeFocused();
});
