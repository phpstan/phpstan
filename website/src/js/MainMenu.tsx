import ko from '@tko/build.reference';
import {MainMenuViewModel} from './MainMenuViewModel';
import {closeListsOnNavigation, initPageToc, revealCurrentNavItem} from './pageToc';
import {bindElement, mount, mountComponent} from './tsx';

// The navigation and footer of every page. Their links are rendered by
// Eleventy, so the menu that shows and hides them only gets bindings; the
// controls are TSX, and the theme switcher is a component.
export function initMainMenu(): MainMenuViewModel {
	const menu = new MainMenuViewModel();
	const mainMenuClosed = ko.pureComputed(() => !menu.mainMenuOpen());

	mount('main-menu-button', (
		<button type="button" id="main-menu-button" aria-label="Menu" aria-controls="main-menu-panel" ko-attr={{'aria-expanded': ko.pureComputed(() => menu.mainMenuOpen() ? 'true' : 'false')}} ko-click={() => menu.toggleMainMenu()} class="ml-2 inline-flex h-11 w-11 items-center justify-center rounded-md text-gray-500 hover:bg-gray-100 hover:text-gray-900 transition duration-150 ease-in-out">
			<svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24" aria-hidden="true">
				<path ko-css={{hidden: menu.mainMenuOpen, 'inline-flex': mainMenuClosed}} class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
				<path ko-css={{hidden: mainMenuClosed, 'inline-flex': menu.mainMenuOpen}} class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
			</svg>
		</button>
	));
	bindElement('main-menu-panel', {css: {block: menu.mainMenuOpen, hidden: mainMenuClosed}});
	menu.mainMenuOpen.subscribe((open) => {
		if (open) {
			revealCurrentNavItem();
		}
	});
	document.addEventListener('keydown', (event) => {
		// Escape in the search dialog closes the dialog only
		const inSearch = event.target instanceof Element && event.target.closest('.DocSearch-Container') !== null;
		if (event.key === 'Escape' && menu.mainMenuOpen() && !inSearch) {
			menu.toggleMainMenu();
			document.getElementById('main-menu-button')?.focus();
		}
	});
	initIdentifierGroupFilter();

	mountComponent('theme-switcher', ThemeSwitcher);

	initPageToc();
	revealCurrentNavItem();
	closeListsOnNavigation();

	return menu;
}

// The field above the groups of error identifiers in the menu (DocsPage.tsx). It takes a whole identifier too: argument.type finds argument.*
function initIdentifierGroupFilter(): void {
	const query = ko.observable('');
	const groups = Array.from(document.querySelectorAll<HTMLElement>('#main-menu-panel [data-identifier-group]'));
	const prefixOf = (group: HTMLElement): string => (group.dataset.identifierGroup ?? '').toLowerCase();
	const noMatch = ko.observable(false);
	bindElement('identifier-group-filter', {textInput: query});
	bindElement('identifier-group-no-match', {visible: noMatch});
	query.subscribe((value) => {
		const prefix = value.trim().toLowerCase().split('.')[0]!;
		groups.forEach((group) => {
			group.hidden = !prefixOf(group).includes(prefix);
		});
		noMatch(groups.every((group) => group.hidden));
	});
}

type Theme = 'auto' | 'light' | 'dark';

const themeKey = 'phpstanWebTheme';

// localStorage is null or throws when the browser blocks site storage.
function readStoredTheme(): Theme {
	try {
		const theme = localStorage.getItem(themeKey);
		if (theme === 'light' || theme === 'dark') {
			return theme;
		}
	} catch {
		// pass
	}

	return 'auto';
}

// The light/dark/system theme buttons in the footer.
export class ThemeSwitcher extends ko.Component {
	static override readonly customElementName = 'theme-switcher';

	readonly theme = ko.observable(readStoredTheme());

	get template(): JSX.Element {
		return (
			<div role="group" aria-label="Theme" class="flex rounded border border-gray-500 w-36 text-sm text-gray-500">
				{this.option('auto', 'font-medium text-base', 'border-r', 'Theme follows system-level setting', (
					<span>A</span>
				))}
				{this.option('light', '', 'border-r', 'Theme will always use light colors', (
					<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5">
						<path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" />
					</svg>
				))}
				{this.option('dark', '', '', 'Theme will always use dark colors', (
					<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5">
						<path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" />
					</svg>
				))}
			</div>
		);
	}

	switchTheme(theme: Theme): void {
		this.theme(theme);
		try {
			if (theme === 'auto') {
				localStorage.removeItem(themeKey);
			} else {
				localStorage.setItem(themeKey, theme);
			}
		} catch {
			// storage unavailable: the theme still applies to the current page
		}

		const dark = theme === 'dark' || (theme === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches);
		document.documentElement.classList.toggle('dark', dark);
	}

	private option(theme: Theme, className: string, inactiveBorder: string, title: string, icon: JSX.Element): JSX.Element {
		const active = ko.pureComputed(() => this.theme() === theme);
		const inactive = ko.pureComputed(() => this.theme() !== theme);

		return (
			<button type="button" aria-label={title} title={title} ko-attr={{'aria-pressed': ko.pureComputed(() => active() ? 'true' : 'false')}} class={`flex basis-0 flex-grow items-center justify-center py-1 pointer-coarse:min-h-11 ${className}`} ko-click={() => this.switchTheme(theme)} ko-css={{'cursor-default text-white bg-gray-600': active, [`cursor-pointer hover:text-gray-900 border-gray-500 ${inactiveBorder}`]: inactive}}>
				{icon}
			</button>
		);
	}
}
