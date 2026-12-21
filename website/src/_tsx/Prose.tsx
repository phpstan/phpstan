// Documentation elements written in templates that look like the ones the
// Markdown renderer (markdown.ts) makes in .md pages.

import { escapeHtml } from '@kitajs/html';
import { highlight } from './markdown';

/** A heading with a link to itself. */
export function H2({ children }: { children: string }) {
	const id = encodeURIComponent(children.trim().toLowerCase().replace(/\s+/g, '-'));
	return <h2 id={id} tabindex="-1">{escapeHtml(children)} <a class="header-anchor ml-1 text-gray-300 hover:text-black" href={`#${id}`}>#</a></h2>;
}

/** Code highlighted by Shiki, which escapes it. */
export function CodeBlock({ language, code }: { language: string; code: string }) {
	return highlight(code, language);
}
