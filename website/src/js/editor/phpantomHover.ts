import {hoverTooltip} from '@codemirror/view';
import markdownit, {type MarkdownIt} from 'markdown-it';
import type {HighlighterCore} from 'shiki/core';
import {codeThemes, loadHighlighter} from '../highlight';
import {phpantomLsp, PHP_URI} from '../phpantom/lspClient';
import {isXRayActive} from './xray';

// PHPantom returns LSP hover as Markdown (fenced ```php blocks for signatures,
// prose for docblock descriptions). Render it properly, with the PHP code
// blocks highlighted by Shiki like the code on the rest of the site.
let md: MarkdownIt | null = null;
function markdown(highlighter: HighlighterCore): MarkdownIt {
	md ??= markdownit({
		html: false,
		linkify: true,
		highlight: (str, lang) => {
			if (lang !== 'php') {
				return '';
			}
			// Drop the redundant leading `<?php` PHPantom prepends to signatures.
			const code = str.replace(/^<\?php\n/, '').replace(/\n$/, '');

			return highlighter.codeToHtml(code, {lang: 'php', themes: codeThemes});
		},
	});
	return md;
}

interface LspHover {
	contents?: {value?: string} | string;
}

interface HoverParams {
	textDocument: {uri: string};
	position: {line: number; character: number};
}

// Live hover backed by PHPantom-in-wasm, over the shared LSP client. Separate
// from the PHPStan error hover (editor/hover.ts) — both tooltip sources coexist.
// We render hover ourselves (rather than lsp-client's hoverTooltips) to get
// highlighted code blocks.
export const phpantomHover = hoverTooltip(async (view, pos) => {
	if (isXRayActive(view.state)) {
		return null;
	}
	const doc = view.state.doc;
	const line = doc.lineAt(pos);

	let hover: LspHover | null;
	try {
		hover = await phpantomLsp.request<HoverParams, LspHover | null>('textDocument/hover', {
			textDocument: {uri: PHP_URI},
			position: {line: line.number - 1, character: pos - line.from},
		});
	} catch {
		return null;
	}
	if (!hover) {
		return null;
	}

	const value = typeof hover.contents === 'string' ? hover.contents : hover.contents?.value;
	if (!value) {
		return null;
	}

	const html = markdown(await loadHighlighter('php')).render(value);

	return {
		pos,
		above: true,
		create() {
			const dom = document.createElement('div');
			dom.className = 'cm-phpantom-hover';
			dom.innerHTML = html;
			return {dom};
		},
	};
});
