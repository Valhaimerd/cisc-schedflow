import { defineConfig, devices } from "@playwright/test";

const port = Number(process.env.SCHEDFLOW_BROWSER_PORT ?? 8100);
if (!Number.isInteger(port) || port < 1 || port > 65535) {
  throw new Error("SCHEDFLOW_BROWSER_PORT must be a TCP port between 1 and 65535.");
}
const baseURL = `http://127.0.0.1:${port}`;

export default defineConfig({
  testDir: "tests/browser",
  fullyParallel: false,
  use: { baseURL, trace: "retain-on-failure", reducedMotion: "reduce" },
  projects: [
    { name: "desktop", use: { ...devices["Desktop Chrome"], viewport: { width: 1440, height: 900 } } },
    { name: "mobile", use: { ...devices["iPhone 13"], defaultBrowserType: "chromium" } },
  ],
  webServer: {
    command: `php artisan serve --host=127.0.0.1 --port=${port} --no-reload`,
    url: `${baseURL}/up`,
    reuseExistingServer: false,
  },
});
