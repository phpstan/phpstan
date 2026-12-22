import {StateEffect, StateField} from '@codemirror/state';
import {Decoration, DecorationSet, EditorView} from '@codemirror/view';

const markLine = StateEffect.define<number | null>();

const MARK_DURATION = 2000; // same as the animation in app.pcss

/** The line goToLine() went to, marked for a moment: among several red lines the cursor alone is easy to miss. */
export const goToLineMark = StateField.define<DecorationSet>({
	create: () => Decoration.none,
	update(mark, transaction) {
		for (const effect of transaction.effects) {
			if (effect.is(markLine)) {
				return effect.value === null ? Decoration.none : Decoration.set(Decoration.line({class: 'cm-goToLine'}).range(effect.value));
			}
		}
		return mark.map(transaction.changes);
	},
	provide: (field) => EditorView.decorations.from(field),
});

let markTimeout: number | undefined;

/** Moves the cursor to the first character of the line's code and scrolls only as far as needed to show it. */
export function goToLine(view: EditorView, lineNumber: number): void {
	// The code may have got shorter since the analysis.
	const line = view.state.doc.line(Math.min(lineNumber, view.state.doc.lines));
	const position = line.from + (line.text.length - line.text.trimStart().length);
	view.dispatch({
		selection: {anchor: position},
		effects: [
			// the margin leaves the fixed header and a few lines around it
			EditorView.scrollIntoView(position, {y: 'nearest', yMargin: 130}),
			markLine.of(line.from),
		],
	});
	// On a touch screen the focus would open the keyboard over the code.
	if (!window.matchMedia('(pointer: coarse)').matches) {
		view.focus();
	}

	window.clearTimeout(markTimeout);
	markTimeout = window.setTimeout(() => view.dispatch({effects: markLine.of(null)}), MARK_DURATION);
}
