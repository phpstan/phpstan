import { defineConfig } from '@maizzle/framework'

// Symfony fills in the Twig placeholders, which stand in <Raw> or in attributes
export default defineConfig({
	content: ['emails/**/*.vue'],
	components: { source: ['components'] },
	output: { path: '../templates/emails', extension: 'html.twig' },
	plaintext: { extension: 'txt.twig' },
})
