import { Base } from './_tsx/Base';
import type { PageData } from './_tsx/eleventy';
import { Footer } from './_tsx/Footer';

export const data = {
	title: 'PHPStan 2.0 Elephpant & T-Shirt Sale',
	pageType: 'merch',
	permalink: '/merch.html',
};

export function render(data: PageData) {
	return <Base
		title={data.title}
		pageType={data.pageType}
		mainMenu={data.mainMenu}
		bgColor="background-color: #fefefe"
		socialImage="/images/og-merch-2024.jpg"
		script="/js/merch.ts"
	>
		<div class="content-merch mt-24" style="background-color: #fefefe">
			<div class="text-center">
				{/* <h2 class="text-base font-semibold text-indigo-600 tracking-wide uppercase">Merch</h2> */}
				<p class="mt-1 text-4xl font-extrabold text-gray-900 sm:text-5xl sm:tracking-tight lg:text-6xl">Celebrate PHPStan 2.0!</p>
				<p class="max-w-xl mt-5 mx-auto text-xl text-gray-500 px-4"><a href="/blog/phpstan-2-0-released-level-10-elephpants" class="underline hover:no-underline">PHPStan 2.0 is released</a>. Add PHPStan elephpant to your collection. Express your support by proudly wearing a&nbsp;PHPStan T-shirt. Put a&nbsp;PHPStan sticker on your laptop.</p>
			</div>

			<div id="merch" class="mx-auto w-12 h-12 my-12">
				<div class="spinner"></div>
			</div>

			<Footer />
		</div>
	</Base>;
}
