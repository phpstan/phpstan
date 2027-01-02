import type ko from '@tko/build.reference';

/** A component in a TSX template gets all attributes of its element from TKO, not only the params. */
export interface ComponentAttributes<Params> {
	'ko-component': {name: string; params: Params};
}

/** Attributes of the element that the component renders into. */
export function component<Params>(
	type: (new (attributes: ComponentAttributes<Params>) => ko.Component) & Pick<typeof ko.Component, 'customElementName'>,
	params: Params,
): ComponentAttributes<Params> {
	return {'ko-component': {name: type.customElementName, params}};
}
