// The editors' light and dark themes: GitHub's, in the colors Shiki's github-light-default
// and github-dark-default give PHP in the code blocks of the rest of the site (src/js/highlight.ts).

import {EditorView} from '@codemirror/view';
import {Extension} from '@codemirror/state';
import {HighlightStyle, syntaxHighlighting} from '@codemirror/language';
import {tags as t} from '@lezer/highlight';

interface Palette {
	background: string;
	foreground: string;
	lineNumber: string;
	border: string;
	selection: string;
	selectionMatch: string;
	tooltip: string;
	fold: string;
	keyword: string;
	constant: string;
	function: string;
	string: string;
	className: string;
	comment: string;
}

const light: Palette = {
	background: '#ffffff',
	foreground: '#1f2328',
	lineNumber: '#59636e',
	border: '#d1d9e0',
	selection: '#54aeff66',
	selectionMatch: '#4ac26b40',
	tooltip: '#ffffff',
	fold: '#818b981f',
	keyword: '#cf222e',
	constant: '#0550ae',
	function: '#6639ba',
	string: '#0a3069',
	className: '#953800',
	comment: '#59636e',
};

const dark: Palette = {
	background: '#0d1117',
	foreground: '#f0f6fc',
	lineNumber: '#9198a1',
	border: '#3d444d',
	selection: '#388bfd66',
	selectionMatch: '#3fb95040',
	tooltip: '#151b23',
	fold: '#656c761f',
	keyword: '#ff7b72',
	constant: '#79c0ff',
	function: '#d2a8ff',
	string: '#a5d6ff',
	className: '#ffa657',
	comment: '#9198a1',
};

function githubTheme(colors: Palette, isDark: boolean): Extension {
	return [
		EditorView.theme({
			'&': {color: colors.foreground, backgroundColor: colors.background},
			'&.cm-editor': {borderColor: colors.border},
			'.cm-content': {caretColor: colors.foreground},
			'.cm-cursor, .cm-dropCursor': {borderLeftColor: colors.foreground},
			'&.cm-focused > .cm-scroller > .cm-selectionLayer .cm-selectionBackground, .cm-selectionBackground, .cm-content ::selection': {backgroundColor: colors.selection},
			'.cm-selectionMatch': {backgroundColor: colors.selectionMatch},
			'&.cm-focused .cm-matchingBracket': {backgroundColor: colors.selectionMatch, outline: 'none'},
			'.cm-gutters': {backgroundColor: colors.background, color: colors.lineNumber, border: 'none'},
			'.cm-tooltip': {backgroundColor: colors.tooltip, color: colors.foreground, border: `1px solid ${colors.border}`},
			'.cm-collapsedLines': {backgroundColor: colors.fold, backgroundImage: 'none', color: colors.lineNumber},
		}, {dark: isDark}),
		syntaxHighlighting(HighlightStyle.define([
			{tag: [t.keyword, t.modifier, t.operator, t.operatorKeyword, t.processingInstruction], color: colors.keyword},
			{tag: [t.name, t.typeName, t.namespace, t.number, t.bool, t.null, t.atom], color: colors.constant},
			{tag: [t.function(t.variableName), t.function(t.propertyName), t.function(t.definition(t.variableName))], color: colors.function},
			{tag: t.definition(t.className), color: colors.className},
			{tag: [t.string, t.special(t.string)], color: colors.string},
			{tag: t.comment, color: colors.comment},
			{tag: [t.variableName, t.propertyName, t.special(t.propertyName), t.labelName, t.punctuation, t.separator], color: colors.foreground},
		])),
	];
}

export const githubLight = githubTheme(light, false);
export const githubDark = githubTheme(dark, true);

/** The theme the page is in now. */
export function currentGithubTheme(): Extension {
	return document.documentElement.classList.contains('dark') ? githubDark : githubLight;
}
