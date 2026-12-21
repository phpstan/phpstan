// The error identifiers by their prefix, for src/user-guide/error-identifiers.11ty.tsx
// and the group pages. Identifiers that are never reported in practice are left out.

import type { ErrorIdentifierGroup, ErrorIdentifierGroupItem } from '../_tsx/eleventy';
import errorIdentifiers from './errorIdentifiers';

export default async function errorIdentifierGroups(): Promise<ErrorIdentifierGroup[]> {
	const groups = new Map<string, ErrorIdentifierGroupItem[]>();
	for (const { identifier, prefix, rules, doc } of await errorIdentifiers()) {
		if (doc !== undefined && (!doc.feasible || doc.unlikely)) {
			continue;
		}
		const repos = new Set(rules.flatMap((rule) => rule.links.map((link) => link.repo)));
		groups.set(prefix, [...groups.get(prefix) ?? [], {
			identifier,
			// only identifiers that phpstan-src never reports need an extension installed
			extensions: repos.has('phpstan/phpstan-src') ? [] : [...repos].map((repo) => repo.replace('phpstan/', '')).sort(),
			ignorable: doc?.ignorable ?? true,
			autofixable: doc?.autofixable ?? false,
			shortDescription: doc?.shortDescription ?? null,
		}]);
	}

	return [...groups]
		.sort(([a], [b]) => a.localeCompare(b))
		.map(([prefix, items]) => ({
			prefix,
			count: items.length,
			autofixableCount: items.filter((item) => item.autofixable).length,
			// set when the whole group comes from extensions, such as phpunit.*
			extensions: items.every((item) => item.extensions.length > 0)
				? [...new Set(items.flatMap((item) => item.extensions))].sort()
				: [],
			identifiers: items.sort((a, b) => a.identifier.localeCompare(b.identifier)),
		}));
}
