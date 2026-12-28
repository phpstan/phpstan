<!-- Variables come from App\Email\OldAddressEmail -->
<template>
	<SponsorEmail>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Text class="m-0 mb-4 text-base text-gray-700 dark:text-gray-300">We’ll send invoices and sign-in links to the new address from now on.</Text>
		<Text class="m-0 text-base text-gray-700 dark:text-gray-300">If you didn’t change it, write to <a href="mailto:sponsor@phpstan.org" class="text-gray-900 dark:text-white">sponsor@phpstan.org</a>.</Text>
	</SponsorEmail>
</template>
