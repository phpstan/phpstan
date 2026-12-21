// Every error identifier PHPStan and its extensions report, from
// src/errorsIdentifiers.json (made by identifier-extractor/), with its
// documentation from errors/<identifier>.md (see errors/CLAUDE.md).

import matter from 'gray-matter';
import { readdir, readFile } from 'node:fs/promises';
import type { ErrorIdentifier, ErrorIdentifierDoc } from '../_tsx/eleventy';

const errorsDir = new URL('../../errors/', import.meta.url);

/** Rule class => repository => links to where the rule reports the identifier. */
type Extracted = Record<string, Record<string, Record<string, string[]>>>;

/** The front matter keys of a documentation file and the type of each. */
const frontMatter = {
	title: 'string',
	shortDescription: 'string',
	ignorable: 'boolean',
	feasible: 'boolean',
	unlikely: 'boolean',
	autofixable: 'boolean',
} as const;

/** Reads errors/<identifier>.md, and fails on front matter errors/CLAUDE.md does not allow. */
async function readDoc(identifier: string): Promise<ErrorIdentifierDoc> {
	const file = `errors/${identifier}.md`;
	const { data, content } = matter(await readFile(new URL(`${identifier}.md`, errorsDir), 'utf8'));
	const problems: string[] = [];
	for (const [key, value] of Object.entries(data)) {
		if (!(key in frontMatter)) {
			problems.push(`unknown key "${key}", expected one of: ${Object.keys(frontMatter).join(', ')}`);
		} else if (typeof value !== frontMatter[key as keyof typeof frontMatter]) {
			problems.push(`"${key}" must be a ${frontMatter[key as keyof typeof frontMatter]}, not ${JSON.stringify(value)}`);
		}
	}
	if (data.title !== identifier) {
		problems.push(`"title" must be "${identifier}"`);
	}
	if (typeof data.shortDescription !== 'string' || !/\S[.!?]$/.test(data.shortDescription)) {
		problems.push('"shortDescription" must be one sentence ending with a period');
	}
	if (problems.length > 0) {
		throw new Error(`${file}: ${problems.join('; ')}`);
	}

	return {
		ignorable: data.ignorable !== false,
		feasible: data.feasible !== false,
		unlikely: data.unlikely === true,
		autofixable: data.autofixable === true,
		shortDescription: data.shortDescription,
		content,
	};
}

export default async function errorIdentifiers(): Promise<ErrorIdentifier[]> {
	const extracted = JSON.parse(await readFile(new URL('../errorsIdentifiers.json', import.meta.url), 'utf8')) as Extracted;
	const documented = new Set((await readdir(errorsDir)).filter((file) => file.endsWith('.md') && file !== 'CLAUDE.md').map((file) => file.slice(0, -'.md'.length)));
	const unknown = [...documented].filter((identifier) => !(identifier in extracted));
	if (unknown.length > 0) {
		throw new Error(`errors/ documents identifiers src/errorsIdentifiers.json does not have, so their pages would not be built: ${unknown.map((identifier) => `${identifier}.md`).join(', ')}`);
	}

	return Promise.all(Object.entries(extracted).map(async ([identifier, rules]) => ({
		identifier,
		prefix: identifier.split('.')[0]!,
		rules: Object.entries(rules).map(([ruleName, repos]) => ({
			ruleName,
			links: Object.entries(repos).map(([repo, links]) => ({ repo, links })),
		})),
		doc: documented.has(identifier) ? await readDoc(identifier) : undefined,
	})));
}
