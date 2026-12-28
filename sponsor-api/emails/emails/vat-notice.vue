<!-- Variables come from App\Email\VatNoticeEmail -->
<template>
	<SponsorEmail>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Raw>{% if is_unanswered %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">We could not verify your VAT ID in VIES, the EU's register of VAT IDs. If it stays that way, we have to add VAT to your next payment.</Text>
		<Raw>{% else %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">Your VAT ID is not registered in VIES, the EU's register of VAT IDs, so we have to add VAT to your next payment. If your VAT ID has changed, please update your billing details before that day.</Text>
		<Raw>{% endif %}</Raw>
		<Rows />
		<Button href="{{ manage_url }}#billing" class="mt-2 rounded bg-brand text-white font-bold">Update billing details</Button>
	</SponsorEmail>
</template>
