import { defineConfig } from "@playwright/test";

const slowMo = Number(process.env.PW_SLOW_MO ?? 0);

export default defineConfig({
  testDir: "./tests/e2e",
  testMatch: "**/*.spec.ts",
  fullyParallel: false,
  timeout: 300_000,
  expect: {
    timeout: 30_000,
  },
  reporter: process.env.CI
    ? [["list"], ["html", { outputFolder: "playwright-report", open: "never" }]]
    : "list",
  use: {
    browserName: "chromium",
    baseURL: process.env.OPENEMR_BASE_URL ?? "http://localhost:8312",
    ignoreHTTPSErrors: true,
    screenshot: "only-on-failure",
    trace: "retain-on-failure",
    video: "retain-on-failure",
    launchOptions: { slowMo: Number.isFinite(slowMo) ? slowMo : 0 },
  },
});
