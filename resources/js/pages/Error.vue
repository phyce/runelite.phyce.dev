<script setup lang="ts">
import { index as homeIndex } from '@/actions/App/Http/Controllers/HomeController';
import AppLayout from '@/layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

defineProps<{
	status: number;
	heading: string;
}>();
</script>

<template>
	<section class="error-page">
		<p class="error-page__status">{{ status }}</p>
		<h1 class="error-page__heading">{{ heading }}</h1>
		<a :href="homeIndex.url()" class="error-page__link">Home</a>
	</section>
</template>

<style scoped>
@reference "tailwindcss";

.error-page {
	@apply mx-auto flex w-full max-w-2xl flex-col items-center gap-3 px-4 py-16 text-center sm:py-24;
}

.error-page__status {
	@apply text-5xl font-bold tracking-tight text-orange-500 sm:text-6xl;
}

.error-page__heading {
	@apply text-xl font-semibold text-gray-100 sm:text-2xl;
}

.error-page__link {
	@apply mt-3 rounded-full border border-orange-600 px-5 py-1.5 text-sm font-medium text-orange-400 transition-colors hover:bg-orange-600 hover:text-white;
}

@media (width < 40rem) {
	.error-page {
		@apply gap-2 px-(--page-edge) py-2;
	}

	.error-page__link {
		@apply mt-0;
	}
}
</style>
