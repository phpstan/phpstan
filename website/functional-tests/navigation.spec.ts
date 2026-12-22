import {test, expect} from '@playwright/test';

// A short section: the next heading is on the screen too when the link is followed.
test('the list of headings marks the section a link in it leads to', async ({page}) => {
	await page.goto('/config-reference');
	const link = page.locator('aside [data-toc]').getByRole('link', {name: 'Stub files', exact: true});
	await link.click();
	await expect(page.getByRole('heading', {name: 'Stub files'})).toBeInViewport();
	await expect(link).toHaveAttribute('aria-current', 'location');
	await expect(page.locator('aside [data-toc] [aria-current]')).toHaveCount(1);
});

test('the menu on a phone opens at the current page and Escape closes it', async ({page}) => {
	await page.setViewportSize({width: 375, height: 667});
	await page.goto('/error-identifiers/variable.undefined');
	const button = page.getByRole('button', {name: 'Menu'});
	await button.click();
	await expect(button).toHaveAttribute('aria-expanded', 'true');
	const menu = page.locator('#main-menu-panel');
	await expect(menu.getByRole('link', {name: 'variable.*'})).toBeInViewport();

	await page.getByRole('searchbox', {name: 'Filter groups of error identifiers'}).fill('argument.type');
	await expect(menu.getByRole('link', {name: 'argument.*'})).toBeInViewport();
	await expect(menu.getByRole('link', {name: 'variable.*'})).toBeHidden();

	await page.keyboard.press('Escape');
	await expect(menu).toBeHidden();
	await expect(button).toBeFocused();
	await expect(button).toHaveAttribute('aria-expanded', 'false');
});
