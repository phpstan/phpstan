import { defineConfig } from '@playwright/test'

export default defineConfig({
	testDir: './visual-tests',
	outputDir: './visual-tests/test-results',
	snapshotPathTemplate: './visual-tests/__screenshots__/{arg}{ext}',
	forbidOnly: !!process.env.CI,
	reporter: 'list',
	use: { baseURL: process.env.MAILPIT_URL ?? 'http://127.0.0.1:8025' },
})
