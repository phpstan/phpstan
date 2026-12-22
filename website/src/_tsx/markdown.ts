// The Markdown renderer of the site: Eleventy uses it for .md pages
// (.eleventy.js), templates for Markdown that comes from data.

import markdownIt from 'markdown-it';
import abbr from 'markdown-it-abbr';
import anchor from 'markdown-it-anchor';
import attrs from 'markdown-it-attrs';
import footnote from 'markdown-it-footnote';
import { createHighlighter, type ShikiTransformer } from 'shiki';
import php from 'shiki/langs/php.mjs';
import { codeThemes } from '../js/highlight';
import { withPhpDocs } from '../js/phpDocGrammar';
import { neon } from './neon';

const highlighter = await createHighlighter({
	themes: Object.values(codeThemes),
	langs: [withPhpDocs(php), 'yaml', 'bash', 'markdown', 'json', 'docker', 'ini', 'diff', neon],
});

/** Marks the lines a diff adds and removes; app.pcss shows the + and - before them. */
function diffLines(markers: string[]): ShikiTransformer {
	return {
		pre(node) {
			this.addClassToHast(node, 'has-diff');
		},
		line(node, line) {
			const kind = { '+': 'add', '-': 'remove' }[markers[line - 1]!];
			if (kind !== undefined) {
				this.addClassToHast(node, ['diff', kind]);
			}
		},
	};
}

/**
 * Highlights a code block as a `<pre>`. The language is one Shiki was loaded
 * with above, or `diff-` and one of them for a change to code: each line
 * starts with `+` (added), `-` (removed), or a space (unchanged).
 */
export function highlight(code: string, language: string): string {
	const isDiff = language.startsWith('diff-');
	const lang = isDiff ? language.slice('diff-'.length) : language;
	if (!highlighter.getLoadedLanguages().includes(lang)) {
		throw new Error(`Code block language "${language}" is not known, add it to src/_tsx/markdown.ts.`);
	}
	// PHP reads it as a part of a name, so copied code would not work
	const nonBreakingSpace = code.indexOf('\u00a0');
	if (nonBreakingSpace !== -1) {
		throw new Error(`Code block has a non-breaking space instead of a space: "${code.slice(Math.max(0, nonBreakingSpace - 30), nonBreakingSpace + 30)}"`);
	}
	let lines = code.replace(/\n$/, '').split('\n');
	const markers = lines.map((line) => isDiff && /^[-+ ]/.test(line) ? line[0]! : '');
	if (isDiff) {
		lines = lines.map((line, i) => line.slice(markers[i]!.length));
	}

	return highlighter.codeToHtml(lines.join('\n'), {
		lang,
		themes: codeThemes,
		transformers: isDiff ? [diffLines(markers)] : [],
	});
}

export const markdown = markdownIt({
	html: true,
	breaks: false,
	linkify: false,
	typographer: true,
	// a code block without a language is left as it is
	highlight: (code, language) => language === '' ? '' : highlight(code, language),
})
	.disable('code')
	.use(anchor, {
		level: 2,
		permalink: anchor.permalink.linkInsideHeader({
			class: 'header-anchor ml-1 text-gray-300 hover:text-black',
			symbol: '#',
			placement: 'after',
		}),
	})
	.use(footnote)
	.use(abbr)
	.use(attrs);
