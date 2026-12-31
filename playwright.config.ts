import { defineConfig } from '@playwright/test';
/* Runs against a local server with freshly seeded data. See docs/TESTING.md. Set CHROME_PATH to use an installed Chrome. */
export default defineConfig({
  testDir: 'tests/e2e', timeout: 120_000, workers: 1, reporter: 'list',
  use: { baseURL: process.env.APP_URL ?? 'http://localhost:8000', screenshot: 'only-on-failure', launchOptions: { executablePath: process.env.CHROME_PATH || undefined, args: ['--no-sandbox', '--enable-unsafe-swiftshader'] } },
});
