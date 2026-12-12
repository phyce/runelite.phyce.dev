<script setup lang="ts">
import { computed } from 'vue';
import { methodTone } from '@/utils/apiDocumentation';

const props = withDefaults(
	defineProps<{
		method: string;
		small?: boolean;
	}>(),
	{ small: false },
);

const tone = computed(() => methodTone(props.method));
</script>

<template>
	<span class="api-method" :class="[`api-method--${tone}`, { 'api-method--small': small }]">{{ method }}</span>
</template>

<style scoped>
@reference "tailwindcss";

.api-method {
	@apply inline-flex shrink-0 items-center justify-center rounded-md px-2 py-0.5 font-mono text-xs font-bold tracking-wide;
	min-width: 3.25rem;
	border: 1px solid transparent;
}

.api-method--small {
	@apply rounded px-1.5 py-0 text-[0.625rem];
	min-width: 2.5rem;
	line-height: 1.125rem;
}

.api-method--get {
	background: rgba(16, 185, 129, 0.12);
	border-color: rgba(16, 185, 129, 0.35);
	color: #6ee7b7;
}

.api-method--post {
	background: rgba(56, 189, 248, 0.12);
	border-color: rgba(56, 189, 248, 0.35);
	color: #7dd3fc;
}

.api-method--put,
.api-method--patch {
	background: rgba(250, 204, 21, 0.12);
	border-color: rgba(250, 204, 21, 0.35);
	color: #fde68a;
}

.api-method--delete {
	background: rgba(239, 68, 68, 0.12);
	border-color: rgba(239, 68, 68, 0.35);
	color: #fca5a5;
}

.api-method--other {
	background: #232323;
	border-color: #333;
	color: #d1d5db;
}
</style>
