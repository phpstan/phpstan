<!-- Variables come from App\Email\ScheduledChangeEmail -->
<template>
	<SponsorEmail>
		<Heading level="1" class="m-0 mb-6 text-2xl font-bold text-gray-900 dark:text-white"><Raw>{{ title }}</Raw></Heading>
		<Text class="m-0 mb-6 text-base text-gray-700 dark:text-gray-300">Until then, everything stays as it is.</Text>
		<Rows />
		<Button href="{{ manage_url }}" class="mt-2 rounded bg-brand text-white font-bold">Manage sponsorship</Button>
	</SponsorEmail>
</template>
