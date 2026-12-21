import { Base } from './_tsx/Base';
import type { PageData } from './_tsx/eleventy';
import { Footer } from './_tsx/Footer';

export const data = {
	title: 'Playground',
	pageType: 'playground',
	permalink: '/try.html',
};

export function render(data: PageData) {
	return <Base
		title={data.title}
		pageType={data.pageType}
		mainMenu={data.mainMenu}
		script="/js/playground.ts"
	>
		<div class="content-playground">
			<span id="sectionTitle" class="hidden">Playground</span>
			<p class="mb-4 px-4 md:px-0 pt-4">Try out PHPStan and all of its features here in the editor. <a href="/" class="underline hover:no-underline">Learn more about PHPStan »</a></p>
			<div id="playground" class="mx-auto w-12 h-12 my-12">
				<div class="spinner"></div>
			</div>

			<div id="playground-footer" style="display: none">
				<Footer />
			</div>
		</div>
	</Base>;
}
