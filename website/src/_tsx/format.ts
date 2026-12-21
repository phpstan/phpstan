import { DomUtils, parseDocument } from 'htmlparser2';
import readingTimeOf from 'reading-time';

/** Page URLs are linked without .html, the server adds it. */
export function trimDotHtml(url: string): string {
	return url.endsWith('.html') ? url.slice(0, -'.html'.length) : url;
}

const dateFormat = new Intl.DateTimeFormat('en-US', { dateStyle: 'long', timeZone: 'UTC' });

/** Such as "December 21, 2026". */
export function formatDate(date: Date): string {
	return dateFormat.format(date);
}

const interactiveBlocks = ['line-chart', 'identifier-explorer', 'type-inference-demo'];

/**
 * The text of a post a reader reads from start to end: without the markup, and
 * without line charts with their data tables (src/js/LineChart.ts) and
 * click-through code examples (src/js/IdentifierExplorer.ts, src/js/TypeInferenceDemo.ts).
 */
function readText(html: string): string {
	const document = parseDocument(html);
	DomUtils.findAll((element) => interactiveBlocks.includes(element.attribs['class'] ?? ''), document.children)
		.forEach((element) => DomUtils.removeElement(element));

	return DomUtils.textContent(document);
}

/** The date and reading time of a blog post, such as "December 21, 2026 · 5 min read". */
export function postInfo(date: Date, html: string): string {
	return formatDate(date) + ' · ' + readingTimeOf(readText(html)).text;
}
