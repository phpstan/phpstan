<!-- Variables come from App\Email\PaymentFailedEmail -->
<template>
	<SponsorEmail>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Raw>{% if needs_confirmation %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">We couldn't renew your sponsorship without you. Please pay to keep it, and confirm the payment when your bank asks.</Text>
		<Raw>{% elseif is_renewal %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">We couldn't renew your sponsorship. Please pay to keep it.</Text>
		<Raw>{% elseif is_change %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">Your bank refused the SEPA Direct Debit, so your sponsorship stays as it was.</Text>
		<Raw>{% else %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">Your bank refused the SEPA Direct Debit, so your sponsorship hasn't started.</Text>
		<Raw>{% endif %}</Raw>
		<Rows />
		<Button href="{{ manage_url }}" class="mt-2 rounded bg-brand text-white font-bold"><Raw>{{ is_renewal ? 'Pay now' : 'Try again' }}</Raw></Button>
	</SponsorEmail>
</template>
