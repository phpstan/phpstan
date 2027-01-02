import js from '@eslint/js';
import { defineConfig } from 'eslint/config';
import stylistic from '@stylistic/eslint-plugin';
import tseslint from 'typescript-eslint';
import {knownBindings} from './eslint-known-bindings.mjs';

export default defineConfig(
	{
		files: ['src/js/**/*.{ts,tsx}'],
		extends: [
			js.configs.recommended,
			tseslint.configs.recommended,
			tseslint.configs.stylisticTypeChecked,
			stylistic.configs.customize({indent: 'tab', quotes: 'single', semi: true, jsx: true, braceStyle: '1tbs'}),
		],
		languageOptions: {
			parserOptions: {
				project: 'tsconfig.json',
				tsconfigRootDir: import.meta.dirname,
			},
		},
		plugins: {
			tko: {rules: {'known-bindings': knownBindings}},
		},
		rules: {
			'tko/known-bindings': 'error',
			'no-prototype-builtins': 'off',
			// Prefer the newer syntax that the ES2022 target allows.
			'logical-assignment-operators': ['error', 'always', {enforceForIfStatements: true}],
			'prefer-exponentiation-operator': 'error',
			'prefer-object-has-own': 'error',
			'prefer-object-spread': 'error',
			'@typescript-eslint/prefer-find': 'error',
			'@typescript-eslint/prefer-includes': 'error',
			'@typescript-eslint/prefer-string-starts-ends-with': 'error',
			'@typescript-eslint/no-explicit-any': 'off',
			'@typescript-eslint/ban-ts-comment': [
				'error',
				{'ts-ignore': 'allow-with-description'},
			],
			// The code base's style where it differs from the preset.
			'@stylistic/object-curly-spacing': ['error', 'never'],
			'@stylistic/arrow-parens': ['error', 'always'],
			'@stylistic/quote-props': ['error', 'as-needed'],
			'@stylistic/padded-blocks': ['error', {blocks: 'never', switches: 'never'}],
			// TSX templates keep inline text and elements on one line, like HTML.
			'@stylistic/jsx-one-expression-per-line': 'off',
			'no-console': 'error',
		},
	},
);
