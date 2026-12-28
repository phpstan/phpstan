<!-- Variables come from App\Email\PaymentMethodEmail -->
<template>
	<SponsorEmail>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Rows />
		<Text class="m-0 mt-6 text-base text-gray-700 dark:text-gray-300">If you didn’t change it, write to <a href="mailto:sponsor@phpstan.org" class="text-gray-900 dark:text-white">sponsor@phpstan.org</a>.</Text>
	</SponsorEmail>
</template>
