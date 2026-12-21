// A TextMate grammar of NEON (https://ne-on.org), the format of phpstan.neon,
// for Shiki, which has none. Scope names follow the YAML grammar, so themes
// color NEON like YAML, plus parameters, services and PHP classes.

import type { LanguageRegistration } from 'shiki';

const name = '[\\w.\\\\-]+';

export const neon: LanguageRegistration = {
	name: 'neon',
	scopeName: 'source.neon',
	patterns: [{ include: '#item' }],
	repository: {
		item: {
			patterns: [
				{ include: '#comment' },
				{ include: '#key' },
				{ match: '(?<=^|[\\s\\[{(,])-(?=\\s|$)', name: 'punctuation.definition.block.sequence.item.neon' },
				{ include: '#value' },
			],
		},
		comment: {
			match: '(?<=^|\\s)#.*$',
			name: 'comment.line.number-sign.neon',
		},
		key: {
			match: `(${name}|"(?:[^"\\\\]|\\\\.)*"|'[^']*')\\s*(:)(?=\\s|$)`,
			captures: {
				1: { name: 'entity.name.tag.neon' },
				2: { name: 'punctuation.separator.key-value.neon' },
			},
		},
		value: {
			patterns: [
				{ include: '#comment' },
				{
					begin: '"',
					end: '"',
					name: 'string.quoted.double.neon',
					patterns: [{ match: '\\\\.', name: 'constant.character.escape.neon' }, { include: '#parameter' }],
				},
				{
					begin: "'",
					end: "'(?!')",
					name: 'string.quoted.single.neon',
					patterns: [{ match: "''", name: 'constant.character.escape.neon' }, { include: '#parameter' }],
				},
				{ include: '#parameter' },
				{ match: `@${name}`, name: 'variable.service.neon' },
				{ match: '\\b(?:true|false|yes|no|on|off|null)\\b', name: 'constant.language.neon' },
				{ match: '[-+]?\\b(?:0x[\\da-fA-F]+|0o[0-7]+|0b[01]+|\\d+(?:\\.\\d+)?(?:e[-+]?\\d+)?)\\b', name: 'constant.numeric.neon' },
				{
					match: `(${name})(::)(\\w+)`,
					captures: {
						1: { name: 'entity.name.type.class.neon' },
						2: { name: 'punctuation.separator.static.neon' },
						3: { name: 'constant.other.neon' },
					},
				},
				{ match: `${name}(?=\\()`, name: 'entity.name.function.neon' },
				{ match: '\\\\?[A-Z]\\w*(?:\\\\\\w+)+', name: 'entity.name.type.class.neon' },
				{ match: '[\\[\\]{}(),=]', name: 'punctuation.neon' },
			],
		},
		parameter: {
			match: '%[\\w.-]+%',
			name: 'constant.other.placeholder.parameter.neon',
		},
	},
};
