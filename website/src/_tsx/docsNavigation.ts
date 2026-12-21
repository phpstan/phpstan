// The documentation as one navigation tree: its five sections and the pages
// of each, read from the sidebars in the sections' directory data files.

import configReference from '../config-reference.json' with { type: 'json' };
import developingExtensions from '../developing-extensions/developing-extensions.json' with { type: 'json' };
import userGuide from '../user-guide/user-guide.json' with { type: 'json' };
import writingPhpCode from '../writing-php-code/writing-php-code.json' with { type: 'json' };
import type { SidebarGroup, SidebarItem, SidebarPageData } from './eleventy';
import { trimDotHtml } from './format';

export interface DocsSection {
	key: 'user-guide' | 'config-reference' | 'writing-php-code' | 'developing-extensions' | 'error-identifiers';
	title: string;
	/** The page a link to the section opens. */
	link: string;
	/** A single long page, with no navigation of its own on the left. */
	singlePage: boolean;
	/** Empty for error identifiers, whose navigation is the list of their groups. */
	groups: SidebarGroup[];
}

/** Every documentation section and its pages, in reading order. */
export const docsSections: DocsSection[] = [
	{
		key: 'user-guide',
		title: 'User Guide',
		link: '/user-guide/getting-started',
		singlePage: false,
		groups: userGuide.sidebarGroups,
	},
	{
		key: 'config-reference',
		title: 'Config Reference',
		link: '/config-reference',
		singlePage: true,
		groups: [{ items: configReference.sidebarItems }],
	},
	{
		key: 'writing-php-code',
		title: 'Writing PHP Code',
		link: '/writing-php-code/phpdocs-basics',
		singlePage: false,
		groups: [{ items: writingPhpCode.sidebarItems }],
	},
	{
		key: 'developing-extensions',
		title: 'Developing Extensions',
		link: '/developing-extensions/extension-types',
		singlePage: false,
		groups: developingExtensions.sidebarGroups,
	},
	{
		key: 'error-identifiers',
		title: 'Error Identifiers',
		link: '/error-identifiers',
		singlePage: false,
		groups: [],
	},
];

export interface DocsLocation {
	section: DocsSection;
	/** The sidebar group of the page, when the section has labelled groups. */
	group?: SidebarGroup;
	/** The sidebar item of the page; pages of error identifiers have none. */
	item?: SidebarItem;
	prev?: SidebarItem;
	next?: SidebarItem;
}

/** Where a documentation page is in the navigation. */
export function locateDocsPage(data: SidebarPageData): DocsLocation {
	const url = trimDotHtml(data.page.url);
	for (const section of docsSections) {
		const pages = section.groups.flatMap((group) => group.items).filter((item) => item.link.startsWith('/') && !item.external);
		const index = section.singlePage ? -1 : pages.findIndex((item) => item.link === url);
		if (index !== -1) {
			return {
				section,
				group: section.groups.find((group) => group.items.includes(pages[index]!)),
				item: pages[index],
				prev: pages[index - 1],
				next: pages[index + 1],
			};
		}
	}

	// the single-page section, error identifiers, and a page no sidebar lists (the deprecated Autoloading page)
	return { section: docsSections.find((section) => url === section.link || url.startsWith(`/${section.key}/`)) ?? docsSections[0]! };
}
