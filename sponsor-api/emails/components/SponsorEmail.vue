<!-- The frame of every email. The footer leads to the portal's sign-in page and signs nobody in, because invoices get forwarded. -->
<script setup lang="ts">
import { readFileSync } from 'node:fs'

// Emails that confirm a new sponsorship link to its terms
defineProps<{ terms?: boolean }>()

// In its own <style>, because Gmail drops the whole one when it does not like something in it
const font = `<style>
@font-face {
	font-family: Inter;
	font-weight: 400 700;
	src: url(data:font/woff2;base64,${readFileSync('fonts/inter.woff2', 'base64')}) format('woff2');
}
</style>`
</script>

<template>
	<Html lang="en">
		<Head>
			<title v-pre>{{ title }}</title>
			<meta name="color-scheme" content="light dark">
			<meta name="supported-color-schemes" content="light dark">
			<!-- Outlook would replace an unknown font with Times New Roman -->
			<NotOutlook><Raw :content="font" /></NotOutlook>
			<style>
				@import "#tailwind.css";
			</style>
		</Head>
		<Body class="bg-gray-100 dark:bg-gray-900 font-sans">
			<Container class="max-w-xl px-4 py-8">
				<Text class="m-0 mb-4 text-base font-bold text-brand dark:text-blue-400">PHPStan</Text>
				<Section class="rounded-lg bg-white dark:bg-gray-800 p-8">
					<slot />
				</Section>
				<Text class="m-0 mt-6 text-sm text-gray-500 dark:text-gray-400">
					<Link href="{{ manage_url }}" class="text-gray-500 dark:text-gray-400 underline">Manage your sponsorship</Link>
					<template v-if="terms"> · <Link href="{{ terms_url }}" class="text-gray-500 dark:text-gray-400 underline">Terms</Link></template>
				</Text>
			</Container>
		</Body>
	</Html>
</template>
