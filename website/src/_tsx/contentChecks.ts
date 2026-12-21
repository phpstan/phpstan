// Checks of the built pages for mistakes that Markdown renders without
// complaint: links to pages and headings that do not exist, and interactive
// examples (src/js/IdentifierExplorer.ts, src/js/TypeInferenceDemo.ts) whose
// data does not fit their code. .eleventy.js runs them after every build.

import { existsSync } from 'node:fs';
import { join, relative } from 'node:path';
import { DomUtils, parseDocument } from 'htmlparser2';

type Document = ReturnType<typeof parseDocument>;
type Element = ReturnType<typeof DomUtils.getElementsByTagName>[number];

/** A page Eleventy wrote, as in the results of its 'eleventy.after' event. */
export interface BuiltPage {
	url: string;
	inputPath: string;
	outputPath: string | false;
	content: string;
}

const siteUrl = 'https://phpstan.org';

/** Paths the server answers without a file: playground snippets, which the server serves with try.html. */
const serverRoutes = [/^\/r\/[\da-f-]+$/];

function byClass(document: Document, className: string): Element[] {
	return DomUtils.findAll((element) => element.attribs.class?.split(/\s+/).includes(className) === true, document.children);
}

function codeLineCount(container: Element): number | undefined {
	const code = DomUtils.findOne((element) => element.name === 'code' && element.parent !== null && DomUtils.getName(element.parent as Element) === 'pre', [container]);
	return code === null ? undefined : DomUtils.textContent(code).replace(/\n$/, '').split('\n').length;
}

/** Links within the site that lead to no page, file, or heading. */
function checkLinks(pages: Map<string, { page: BuiltPage; document: Document }>, outputDir: string): string[] {
	const problems: string[] = [];
	const anchors = new Map<string, Set<string>>();
	const anchorsOf = (file: string): Set<string> => {
		let ids = anchors.get(file);
		if (ids === undefined) {
			ids = new Set(DomUtils.findAll((element) => true, pages.get(file)!.document.children).flatMap((element) => [element.attribs.id, element.attribs.name]).filter((id) => id !== undefined));
			anchors.set(file, ids);
		}
		return ids;
	};

	for (const [file, { page, document }] of pages) {
		const broken = new Set<string>();
		for (const element of DomUtils.findAll((element) => element.attribs.href !== undefined || element.attribs.src !== undefined, document.children)) {
			const link = element.attribs.href ?? element.attribs.src!;
			const url = link.startsWith(siteUrl + '/') ? link.slice(siteUrl.length) : link;
			if (!url.startsWith('/') && !url.startsWith('#')) {
				continue;
			}
			if (url.startsWith('//')) {
				continue;
			}
			const [path = '', fragment] = url.split('#', 2) as [string, string | undefined];
			if (serverRoutes.some((route) => route.test(path))) {
				continue;
			}
			const pathname = decodeURIComponent(path.split('?')[0]!).replace(/^\//, '');
			const target = path === ''
				? file
				: [pathname, `${pathname}.html`, join(pathname, 'index.html')].find((candidate) => pages.has(candidate) || (candidate !== '' && existsSync(join(outputDir, candidate))));
			if (target === undefined) {
				broken.add(`${link} leads to no page or file`);
			} else if (fragment !== undefined && fragment !== '' && pages.has(target)) {
				const ids = anchorsOf(target);
				if (!ids.has(fragment) && !ids.has(decodeURIComponent(fragment))) {
					broken.add(`${link} leads to no heading or element with id "${decodeURIComponent(fragment)}"`);
				}
			}
		}
		problems.push(...[...broken].map((problem) => `${where(page)}: ${problem}`));
	}

	return problems;
}

/** Each example names a known identifier and the errors in it are on lines of its code. */
function checkIdentifierExplorers(document: Document, knownIdentifiers: Set<string>): string[] {
	const problems: string[] = [];
	for (const explorer of byClass(document, 'identifier-explorer')) {
		for (const example of DomUtils.findAll((element) => element.attribs['data-identifier'] !== undefined, [explorer])) {
			const identifier = example.attribs['data-identifier']!;
			if (!knownIdentifiers.has(identifier)) {
				problems.push(`identifier explorer: unknown identifier "${identifier}"`);
			}
			const lines = codeLineCount(example);
			if (lines === undefined) {
				problems.push(`identifier explorer: example "${identifier}" has no code block`);
				continue;
			}
			for (const item of DomUtils.getElementsByTagName('li', example)) {
				const code = DomUtils.getElementsByTagName('code', item)[0];
				const errorIdentifier = code === undefined ? identifier : DomUtils.textContent(code);
				if (!knownIdentifiers.has(errorIdentifier)) {
					problems.push(`identifier explorer: example "${identifier}" lists an error with unknown identifier "${errorIdentifier}"`);
				}
				const line = /^\s*Line (\d+):/.exec(DomUtils.textContent(item))?.[1];
				if (line === undefined || Number(line) > lines) {
					problems.push(`identifier explorer: example "${identifier}" lists an error ${line === undefined ? 'without "Line <number>:"' : `on line ${line}, the code has ${lines}`}`);
				}
			}
		}
	}

	return problems;
}

interface Scenario {
	id: string;
	toggles: number[];
	defaults: boolean[];
	probes: { line: number }[];
	results: { types: unknown[]; errors: { line: number; identifier: string }[] }[];
}

/** The configuration of each scenario fits its code: see the description in src/js/TypeInferenceDemo.ts. */
function checkTypeInferenceDemos(document: Document, knownIdentifiers: Set<string>): string[] {
	const problems: string[] = [];
	for (const demo of byClass(document, 'type-inference-demo')) {
		const config = DomUtils.findOne((element) => element.name === 'script' && element.attribs.type === 'application/json', [demo]);
		if (config === null) {
			problems.push('type inference demo: no <script type="application/json"> with the scenarios');
			continue;
		}
		let scenarios: Scenario[];
		try {
			scenarios = JSON.parse(DomUtils.textContent(config)) as Scenario[];
		} catch (error) {
			problems.push(`type inference demo: the scenarios are not valid JSON: ${(error as Error).message}`);
			continue;
		}
		for (const scenario of scenarios) {
			const at = `type inference demo: scenario "${scenario.id}"`;
			const container = DomUtils.findOne((element) => element.attribs['data-scenario'] === scenario.id, [demo]);
			const lines = container === null ? undefined : codeLineCount(container);
			if (lines === undefined) {
				problems.push(`${at} has no code block in <div data-scenario="${scenario.id}">`);
				continue;
			}
			const lineProblem = (what: string, line: number) => line < 1 || line > lines ? [`${at}: ${what} is on line ${line}, the code has ${lines}`] : [];
			if (scenario.defaults.length !== scenario.toggles.length) {
				problems.push(`${at}: ${scenario.toggles.length} toggles but ${scenario.defaults.length} defaults`);
			}
			if (scenario.results.length !== 2 ** scenario.toggles.length) {
				problems.push(`${at}: ${scenario.toggles.length} toggles need ${2 ** scenario.toggles.length} results, one for each combination, it has ${scenario.results.length}`);
			}
			problems.push(...scenario.toggles.flatMap((line) => lineProblem('a toggle', line)));
			problems.push(...scenario.probes.flatMap((probe) => lineProblem('a probe', probe.line)));
			scenario.results.forEach((result, index) => {
				if (result.types.length !== scenario.probes.length) {
					problems.push(`${at}: result ${index} has ${result.types.length} types for ${scenario.probes.length} probes`);
				}
				for (const error of result.errors) {
					problems.push(...lineProblem(`an error of result ${index}`, error.line));
					if (!knownIdentifiers.has(error.identifier)) {
						problems.push(`${at}: result ${index} has an error with unknown identifier "${error.identifier}"`);
					}
				}
			});
		}
	}

	return problems;
}

function where(page: BuiltPage): string {
	return `${page.url} (${page.inputPath.replace(/^\.\//, '')})`;
}

/** Problems in the built HTML pages, each prefixed with the page and the file it comes from. */
export function checkPages(results: BuiltPage[], outputDir: string, knownIdentifiers: Set<string>): string[] {
	const pages = new Map(results
		.filter((page): page is BuiltPage & { outputPath: string } => page.outputPath !== false && page.outputPath.endsWith('.html'))
		.map((page) => [relative(outputDir, page.outputPath), { page, document: parseDocument(page.content) }]));

	return [
		...checkLinks(pages, outputDir),
		...[...pages.values()].flatMap(({ page, document }) => [
			...checkIdentifierExplorers(document, knownIdentifiers),
			...checkTypeInferenceDemos(document, knownIdentifiers),
		].map((problem) => `${where(page)}: ${problem}`)),
	];
}
