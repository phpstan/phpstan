<!-- Variables come from App\Email\RenewalEmail -->
<template>
	<SponsorEmail>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Raw>{% if card_expires %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">Please add a new card to keep your sponsorship.</Text>
		<Raw>{% else %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">Thank you for supporting PHPStan!</Text>
		<Raw>{% endif %}</Raw>
		<Rows />
		<Button href="{{ manage_url }}{{ card_expires ? '#billing' }}" class="mt-2 rounded bg-brand text-white font-bold"><Raw>{{ card_expires ? 'Update card' : 'Manage sponsorship' }}</Raw></Button>
	</SponsorEmail>
</template>
