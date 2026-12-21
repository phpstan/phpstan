import type { GlobalData } from './_tsx/eleventy';
import { trimDotHtml } from './_tsx/format';

export const data = {
	permalink: '/pages.json',
};

/** Titles of all pages by URL, for the search. */
export function render(data: GlobalData) {
	return JSON.stringify(Object.fromEntries(data.collections.all.map((page) => [trimDotHtml(page.url), page.data.title])));
}
