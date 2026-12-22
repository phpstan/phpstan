import {test, expect, Page} from '@playwright/test';

// The list of errors under the editor. The API is mocked.

const MESSAGE = 'Call to an undefined method App\\Infrastructure\\Persistence\\Doctrine\\Repository\\CustomerInvoiceRepository::missing().';
const LINE = 60;

async function openWithError(page: Page): Promise<void> {
	await page.route('https://api.phpstan.org/analyse', (route) => route.fulfill({json: {tabs: [{
		title: 'PHP 7.2 – 8.6 (2 errors)',
		errors: [
			{line: LINE, message: MESSAGE, identifier: 'method.notFound', ignorable: true},
			{line: -1, message: 'An error without a line.', ignorable: false},
		],
	}]}}));
	await page.goto('/try');
	const editor = page.locator('.cm-content');
	await editor.click();
	await page.keyboard.press('ControlOrMeta+A');
	await page.keyboard.insertText('<?php\n' + Array.from({length: 99}, (_, i) => `\t$line${i + 2} = 1;`).join('\n'));
	await expect(page.getByText(MESSAGE, {exact: true})).toBeVisible();
}

for (const [how, activate] of [
	['the line number', (page: Page) => page.getByRole('button', {name: `Go to line ${LINE}`}).press('Enter')],
	['the message', (page: Page) => page.getByText(MESSAGE, {exact: true}).click()],
] as const) {
	test(`${how} of an error leads to its line in the editor`, async ({page}) => {
		await openWithError(page);
		const line = page.locator('.cm-line', {hasText: `$line${LINE} =`});
		await activate(page);
		// Scrolls up to it, but not so far that it would be under the fixed header.
		await expect.poll(async () => (await line.boundingBox())!.y).toBeGreaterThan(64);
		await expect(line).toBeInViewport({ratio: 1});
		await page.keyboard.type('/**/');
		await expect(line).toHaveText(`\t/**/$line${LINE} = 1;`);
	});
}

test('an error shows its identifier, which links to its page, and whether it cannot be ignored', async ({page}) => {
	await openWithError(page);
	const row = page.locator('tbody tr', {hasText: MESSAGE});
	await expect(row.getByRole('link', {name: 'method.notFound'})).toHaveAttribute('href', '/error-identifiers/method.notFound');
	await expect(row.getByText('Non-ignorable')).toBeHidden();
	await expect(page.locator('tbody tr', {hasText: 'An error without a line.'}).getByText('Non-ignorable')).toBeVisible();
});

test('a long class name does not make the page wider than a phone', async ({page}) => {
	await page.setViewportSize({width: 320, height: 640});
	await openWithError(page);
	expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
});
