import { Base } from './_tsx/Base';
import type { PageData } from './_tsx/eleventy';
import { Footer } from './_tsx/Footer';

// Built together with the form on /sponsor (see sponsor.11ty.tsx).
const isPublished = (process.env.SPONSOR_API_URL ?? '') !== '';

export const data = {
	permalink: isPublished ? '/sponsor/manage.html' : false,
	title: 'Manage your sponsorship',
	pageType: 'sponsor',
	eleventyExcludeFromCollections: true,
};

export function render(data: PageData) {
	return <Base
		title={data.title}
		pageType={data.pageType}
		mainMenu={data.mainMenu}
		background="bg-gray-50"
		script="/js/sponsor.ts"
		noindex
	>
		<div class="px-6 mt-24 mb-24 lg:px-8">
			<div class="mx-auto max-w-xl text-base">
				<div id="sponsor-portal" class="mx-auto w-12 h-12">
					<div class="spinner"></div>
				</div>
			</div>
		</div>

		<Footer />
	</Base>;
}
