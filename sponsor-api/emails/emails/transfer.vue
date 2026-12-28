<!-- Variables come from App\Email\TransferEmail -->
<template>
	<SponsorEmail>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Raw>{% if is_overdue %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">We haven't received your bank transfer yet. If you have sent it in the last few days, you can ignore this email.</Text>
		<Raw>{% else %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">Thank you for sponsoring PHPStan! Please pay this invoice by bank transfer.</Text>
		<Raw>{% endif %}</Raw>
		<Rows />
		<Text class="m-0 mt-6 text-base text-gray-700 dark:text-gray-300">The invoice is attached.</Text>
	</SponsorEmail>
</template>
