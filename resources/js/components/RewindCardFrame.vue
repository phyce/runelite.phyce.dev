<script setup lang="ts">
defineProps<{
	id: string;
	title: string;
	foil?: boolean;
	marked?: boolean;
}>();
</script>

<template>
	<section
		:id="id"
		class="rewind-frame"
		:class="{ 'rewind-frame--foil': foil, 'rewind-frame--marked': marked }"
		:aria-labelledby="`${id}-title`"
		:tabindex="marked ? -1 : undefined"
		:autofocus="marked || undefined"
	>
		<header class="rewind-frame__header">
			<h2 :id="`${id}-title`" class="rewind-frame__title">{{ title }}</h2>
		</header>
		<div class="rewind-frame__body">
			<slot />
		</div>
	</section>
</template>

<style scoped>
@reference "tailwindcss";

.rewind-frame {
	@apply relative flex min-w-0 flex-1 flex-col gap-3 overflow-hidden p-5 sm:p-6;
	border-radius: 16px;
	background: #161616;
	border: 1px solid #2c2c2c;
	scroll-margin-top: 1rem;
}

.rewind-frame::before {
	@apply pointer-events-none absolute inset-x-0 top-0 h-1;
	content: '';
	background: #c54704;
}

.rewind-frame--foil {
	border-color: #ff6c21;
}

.rewind-frame--foil::before {
	background: #ff6c21;
}

.rewind-frame--marked {
	outline: 2px solid #ff6c21;
	outline-offset: 3px;
}

.rewind-frame:focus {
	outline: 2px solid #ff6c21;
	outline-offset: 3px;
}

.rewind-frame:focus:not(:focus-visible):not(.rewind-frame--marked) {
	outline: none;
}

.rewind-frame__header {
	@apply relative flex flex-col gap-1 pt-1;
}

.rewind-frame__title {
	@apply text-xl font-bold tracking-tight text-gray-100 sm:text-2xl;
	overflow-wrap: anywhere;
}

.rewind-frame__body {
	@apply relative flex min-h-0 flex-1 flex-col gap-3;
}

@media (width < 40rem) {
	.rewind-frame {
		@apply p-4;
		--rewind-frame-tallest-height: 38rem;
		--rewind-frame-visible-height: calc(100svh - var(--app-header-height) - var(--app-tab-bar-height));
		scroll-margin-top: max(1rem, calc(var(--rewind-frame-tallest-height) - var(--rewind-frame-visible-height)));
	}
}
</style>
