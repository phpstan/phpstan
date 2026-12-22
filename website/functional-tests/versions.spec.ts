import {test, expect, Page} from '@playwright/test';

// Results that differ between PHP versions, and what stays on the page while
// the code is edited: the previous result, the chosen version and the scroll position.
//
// The API is mocked. The code without "merged" has another result on each of the
// PHP versions; answers can be held back or fail.

const ERROR_EVERYWHERE = 'Cannot access property $length on string|null.';
const ERROR_NOT_ON_NEWEST = 'Function array_find not found.';
const ERROR_ON_74 = 'Function str_starts_with not found.';
const SYNTAX_ERROR = 'Syntax error, unexpected T_VARIABLE on line 1';

const everywhere = {line: 1, message: ERROR_EVERYWHERE, identifier: 'property.nonObject'};
const notOnNewest = {line: 1, message: ERROR_NOT_ON_NEWEST, identifier: 'function.notFound'};
const on74 = {line: 1, message: ERROR_ON_74, identifier: 'function.notFound'};
const syntaxError = {line: 1, message: SYNTAX_ERROR, identifier: 'phpstan.parse', ignorable: false};

const splitTabs = [
	{title: 'PHP 8.4 – 8.6 (1 error)', errors: [everywhere], fixedCode: '<?php // fixed'},
	{title: 'PHP 8.0 – 8.3 (2 errors)', errors: [notOnNewest, everywhere]},
	{title: 'PHP 7.4 (3 errors)', errors: [notOnNewest, on74, everywhere]},
	{title: 'PHP 7.2 – 7.3 (1 error)', errors: [syntaxError]},
];
const mergedTabs = [{title: 'PHP 7.2 – 8.6', errors: []}];

type Api = {fail: boolean; hold: Promise<void> | null; analyses: number};

async function mockApi(page: Page): Promise<Api> {
	const api: Api = {fail: false, hold: null, analyses: 0};
	await page.route('https://api.phpstan.org/analyse', async (route) => {
		api.analyses++;
		const {code} = route.request().postDataJSON() as {code: string};
		await api.hold;
		if (api.fail) {
			await route.fulfill({status: 500, json: {}});
			return;
		}
		await route.fulfill({json: {tabs: code.includes('merged') ? mergedTabs : splitTabs}});
	});
	return api;
}

const tab = (page: Page, name: string) => page.getByRole('tab', {name, exact: true});
const row = (page: Page, message: string) => page.locator('tbody tr', {hasText: message});

async function typeAtEnd(page: Page, text: string): Promise<void> {
	await page.locator('.cm-content').click();
	await page.keyboard.press('ControlOrMeta+End');
	await page.keyboard.type(text);
}

async function openWithTabs(page: Page): Promise<Api> {
	const api = await mockApi(page);
	await page.goto('/try');
	await expect(page.locator('.cm-content')).toBeVisible();
	await typeAtEnd(page, '// a');
	await expect(page.getByRole('tab')).toHaveCount(4);
	return api;
}

test('the chosen PHP version stays shown when the code or the level changes', async ({page}) => {
	const api = await openWithTabs(page);
	await expect(tab(page, 'PHP 8.4 – 8.6, 1 error')).toHaveAttribute('aria-selected', 'true');
	await tab(page, 'PHP 7.4, 3 errors').click();

	await typeAtEnd(page, 'b');
	await expect.poll(() => api.analyses).toBe(2);
	await expect(page.locator('[aria-busy=false]')).toBeVisible();
	await expect(tab(page, 'PHP 7.4, 3 errors')).toHaveAttribute('aria-selected', 'true');
	await expect(row(page, ERROR_ON_74)).toBeVisible();

	await page.getByRole('combobox').selectOption('5');
	await expect.poll(() => api.analyses).toBe(3);
	await expect(page.locator('[aria-busy=false]')).toBeVisible();
	await expect(tab(page, 'PHP 7.4, 3 errors')).toHaveAttribute('aria-selected', 'true');

	// Also after a result that is the same on all versions.
	await typeAtEnd(page, ' merged');
	await expect(page.getByText('No errors on PHP 7.2 – 8.6')).toBeVisible();
	await expect(page.getByRole('tab')).toHaveCount(0);
	await page.keyboard.press('Backspace');
	await expect(tab(page, 'PHP 7.4, 3 errors')).toHaveAttribute('aria-selected', 'true');
});

test('the previous result stays while the code is analysed and the page does not scroll', async ({page}) => {
	await page.setViewportSize({width: 1280, height: 600});
	const api = await openWithTabs(page);
	await tab(page, 'PHP 7.4, 3 errors').click();
	// The end of the code is under the header, the result fills the rest of the window.
	const lastLine = page.locator('.cm-line').last();
	await lastLine.evaluate((line) => window.scrollTo(0, window.scrollY + line.getBoundingClientRect().top - 100));
	await lastLine.click();
	const scrollY = await page.evaluate(() => window.scrollY);

	let release = (): void => {};
	api.hold = new Promise((resolve) => {
		release = resolve;
	});
	await page.keyboard.type('b');
	await expect.poll(() => api.analyses).toBe(2);
	await expect(page.locator('[aria-busy=true]')).toBeVisible();
	await expect(row(page, ERROR_ON_74)).toBeVisible();
	expect(await page.evaluate(() => window.scrollY)).toBe(scrollY);

	release();
	await expect(page.locator('[aria-busy=false]')).toBeVisible();
	expect(await page.evaluate(() => window.scrollY)).toBe(scrollY);
});

test('a failed analysis offers another try and not a fix of the code before it', async ({page}) => {
	const api = await openWithTabs(page);
	const fix = page.locator('#fix-button');
	await expect(fix).toBeVisible();

	api.fail = true;
	await typeAtEnd(page, 'b');
	await expect(page.getByRole('alert')).toContainText('An error occurred.');
	await expect(fix).toBeHidden();

	// The old result is not taken for one of the new code after a reload either.
	await page.reload();
	await expect(page.getByRole('alert')).toBeVisible();
	await expect(page.locator('.cm-line').last()).toHaveText('// ab');
	await expect(fix).toBeHidden();

	api.fail = false;
	await page.getByRole('button', {name: 'Try again'}).click();
	await expect(page.getByRole('alert')).toBeHidden();
	await expect(page.getByRole('tab')).toHaveCount(4);
	await expect(fix).toBeVisible();
});

test('errors that are not on all versions say on which they are', async ({page}) => {
	await openWithTabs(page);
	await tab(page, 'PHP 7.4, 3 errors').click();
	await expect(row(page, ERROR_NOT_ON_NEWEST)).toContainText('Only on PHP 7.4 – 8.3');
	await expect(row(page, ERROR_ON_74)).toContainText('Only on PHP 7.4');
	// The versions with the syntax error cannot tell whether they would have this one.
	await expect(row(page, ERROR_EVERYWHERE)).not.toContainText('Only on');

	await tab(page, 'PHP 7.2 – 7.3, 1 error').click();
	await expect(row(page, SYNTAX_ERROR)).toContainText('Only on PHP 7.2 – 7.3');
});

test('the arrow keys move between the versions, which scroll into view on a phone', async ({page}) => {
	await page.setViewportSize({width: 375, height: 667});
	await openWithTabs(page);
	await tab(page, 'PHP 8.4 – 8.6, 1 error').focus();
	await page.keyboard.press('ArrowRight');
	await expect(tab(page, 'PHP 8.0 – 8.3, 2 errors')).toBeFocused();
	await expect(page.getByRole('tabpanel', {name: 'PHP 8.0 – 8.3, 2 errors'})).toBeVisible();

	await page.keyboard.press('End');
	await expect(tab(page, 'PHP 7.2 – 7.3, 1 error')).toBeFocused();
	await expect(tab(page, 'PHP 7.2 – 7.3, 1 error')).toBeInViewport({ratio: 1});
	await page.keyboard.press('ArrowRight');
	await expect(tab(page, 'PHP 8.4 – 8.6, 1 error')).toBeFocused();
	await expect(tab(page, 'PHP 8.4 – 8.6, 1 error')).toBeInViewport({ratio: 1});
});
