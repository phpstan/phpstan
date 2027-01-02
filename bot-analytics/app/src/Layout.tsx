import ko from '@tko/build.reference';
import type {Access} from './Access.ts';
import type {Analytics, RouteName} from './Analytics.ts';
import logo from './favicon.svg';
import {BotPage, BotsPage, OverviewPage} from './pages.tsx';

const pages: Record<RouteName, (analytics: Analytics) => JSX.Element> = {
	overview: OverviewPage,
	bots: BotsPage,
	bot: BotPage,
};

export function Layout(analytics: Analytics, access: Access): JSX.Element {
	// changes only with the page, so that a filter does not render it again
	const page = ko.pureComputed(() => analytics.router.currentRoute().name);

	return (
		<div class="mx-auto max-w-6xl px-4 py-5 sm:px-6">
			<header class="mb-5 flex flex-wrap items-center gap-x-6 gap-y-2">
				<div class="flex items-center gap-2.5">
					<img class="size-9" src={logo} alt="" />
					<span class="text-lg font-semibold tracking-tight">phpstan.org traffic</span>
				</div>
				<nav class="flex gap-1 text-sm font-medium">
					{NavigationLink(analytics, 'Overview', 'overview', ['overview'])}
					{NavigationLink(analytics, 'Bots', 'bots', ['bots', 'bot'])}
				</nav>
				<div class="ml-auto flex items-center gap-2">
					{ThemeSwitcher()}
					<button type="button" class="cursor-pointer rounded-md px-2 py-1 text-sm font-medium text-gray-600 hover:bg-gray-200 hover:text-gray-900" ko-click={() => void access.signOut()}>Sign out</button>
				</div>
			</header>
			{ko.pureComputed(() => {
				const error = analytics.error();

				return error === null ? null : ErrorMessage(analytics, error);
			})}
			<main
				class={ko.pureComputed(() => analytics.isLoading() || analytics.error() !== null ? 'opacity-60 transition-opacity delay-150' : '')}
				aria-busy={ko.pureComputed(() => String(analytics.isLoading()))}
			>
				{ko.pureComputed(() => {
					const name = page();

					return name === null ? NotFoundPage(analytics) : pages[name](analytics);
				})}
			</main>
			<footer class="mt-6 text-xs text-gray-500">
				Requests for pages, without assets and redirects. Days are in UTC.
			</footer>
		</div>
	);
}

function NavigationLink(analytics: Analytics, label: string, name: RouteName, activeFor: RouteName[]): JSX.Element {
	const isActive = ko.pureComputed(() => activeFor.some((active) => active === analytics.router.currentRoute().name));

	return (
		<a
			class={ko.pureComputed(() => `rounded-md px-2.5 py-1 ${isActive() ? 'bg-gray-200 text-gray-900' : 'text-gray-600 hover:text-gray-900'}`)}
			aria-current={ko.pureComputed(() => isActive() ? 'page' : undefined)}
			{...analytics.router.link(() => analytics.go(name))}
		>
			{label}
		</a>
	);
}

function ErrorMessage(analytics: Analytics, error: string): JSX.Element {
	return (
		<div role="alert" class="mb-4 flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">
			<span class="min-w-0 flex-1">{`The report could not be loaded. ${error}`}</span>
			<button type="button" class="cursor-pointer font-semibold hover:underline" ko-click={() => void analytics.load()}>Try again</button>
			<a class="font-semibold hover:underline" {...analytics.router.link(() => ({name: 'overview'}))}>Reset filters</a>
		</div>
	);
}

function NotFoundPage(analytics: Analytics): JSX.Element {
	return (
		<div class="py-20 text-center">
			<h1 class="text-2xl font-semibold">Nothing is here</h1>
			<a class="mt-2 inline-block text-indigo-600 hover:underline" {...analytics.router.link(() => ({name: 'overview'}))}>Go to the overview</a>
		</div>
	);
}

function ThemeSwitcher(): JSX.Element {
	return (
		<button
			type="button"
			class="cursor-pointer rounded-md p-1.5 text-gray-500 hover:bg-gray-200 hover:text-gray-900"
			aria-label="Switch between the light and the dark theme"
			ko-click={() => {
				const isDark = document.documentElement.classList.toggle('dark');
				localStorage.setItem('theme', isDark ? 'dark' : 'light');
			}}
		>
			<svg class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linejoin="round" d="M16.5 12.2A7 7 0 0 1 7.8 3.5a7 7 0 1 0 8.7 8.7Z" /></svg>
		</button>
	);
}
