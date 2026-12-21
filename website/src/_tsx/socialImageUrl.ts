import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { fixTypos } from 'typopo';
import { interFontFace, withBuildPage } from './buildBrowser';
import type { Page } from './eleventy';
import { formatDate } from './format';
import { renderSocialImageHtml } from './SocialImage';

const logo = 'data:image/png;base64,' + readFileSync('src/images/logo.png').toString('base64');

// Generated social images are cached by a hash of everything that affects
// their output: the template, the inlined font and logo, and the per-post
// title and date. The cache directory is persisted across CI runs, so only
// posts whose inputs changed are re-rendered.
const version = createHash('sha256')
	.update(readFileSync(new URL('./SocialImage.tsx', import.meta.url)))
	.update(interFontFace)
	.update(logo)
	.digest('hex');
const cacheDir = '.cache/social';

/** Renders the HTML to an 800x418 PNG. We wait for document.fonts so text never renders in a fallback face. */
function screenshot(html: string): Promise<Buffer> {
	return withBuildPage({ viewport: { width: 800, height: 418 } }, async (page) => {
		await page.setContent(html, { waitUntil: 'load' });
		await page.evaluate('document.fonts.ready.then(() => true)');
		return page.screenshot({ fullPage: true });
	});
}

/** Generates the social image of a blog post and returns its URL. */
export async function socialImageUrl(title: string, page: Page): Promise<string> {
	if (process.env.ELEVENTY_RUN_MODE === 'watch') {
		return '/images/logo-big.png';
	}
	const date = formatDate(page.date);
	const id = createHash('sha256')
		.update(version).update('\0').update(title).update('\0').update(date)
		.digest('hex');
	const cachePath = cacheDir + '/' + id + '.png';

	let image;
	if (existsSync(cachePath)) {
		image = readFileSync(cachePath);
	} else {
		image = await screenshot(renderSocialImageHtml({
			title: fixTypos(title, 'en-us'),
			date,
			fontFace: interFontFace,
			logo,
		}));
		mkdirSync(cacheDir, { recursive: true });
		writeFileSync(cachePath, image);
	}
	writeFileSync('tmp/images/social-' + page.fileSlug + '.png', image);

	return '/images/social-' + page.fileSlug + '.png';
}
