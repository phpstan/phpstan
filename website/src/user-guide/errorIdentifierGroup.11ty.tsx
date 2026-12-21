import { ErrorIdentifierBadges } from '../_tsx/ErrorIdentifierBadges';
import type { ErrorIdentifierGroup, SidebarPageData } from '../_tsx/eleventy';
import { Sidebar } from '../_tsx/Sidebar';

type Data = SidebarPageData & { group: ErrorIdentifierGroup };

export const data = {
	pagination: {
		data: 'errorIdentifierGroups',
		size: 1,
		alias: 'group',
	},
	permalink: (data: Data) => `/error-identifiers/${data.group.prefix}.html`,
	pageType: 'documentation',
	layout: null,
	eleventyComputed: {
		title: (data: Data) => `Error Identifiers: ${data.group.prefix}.*`,
	},
	sectionTitle: 'User Guide',
};

export function render(data: Data) {
	const { group } = data;
	return <Sidebar
		data={data}
		heading={null}
		editUrl={null}
		description={`All PHPStan error identifiers in the ${group.prefix}.* group. Browse ${group.count} error identifiers and learn how to fix them.`}
		script="/js/error-identifier-detail.ts"
	>
		<p class="mb-4"><a href="/error-identifiers">&larr; Back to all error identifiers</a></p>

		<h1 class="leading-tight" safe>Error Identifiers: {group.prefix}.*</h1>

		<p>There {group.count === 1 ? 'is' : 'are'} {group.count} error {group.count === 1 ? 'identifier' : 'identifiers'} in the <strong safe>{group.prefix}.*</strong> group:</p>

		<ul class="list-none pl-0 space-y-3">
			{group.identifiers.map((item) => <li>
				<div>
					<a href={`/error-identifiers/${item.identifier}`} safe>{item.identifier}</a>
					<ErrorIdentifierBadges item={item} />
				</div>
				{item.shortDescription !== null && <div class="text-sm text-gray-500" safe>{item.shortDescription}</div>}
			</li>)}
		</ul>
	</Sidebar>;
}
