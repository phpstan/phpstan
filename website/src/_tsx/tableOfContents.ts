import { Element, Text } from 'domhandler';
import { DomUtils, parseDocument } from 'htmlparser2';

export interface TocEntry {
	/** `#` and the heading's id, as the heading's own anchor links to it. */
	href: string;
	/** Plain text, to be escaped. */
	text: string;
	/** The heading is code as a whole, such as the name of an option. */
	code: boolean;
	/** The h3 headings under an h2. */
	children: TocEntry[];
}

/** The h2 headings of a rendered page with their h3 headings nested, for an "On this page" list. */
export function extractToc(html: string): TocEntry[] {
	const document = parseDocument(html);
	const toc: TocEntry[] = [];
	for (const heading of DomUtils.findAll((element) => (element.name === 'h2' || element.name === 'h3') && element.attribs['id'] !== undefined, document.children)) {
		const anchor = DomUtils.findOne((element) => element.name === 'a' && (element.attribs['class'] ?? '').includes('header-anchor'), heading.children);
		// a line break in a heading separates words
		DomUtils.findAll((element) => element.name === 'br', heading.children).forEach((br) => DomUtils.replaceElement(br, new Text(' ')));
		const parts = heading.children.filter((child) => child !== anchor);
		const visibleParts = parts.filter((part) => !(part instanceof Text) || part.data.trim() !== '');
		const entry: TocEntry = {
			href: anchor?.attribs['href'] ?? `#${heading.attribs['id']}`,
			text: DomUtils.textContent(parts).replace(/\s+/g, ' ').trim(),
			code: visibleParts.length > 0 && visibleParts.every((part) => part instanceof Element && part.name === 'code'),
			children: [],
		};
		const parent = toc[toc.length - 1];
		if (heading.name === 'h3' && parent !== undefined) {
			parent.children.push(entry);
		} else {
			toc.push(entry);
		}
	}

	return toc;
}
