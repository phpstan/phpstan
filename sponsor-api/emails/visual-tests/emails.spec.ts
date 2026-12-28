import { expect, test } from '@playwright/test'

// What Mailpit received from `vendor/bin/phpunit --testsuite=Email`. The recipient is the name of the sample.
const samples = ['confirmation', 'sign-in', 'sign-in-from-form', 'new-address', 'old-address', 'payment', 'payment-renewal', 'payment-change', 'payment-one-time', 'cancelled', 'ended', 'ended-unpaid', 'ended-disputed', 'debit', 'payment-failed-first-period', 'payment-failed-renewal', 'payment-failed-change', 'payment-confirmation', 'renewal', 'card-expires', 'scheduled-change', 'payment-method', 'credit-note', 'credit-note-dispute', 'transfer', 'transfer-overdue', 'vat-notice', 'vat-notice-unanswered']

for (const sample of samples) {
	for (const width of [320, 600, 1024]) {
		for (const colorScheme of ['light', 'dark'] as const) {
			test(`${sample} at ${width}px, ${colorScheme}`, async ({ page }) => {
				await page.setViewportSize({ width, height: 600 })
				await page.emulateMedia({ colorScheme })
				await page.goto(`/view/latest.html?query=${encodeURIComponent(`to:"${sample}@example.com"`)}`)
				await expect(page).toHaveScreenshot(`${sample}-${width}-${colorScheme}.png`, { fullPage: true })
			})
		}
	}
}
