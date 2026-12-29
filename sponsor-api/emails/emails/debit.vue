<!-- Variables come from App\Email\DebitEmail -->
<template>
	<SponsorEmail terms>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">Thank you for sponsoring PHPStan! We'll collect your payment by SEPA Direct Debit. Your bank statement will show Stripe, our payment provider.</Text>
		<Rows />
		<Text class="m-0 mt-6 text-base text-gray-700 dark:text-gray-300">It can take up to two weeks. We'll send you the invoice once the payment arrives.</Text>
	</SponsorEmail>
</template>
