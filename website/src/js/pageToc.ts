// The "On this page" lists of documentation pages and blog posts: marks the
// link of the section the reader is in with aria-current="location", which the
// lists style. A list is any element with the data-toc attribute containing
// links to headings of the page; a page can have several (beside the text, in
// the menu of the header).

function headingOf(link: HTMLAnchorElement): HTMLElement | null {
	const hash = link.getAttribute('href') ?? '';
	if (!hash.startsWith('#') || hash.length < 2) {
		return null;
	}
	// ids are stored percent-encoded (`--level%7C-l`), as the anchors link to them
	return document.getElementById(hash.slice(1)) ?? document.getElementById(decodeURIComponent(hash.slice(1)));
}

export function initPageToc(): void {
	const links = Array.from(document.querySelectorAll<HTMLAnchorElement>('[data-toc] a[href^="#"]'));
	const headings = new Map<HTMLElement, HTMLAnchorElement[]>();
	for (const link of links) {
		const heading = headingOf(link);
		if (heading !== null) {
			headings.set(heading, [...headings.get(heading) ?? [], link]);
		}
	}
	if (headings.size === 0) {
		return;
	}

	const ordered = Array.from(headings.keys()).sort((a, b) => a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1);
	let current: HTMLElement | null = null;

	const lastHeadingAbove = (line: number): HTMLElement | null => ordered.filter((heading) => heading.getBoundingClientRect().top <= line).pop() ?? null;

	const update = (): void => {
		// a followed link leaves its heading 80px from the top (scroll-pt-20 in Base.tsx); a lower line would already be in the next short section
		const line = 100;
		let next = lastHeadingAbove(line);
		// the sections at the end of the page cannot scroll up to the line
		if (window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 2) {
			const target = ordered.find((heading) => heading.matches(':target'));
			const targetTop = target?.getBoundingClientRect().top ?? 0;
			if (target !== undefined && targetTop > line && targetTop < window.innerHeight) {
				next = target;
			} else if (window.scrollY > 0) {
				next = lastHeadingAbove(window.innerHeight);
			}
		}
		if (next === current) {
			return;
		}
		if (current !== null) {
			headings.get(current)?.forEach((link) => link.removeAttribute('aria-current'));
		}
		current = next;
		if (current === null) {
			return;
		}
		headings.get(current)?.forEach((link) => {
			link.setAttribute('aria-current', 'location');
			// keep the current link in view in a list that scrolls on its own
			const scroller = link.closest<HTMLElement>('[data-toc-scroll]');
			if (scroller !== null && scroller.offsetParent !== null) {
				const linkRect = link.getBoundingClientRect();
				const scrollerRect = scroller.getBoundingClientRect();
				if (linkRect.top < scrollerRect.top + 40 || linkRect.bottom > scrollerRect.bottom - 40) {
					scroller.scrollTop += linkRect.top - scrollerRect.top - scrollerRect.height / 2;
				}
			}
		});
	};

	let scheduled = false;
	const schedule = (): void => {
		if (scheduled) {
			return;
		}
		scheduled = true;
		requestAnimationFrame(() => {
			scheduled = false;
			update();
		});
	};
	window.addEventListener('scroll', schedule, {passive: true});
	window.addEventListener('resize', schedule, {passive: true});
	// a link between two sections at the end of the page does not scroll
	window.addEventListener('hashchange', schedule);
	update();
}

/** Scrolls a navigation that scrolls on its own (data-nav-scroll) so that its current page link is in view. */
export function revealCurrentNavItem(): void {
	document.querySelectorAll<HTMLElement>('[data-nav-scroll]').forEach((scroller) => {
		// the menu of the header also marks the main page, before the page's own navigation
		const current = Array.from(scroller.querySelectorAll<HTMLElement>('[aria-current="page"]')).pop();
		if (current === undefined || scroller.offsetParent === null) {
			return;
		}
		const currentRect = current.getBoundingClientRect();
		const scrollerRect = scroller.getBoundingClientRect();
		if (currentRect.top < scrollerRect.top || currentRect.bottom > scrollerRect.bottom) {
			scroller.scrollTop += currentRect.top - scrollerRect.top - scrollerRect.height / 3;
		}
	});
}

/**
 * Closes a <details data-close-on-nav> when a link in it is followed.
 * A link to a heading of the same page does not load a page, so the list would stay open above the text.
 */
export function closeListsOnNavigation(): void {
	document.addEventListener('click', (event) => {
		const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
		link?.closest('details[data-close-on-nav]')?.removeAttribute('open');
	});
}
