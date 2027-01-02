<!-- Variables come from App\Email\CreditNoteEmail -->
<template>
	<SponsorEmail>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300"><Raw>{{ is_dispute ? 'Your bank took this payment back.' : 'We’ve sent you a refund.' }}</Raw></Text>
		<Rows />
		<Text class="m-0 mt-6 text-base text-gray-700 dark:text-gray-300">The credit note is attached.</Text>
	</SponsorEmail>
</template>
