<!-- The variable `rows` as labels with values -->
<template>
	<Raw>{% for label, value in rows %}</Raw>
	<Text class="m-0 text-sm text-gray-500 dark:text-gray-400"><Raw>{{ label }}</Raw></Text>
	<Text class="m-0 mb-4 text-base text-gray-900 dark:text-white"><Raw>{{ value }}</Raw></Text>
	<Raw>{% endfor %}</Raw>
</template>
