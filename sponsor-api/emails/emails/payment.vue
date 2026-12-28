<!-- Variables come from App\Email\PaymentEmail -->
<template>
	<SponsorEmail>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Raw>{% for label, value in rows %}</Raw>
		<Text class="m-0 text-sm text-gray-500 dark:text-gray-400"><Raw>{{ label }}</Raw></Text>
		<Text class="m-0 mb-4 text-base text-gray-900 dark:text-white"><Raw>{{ value }}</Raw></Text>
		<Raw>{% endfor %}</Raw>
		<Text class="m-0 mt-6 text-base text-gray-700 dark:text-gray-300">The invoice is attached.</Text>
	</SponsorEmail>
</template>
