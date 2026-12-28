<!-- The frame of every email. The footer leads to the portal's sign-in page and signs nobody in, because invoices get forwarded. -->
<template>
	<Html lang="en">
		<Head>
			<title v-pre>{{ title }}</title>
			<meta name="color-scheme" content="light dark">
			<meta name="supported-color-schemes" content="light dark">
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
				</Text>
			</Container>
		</Body>
	</Html>
</template>
