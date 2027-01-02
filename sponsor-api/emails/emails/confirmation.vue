<!-- Variables come from App\Email\ConfirmationEmail -->
<template>
	<SponsorEmail>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Text class="m-0 mb-4 text-base text-gray-700 dark:text-gray-300">Enter this code in the form on phpstan.org:</Text>
		<Text class="m-0 mb-4 text-3xl font-bold tracking-widest text-gray-900 dark:text-white"><Raw>{{ code }}</Raw></Text>
		<Text class="m-0 text-base text-gray-700 dark:text-gray-300">It’s valid for 15 minutes.</Text>
	</SponsorEmail>
</template>
