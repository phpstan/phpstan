import type {HighlighterCore} from 'shiki/core';
import {withPhpDocs} from './phpDocGrammar';

/**
 * The themes of all highlighted code on the site: the light one is inlined,
 * the dark one is in --shiki-dark variables that app.pcss switches to.
 * src/_tsx/markdown.ts highlights the code in pages with them at build time.
 */
export const codeThemes = {light: 'github-light-default', dark: 'github-dark-default'} as const;

const languages = {
	php: async () => withPhpDocs((await import('shiki/langs/php.mjs')).default),
	yaml: () => import('shiki/langs/yaml.mjs'),
};

let highlighter: Promise<HighlighterCore> | undefined;

/** Shiki in the browser, with only the grammars widgets ask for, loaded when first needed. */
export async function loadHighlighter(language: keyof typeof languages): Promise<HighlighterCore> {
	highlighter ??= (async () => {
		const [{createHighlighterCore}, {createJavaScriptRegexEngine}] = await Promise.all([import('shiki/core'), import('shiki/engine/javascript')]);

		return createHighlighterCore({
			themes: [import('shiki/themes/github-light-default.mjs'), import('shiki/themes/github-dark-default.mjs')],
			langs: [],
			engine: createJavaScriptRegexEngine(),
		});
	})();
	const loaded = await highlighter;
	if (!loaded.getLoadedLanguages().includes(language)) {
		await loaded.loadLanguage(languages[language]());
	}

	return loaded;
}

/** The code as a highlighted `<pre>`. */
export async function highlight(code: string, language: keyof typeof languages): Promise<string> {
	return (await loadHighlighter(language)).codeToHtml(code, {lang: language, themes: codeThemes});
}
