import ko from '@tko/build.reference';
import {when} from '../../../website/src/js/tsx.ts';
import type {ComponentAttributes} from './component.ts';

interface DropdownParams {
	/** What the button does, for screen readers. */
	title: string;
	label: ko.Subscribable<string>;
	content: (close: () => void) => JSX.Element;
}

/** A button that opens a panel under itself. */
export class Dropdown extends ko.Component {
	static override readonly customElementName = 'x-dropdown';

	private readonly isOpen = ko.observable(false);

	private root: HTMLElement | null = null;

	private readonly onPointerDown = (event: PointerEvent): void => {
		if (this.root?.contains(event.target as Node) === false) {
			this.isOpen(false);
		}
	};

	private readonly params: DropdownParams;

	constructor({'ko-component': {params}}: ComponentAttributes<DropdownParams>) {
		super();
		this.params = params;
		document.addEventListener('pointerdown', this.onPointerDown);
	}

	override dispose(): void {
		document.removeEventListener('pointerdown', this.onPointerDown);
		super.dispose();
	}

	koDescendantsComplete(node: Node): void {
		this.root = node as HTMLElement;
	}

	get template(): JSX.Element {
		return (
			<div class="sm:relative" ko-event={{keydown: this.onKeyDown}}>
				<button
					type="button"
					title={this.params.title}
					class="flex h-9 cursor-pointer items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 text-sm font-medium text-gray-700 shadow-xs hover:border-gray-300 hover:text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-500"
					ko-attr={{'aria-expanded': ko.pureComputed(() => String(this.isOpen()))}}
					ko-click={() => this.isOpen(!this.isOpen())}
				>
					<span class="whitespace-nowrap" ko-text={this.params.label} />
					<svg class="size-4 text-gray-400" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 8 4 4 4-4" /></svg>
				</button>
				{when(this.isOpen, () => (
					<div class="absolute inset-x-0 top-full z-20 mt-1 rounded-lg border border-gray-200 bg-white p-1 shadow-lg sm:left-auto sm:w-64">
						{this.params.content(() => this.isOpen(false))}
					</div>
				))}
			</div>
		);
	}

	private readonly onKeyDown = (_: unknown, event: KeyboardEvent): boolean => {
		if (event.key === 'Escape' && this.isOpen()) {
			this.isOpen(false);
			this.root?.querySelector('button')?.focus();
		}

		return true;
	};
}
