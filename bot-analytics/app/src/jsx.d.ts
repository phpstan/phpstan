// Attributes that the templates of the website do not use.
import type ko from '@tko/build.reference';

type Attribute = string | number | undefined | ko.Subscribable<string | number | undefined>;

declare global {
	interface HtmlAttributes {
		max?: Attribute;
		min?: Attribute;
		required?: Attribute;
		'stroke-dasharray'?: Attribute;
		tabindex?: Attribute;
		'text-anchor'?: Attribute;
		x?: Attribute;
		x1?: Attribute;
		x2?: Attribute;
		y?: Attribute;
		y1?: Attribute;
		y2?: Attribute;
	}
}
