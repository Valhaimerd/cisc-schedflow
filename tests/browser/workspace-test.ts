import { test as base } from "@playwright/test";

export const test = base.extend({
  page: async ({ page }, use) => {
    await page.clock.install({ time: new Date("2026-11-29T12:00:00+08:00") });
    await use(page);
  },
});

export { expect } from "@playwright/test";
