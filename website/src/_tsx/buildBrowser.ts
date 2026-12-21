// Build-time headless browser (Playwright), shared by Mermaid diagram
// rendering, line chart placeholders (.eleventy.js), and social images
// (socialImageUrl.ts). Launched when first needed, reused across the build,
// and closed when the build (or each watch rebuild) finishes via the
// 'eleventy.after' hook, or when no page has been open for a second. This
// replaces two separate, fragile browser stacks -- headless-mermaid (an
// abandoned package bundling an obsolete puppeteer whose Chromium download
// path Google retired) and capture-website (a second puppeteer) -- each of
// which pulled in its own Chromium and was a recurring source of CI breakage.

import { chromium, type Browser, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

let browserPromise: Promise<Browser> | null = null;
let openPages = 0;
let idleTimer: NodeJS.Timeout | undefined;

export async function closeBuildBrowser(): Promise<void> {
	clearTimeout(idleTimer);
	if (browserPromise !== null) {
		const browser = await browserPromise;
		browserPromise = null;
		await browser.close();
	}
}

/**
 * Runs `use` with a new page of the browser and closes the page after it.
 * The browser also closes after a second without open pages: a build that
 * fails never gets to 'eleventy.after', and the browser would keep it running.
 */
export async function withBuildPage<T>(options: Parameters<Browser['newPage']>[0], use: (page: Page) => Promise<T>): Promise<T> {
	clearTimeout(idleTimer);
	openPages++;
	try {
		browserPromise ??= chromium.launch({ args: ['--no-sandbox'] });
		const page = await (await browserPromise).newPage(options);
		try {
			return await use(page);
		} finally {
			await page.close();
		}
	} finally {
		openPages--;
		if (openPages === 0) {
			idleTimer = setTimeout(() => void closeBuildBrowser(), 1000);
		}
	}
}

/**
 * @font-face rules of Inter with the font inlined, for pages rendered in the
 * build browser without network access. Latin scripts cover the headings.
 * font-display: block so text never renders in a fallback face during capture.
 */
export const interFontFace = ['latin', 'latin-ext'].map((subset) => {
	const file = fileURLToPath(import.meta.resolve(`@fontsource-variable/inter/files/inter-${subset}-wght-normal.woff2`));
	const base64 = readFileSync(file).toString('base64');
	return "@font-face {\n"
		+ "\tfont-family: 'Inter Variable';\n"
		+ "\tfont-style: normal;\n"
		+ "\tfont-weight: 100 900;\n"
		+ "\tfont-display: block;\n"
		+ "\tsrc: url('data:font/woff2;base64," + base64 + "') format('woff2');\n"
		+ "}";
}).join("\n");
