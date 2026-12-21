// Types for what Eleventy passes to .11ty.tsx and .11ty.ts templates. Eleventy
// does not ship these, so they describe this site's data cascade by hand.

/** Eleventy-supplied `page` variable. */
export interface Page {
	url: string;
	inputPath: string;
	filePathStem: string;
	fileSlug: string;
	date: Date;
}

export interface CollectionItem {
	url: string;
	date: Date;
	filePathStem: string;
	templateContent: string;
	data: {
		title: string;
		sitemapIgnore?: boolean;
	};
}

export interface Collections {
	all: CollectionItem[];
	blog: CollectionItem[];
	releases: CollectionItem[];
	guides: CollectionItem[];
	other: CollectionItem[];
}

export interface MenuItem {
	title: string;
	link: string;
	pageType: string;
}

export interface SidebarItem {
	title: string;
	link: string;
	external?: boolean;
}

export interface SidebarGroup {
	label?: string;
	items: SidebarItem[];
}

/** Global data from src/_data, available on every page. */
export interface GlobalData {
	page: Page;
	collections: Collections;
	mainMenu: MenuItem[];
	git: { branch: string };
	errorIdentifiers: ErrorIdentifier[];
	errorIdentifierGroups: ErrorIdentifierGroup[];
}

export interface PageData extends GlobalData {
	title: string;
	pageType: string;
}

/** Data of a page rendered with the sidebar. */
export interface SidebarPageData extends PageData {
	sectionTitle: string;
	sidebarGroups?: SidebarGroup[];
	sidebarItems?: SidebarItem[];
	sidebarOtherSections: SidebarItem[];
	searchKeywords?: string[];
}

/** Data of a Markdown page rendered by a layout. */
export interface LayoutData extends SidebarPageData {
	content: string;
}

export interface BlogPostData extends LayoutData {
	date: Date;
	socialImage?: string;
}

/** The documentation of an identifier, from errors/<identifier>.md. */
export interface ErrorIdentifierDoc {
	ignorable: boolean;
	feasible: boolean;
	unlikely: boolean;
	autofixable: boolean;
	shortDescription: string;
	/** Markdown. */
	content: string;
}

/** An identifier from src/_data/errorIdentifiers.ts. */
export interface ErrorIdentifier {
	identifier: string;
	prefix: string;
	rules: {
		ruleName: string;
		links: { repo: string; links: string[] }[];
	}[];
	doc?: ErrorIdentifierDoc | undefined;
}

/** An identifier in a group from src/_data/errorIdentifierGroups.ts. */
export interface ErrorIdentifierGroupItem {
	identifier: string;
	extensions: string[];
	ignorable: boolean;
	autofixable: boolean;
	shortDescription: string | null;
}

export interface ErrorIdentifierGroup {
	prefix: string;
	count: number;
	autofixableCount: number;
	extensions: string[];
	identifiers: ErrorIdentifierGroupItem[];
}
