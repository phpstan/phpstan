// Shiki's PHP grammar highlights only a fixed list of PHPDoc tags, without
// @template, @mixin and all of PHPStan's own, and reads a type only up to the
// first space, so array<int, Foo> is cut in half. This replaces its rules for
// PHPDocs with ones that know the syntax phpstan/phpdoc-parser supports.

import type {LanguageRegistration} from 'shiki/core';

type Rule = NonNullable<LanguageRegistration['patterns']>[number];

const word = '[a-zA-Z_\\x7f-\\uffff]';
const className = `\\\\?${word}[\\w\\x7f-\\uffff]*(?:\\\\${word}[\\w\\x7f-\\uffff]*)*`;
/** Tags followed by a type. Those with their own syntax have their own rule. */
const tagsWithType = '@(?:phpstan-)?(?:param(?:-out|-closure-this)?|return|var|global|throws|property(?:-read|-write)?|mixin|(?:template-)?(?:extends|implements|use)|assert(?:-if-true|-if-false)?|self-out|this-out|sealed|require-(?:extends|implements))';
const tag = {name: 'keyword.other.phpdoc.php'};
/** A type continues after a space only around | and &, and inside brackets. */
const typeEnd = '(?=\\s+(?![|&\\s])|\\s*$|\\*/)';

/** Brackets can span several lines. */
function brackets(begin: string, end: string): Rule {
	return {begin, end: `${end}|(?=\\*/)`, patterns: [{include: '#phpdoc_in_brackets'}]};
}

const repository: Record<string, Rule> = {
	php_doc: {
		patterns: [
			{match: '^(?!\\s*\\*).*?(?:(?=\\*/)|$\\n?)', name: 'invalid.illegal.missing-asterisk.phpdoc.php'},
			{
				// @template T of Foo = Bar
				begin: `(@(?:phpstan-)?template(?:-covariant|-contravariant)?)\\s+(${word}\\w*)`,
				beginCaptures: {1: tag, 2: {name: 'support.class.php'}},
				// "of" in a description is not a bound
				end: '(?=\\s+(?!(?:of|=)\\s)|\\s*$|\\*/)',
				patterns: [{include: '#phpdoc_bound'}],
			},
			{
				// @phpstan-type Name<T of Foo> array{T}
				begin: `(@phpstan-type)\\s+(${word}\\w*)`,
				beginCaptures: {1: tag, 2: {name: 'support.class.php'}},
				end: '$|(?=\\*/)',
				patterns: [{include: '#phpdoc_type'}],
			},
			{
				// @phpstan-import-type Name from Foo as Bar
				match: `(@phpstan-import-type)\\s+(${word}\\w*)\\s+(from)\\s+(${className})(?:\\s+(as)\\s+(${word}\\w*))?`,
				captures: {1: tag, 2: {name: 'support.class.php'}, 3: {name: 'keyword.other.php'}, 4: {name: 'support.class.php'}, 5: {name: 'keyword.other.php'}, 6: {name: 'support.class.php'}},
			},
			{
				// @method static Foo name<T>(int $a = 1)
				begin: '(@(?:phpstan-)?method)\\s+',
				beginCaptures: {1: tag},
				end: '(?<=\\))(?=\\s|$)|$|(?=\\*/)',
				patterns: [
					{match: `(${word}\\w*)(?=\\s*(?:<[^()]*>)?\\()(?<!callable|Closure)`, name: 'entity.name.function.php'},
					{include: '#phpdoc_type'},
				],
			},
			{
				// !null and =Foo are the negation and equality of @phpstan-assert
				begin: `(${tagsWithType})\\s+(?=[!=]?(?:[(?'"\\\\\\d-]|${word}|\\$this\\b))`,
				beginCaptures: {1: tag},
				end: typeEnd,
				patterns: [{include: '#phpdoc_type'}],
			},
			{match: '(?<![\\w.])@[a-z][\\w-]*', name: tag.name},
		],
	},
	phpdoc_bound: {
		begin: '\\s(?:(of)|(=))\\s+',
		beginCaptures: {1: {name: 'keyword.other.php'}, 2: {name: 'keyword.operator.assignment.php'}},
		end: typeEnd,
		patterns: [{include: '#phpdoc_type'}],
	},
	phpdoc_type: {
		patterns: [
			brackets('<', '>'),
			brackets('\\(', '\\)'),
			brackets('\\{', '\\}'),
			brackets('\\[', '\\]'),
			{match: '\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"', name: 'string.quoted.php'},
			{match: '-?\\b\\d[\\w.]*', name: 'constant.numeric.php'},
			{match: '\\$this\\b', name: 'variable.language.this.php'},
			{match: `\\$${word}\\w*`, name: 'variable.other.php'},
			{
				match: `(${className})(::)([\\w*]+)`,
				captures: {1: {name: 'support.class.php'}, 2: {name: 'keyword.operator.class.php'}, 3: {name: 'constant.other.class.php'}},
			},
			// non-empty-string, pure-Closure, and the other types with a dash
			{match: '\\b[a-z]+(?:-[a-zA-Z]+)+\\b', name: 'keyword.other.type.php'},
			{match: '(?<!\\\\)\\b(?:string|integer|int|boolean|bool|float|double|number|numeric|scalar|object|mixed|array|list|iterable|callable|callback|resource|void|null|never|noreturn|empty|false|true|self|static|parent)\\b(?![\\\\])', name: 'keyword.other.type.php'},
			{match: className, name: 'support.class.php'},
			// the return type of callable(int): string
			{match: '(?<=\\)):\\s+', name: 'punctuation.separator.php'},
			{match: '\\s*[|&]\\s*', name: 'punctuation.separator.delimiter.php'},
			{match: '[?!=]', name: 'keyword.operator.php'},
		],
	},
	phpdoc_in_brackets: {
		patterns: [
			// the asterisk of a line of the PHPDoc
			{match: '^\\s*\\*(?!/)', name: 'comment.block.documentation.phpdoc.php'},
			{match: '//.*?(?=\\*/|$)', name: 'comment.line.double-slash.php'},
			// keys of array and object shapes
			{
				match: `([\\w-]+|'[^']*'|"[^"]*")(\\??)(:)(?!:)(?=\\s)`,
				captures: {1: {name: 'variable.other.php'}, 2: {name: 'keyword.operator.php'}},
			},
			{match: '\\b(?:is(?:\\s+not)?|of|covariant|contravariant)\\b(?=\\s)', name: 'keyword.other.php'},
			{match: '\\b(?:min|max)\\b(?=\\s*[,>])', name: 'keyword.other.php'},
			{include: '#phpdoc_type'},
		],
	},
};

/** The languages Shiki loads for PHP, with these rules for PHPDocs. */
export function withPhpDocs(languages: LanguageRegistration[]): LanguageRegistration[] {
	return languages.map((language) => language.name === 'php'
		? {...language, repository: {...language.repository, ...repository} as LanguageRegistration['repository']}
		: language);
}
