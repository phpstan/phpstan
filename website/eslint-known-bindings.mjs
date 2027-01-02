// tsc type-checks the value of every ko-* binding in TSX templates, but like
// data-* it accepts any attribute name with a dash, so a misspelled binding
// would only fail at runtime. This rule rejects ko-* attributes that the
// element's attribute type (KoBindings in src/js/jsx.d.ts) does not declare.
export const knownBindings = {
	meta: {
		type: 'problem',
		messages: {
			unknown: 'Unknown binding "{{name}}": declare it in KoBindings or KoCustomBindings.',
		},
	},
	create(context) {
		const services = context.sourceCode.parserServices;
		const checker = services.program.getTypeChecker();

		return {
			JSXAttribute(node) {
				const name = node.name.name;
				if (typeof name !== 'string' || !name.startsWith('ko-')) {
					return;
				}

				const attributes = services.esTreeNodeToTSNodeMap.get(node.parent).attributes;
				const type = checker.getContextualType(attributes);
				if (type !== undefined && type.getProperty(name) === undefined) {
					context.report({node, messageId: 'unknown', data: {name}});
				}
			},
		};
	},
};
