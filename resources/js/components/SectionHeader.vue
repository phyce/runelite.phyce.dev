<script setup lang="ts">
defineProps<{
	title: string;
	subtitle: string;
	wideControls?: boolean;
}>();
</script>

<template>
	<div class="section-header" :class="{ 'section-header--wide-controls': wideControls }">
		<header class="section-header__box">
			<h1 class="section-header__title"><slot name="title">{{ title }}</slot></h1>
			<p class="section-header__subtitle"><slot name="subtitle">{{ subtitle }}</slot></p>
			<div class="section-header__tabs"><slot name="tabs" /></div>
		</header>
		<div v-if="$slots.controls" class="section-header__controls"><slot name="controls" /></div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.section-header {
	@apply grid;
	grid-template-columns: minmax(0, 1fr) auto;
	grid-template-rows: minmax(2rem, auto) auto auto;
}

.section-header__box {
	@apply grid min-w-0;
	grid-column: 1 / -1;
	grid-row: 1 / span 3;
	grid-template-columns: subgrid;
	grid-template-rows: subgrid;
}

.section-header__title {
	@apply min-w-0 self-center text-2xl font-bold tracking-tight text-orange-500;
	grid-column: 1;
	grid-row: 1;
}

.section-header__subtitle {
	@apply mt-0.5 min-h-5 min-w-0 text-sm text-gray-400;
	grid-column: 1 / -1;
	grid-row: 2;
}

.section-header__tabs {
	@apply mt-4 min-w-0;
	grid-column: 1 / -1;
	grid-row: 3;
}

.section-header__controls {
	@apply ml-3 flex items-center self-center;
	grid-column: 2;
	grid-row: 1;
}

@media (width < 48rem) {
	.section-header--wide-controls .section-header__controls {
		@apply mt-4 ml-0 block min-w-0;
		grid-column: 1 / -1;
		grid-row: 4;
	}
}

@media (width < 40rem) {
	.section-header {
		grid-template-rows: auto auto auto;
		margin-bottom: -0.4375rem;
	}

	.section-header__title {
		@apply self-end text-xl;
	}

	.section-header__subtitle {
		@apply min-h-10;
	}

	.section-header__tabs {
		margin-top: 0.0625rem;
	}

	.section-header__controls {
		@apply self-end;
	}

	.section-header--wide-controls .section-header__tabs {
		margin-top: -0.3125rem;
		--scroll-row-touch-shift: 0.375rem;
	}

	.section-header--wide-controls .section-header__controls {
		margin-top: 0;
	}
}
</style>
