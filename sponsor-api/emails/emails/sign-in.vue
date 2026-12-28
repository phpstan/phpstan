<!-- Variables come from App\Email\SignInEmail -->
<template>
	<SponsorEmail>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Raw>{% if is_from_form %}</Raw>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">Sign in to start a new sponsorship or change the current one.</Text>
		<Raw>{% endif %}</Raw>
		<Button href="{{ url }}" class="rounded bg-brand text-white font-bold">Sign in</Button>
		<Text class="m-0 mt-6 text-base text-gray-700 dark:text-gray-300">The link is valid for 15 minutes and works once.</Text>
	</SponsorEmail>
</template>
