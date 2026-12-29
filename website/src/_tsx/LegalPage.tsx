import type { Children } from '@kitajs/html';
import { Base } from './Base';
import type { PageData } from './eleventy';
import { trimDotHtml } from './format';

interface Props {
	data: PageData;
	/** The page that this one belongs to. */
	parent: { title: string; href: string };
	/** The page's name in the breadcrumb. */
	breadcrumb: string;
	children: Children;
}

/** A legal page under a breadcrumb back to what it is about. */
export function LegalPage({ data, parent, breadcrumb, children }: Props) {
	return <Base title={data.title} pageType={data.pageType} mainMenu={data.mainMenu} script="/js/legal.ts">
		<nav class="flex mt-24" aria-label="Breadcrumb">
			<ol role="list" class="flex items-center space-x-4">
				<li>
					<div class="flex items-center">
						<a href={parent.href} class="text-sm font-medium text-gray-500 hover:text-gray-700" safe>{parent.title}</a>
					</div>
				</li>

				<li>
					<div class="flex items-center">
						<svg class="flex-shrink-0 h-5 w-5 text-gray-300" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
							<path d="M5.555 17.776l8-16 .894.448-8 16-.894-.448z" />
						</svg>
						<a href={trimDotHtml(data.page.url)} class="ml-4 text-sm font-medium text-gray-500 hover:text-gray-700" aria-current="page" safe>{breadcrumb}</a>
					</div>
				</li>
			</ol>
		</nav>

		<div class="content mt-16 max-w-[43rem]">
			{children}
		</div>
	</Base>;
}
