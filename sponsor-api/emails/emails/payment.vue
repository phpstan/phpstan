<!-- Variables come from App\Email\PaymentEmail -->
<template>
	<SponsorEmail terms>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Rows />
		<Text class="m-0 mt-6 text-base text-gray-700 dark:text-gray-300">The invoice is attached.</Text>
	</SponsorEmail>
</template>
