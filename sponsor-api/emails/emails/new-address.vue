<!-- Variables come from App\Email\NewAddressEmail -->
<template>
	<SponsorEmail>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">We’ll send invoices and sign-in links for your PHPStan sponsorship to this address.</Text>
		<Button href="{{ url }}" class="rounded bg-brand text-white font-bold">Confirm email</Button>
		<Text class="m-0 mt-6 text-base text-gray-700 dark:text-gray-300">The link is valid for 24 hours.</Text>
	</SponsorEmail>
</template>
