<!-- Variables come from App\Email\EndingEmail -->
<template>
	<SponsorEmail>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Raw>{% if is_unpaid %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">We haven't received your payment. Thank you for supporting PHPStan so far!</Text>
		<Raw>{% elseif is_returned %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">Your bank took your payment back. Thank you for supporting PHPStan so far!</Text>
		<Raw>{% elseif has_ended %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">Thank you for supporting PHPStan!</Text>
		<Raw>{% else %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">Thank you for supporting PHPStan! You can resume your sponsorship until its last day.</Text>
		<Raw>{% endif %}</Raw>
		<Rows />
		<Button href="{{ manage_url }}" class="mt-2 rounded bg-brand text-white font-bold"><Raw>{{ has_ended ? 'Sponsor again' : 'Resume sponsorship' }}</Raw></Button>
	</SponsorEmail>
</template>
