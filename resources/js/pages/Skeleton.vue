<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, inject, onBeforeUnmount, onMounted, ref } from 'vue';
import type { Component } from 'vue';
import DeveloperTabs from '@/components/DeveloperTabs.vue';
import PluginTabs from '@/components/PluginTabs.vue';
import ScrollRow from '@/components/ScrollRow.vue';
import SectionHeader from '@/components/SectionHeader.vue';
import TagTabs from '@/components/TagTabs.vue';
import { WIDE_LAYOUT } from '@/layouts/wideLayout';
import { mountPlaceholder } from '@/utils/instantVisit';
import type { Placeholder } from '@/utils/instantVisit';
import type { PageSection } from '@/utils/pageRoutes';
import { PERIOD_SETS } from '@/utils/periods';
import { isPhone } from '@/utils/viewport';

const props = defineProps<{
	placeholder: Placeholder;
}>();

const SECTION_TABS: Record<PageSection, Component> = {
	plugins: PluginTabs,
	developers: DeveloperTabs,
	tags: TagTabs,
};

const page = usePage();
const layout = inject(WIDE_LAYOUT, null);
const shown = ref(false);
const sectionTabs = computed((): Component | null => (props.placeholder.section ? SECTION_TABS[props.placeholder.section] : null));
const periodOptions = computed(() => (props.placeholder.periods ? PERIOD_SETS[props.placeholder.periods] : []));

let release: VoidFunction | null = null;

onMounted(() => {
	if (props.placeholder.shape === 'history') {
		layout?.setWide(!isPhone());
	}

	release = mountPlaceholder(props.placeholder.token, () => {
		shown.value = true;
	});
});

onBeforeUnmount(() => {
	release?.();
	release = null;

	if (props.placeholder.shape === 'history') {
		layout?.setWide(false);
	}
});
</script>

<template>
	<div class="skeleton" :class="[`skeleton--${placeholder.shape}`, { 'skeleton--section': sectionTabs, 'skeleton--shown': shown }]" aria-busy="true">
		<template v-if="placeholder.shape === 'cards'">
			<span v-for="link in page.props.seasonalLinks" :key="link.href" class="skeleton__block skeleton__block--button" />
			<div v-for="section in 2" :key="section" class="skeleton__section">
				<span class="skeleton__block skeleton__block--heading" />
				<div class="skeleton__cards">
					<span v-for="card in 5" :key="card" class="skeleton__block skeleton__block--card" />
				</div>
			</div>
		</template>

		<template v-else-if="placeholder.shape === 'detail'">
			<div class="skeleton__panels">
				<span class="skeleton__block skeleton__block--panel" />
				<span class="skeleton__block skeleton__block--panel" />
			</div>
			<span class="skeleton__block skeleton__block--chart" />
		</template>

		<template v-else-if="placeholder.shape === 'text'">
			<span class="skeleton__block skeleton__block--title" />
			<span v-for="line in 9" :key="line" class="skeleton__block skeleton__block--line" />
		</template>

		<template v-else-if="placeholder.shape === 'history'">
			<span class="skeleton__block skeleton__block--title" />
			<span class="skeleton__block skeleton__block--subtitle" />
			<span class="skeleton__block skeleton__block--timeline" />
			<div class="skeleton__weeks">
				<span v-for="week in 4" :key="week" class="skeleton__block skeleton__block--week" />
			</div>
		</template>

		<template v-else-if="sectionTabs">
			<SectionHeader title="" subtitle="" :wide-controls="periodOptions.length > 0">
				<template #title>
					<span class="skeleton__fade skeleton__line"><span class="skeleton__block skeleton__block--title" /></span>
				</template>
				<template #subtitle>
					<span class="skeleton__fade skeleton__line"><span class="skeleton__block skeleton__block--subtitle" /></span>
				</template>
				<template v-if="periodOptions.length" #controls>
					<div class="skeleton__fade skeleton__periods">
						<ScrollRow>
							<span v-for="option in periodOptions" :key="option.value" class="skeleton__block skeleton__period">{{ option.label }}</span>
						</ScrollRow>
					</div>
				</template>
				<template #tabs>
					<component :is="sectionTabs" />
				</template>
			</SectionHeader>
			<div class="skeleton__fade skeleton__rows">
				<span v-for="row in 12" :key="row" class="skeleton__block skeleton__block--row" />
			</div>
		</template>

		<template v-else>
			<span class="skeleton__block skeleton__block--title" />
			<span class="skeleton__block skeleton__block--subtitle" />
			<div class="skeleton__pills">
				<span v-for="pill in 3" :key="pill" class="skeleton__block skeleton__block--pill" />
			</div>
			<div class="skeleton__rows">
				<span v-for="row in 12" :key="row" class="skeleton__block skeleton__block--row" />
			</div>
		</template>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.skeleton {
	@apply mx-auto flex w-full max-w-5xl flex-col gap-3 px-4 pt-2 pb-10 opacity-0 sm:gap-4 sm:pt-4;
	min-height: 100dvh;
}

.skeleton--shown {
	@apply opacity-100;
}

.skeleton--section {
	@apply opacity-100;
}

.skeleton__fade {
	@apply opacity-0;
}

.skeleton--shown .skeleton__fade {
	@apply opacity-100;
}

.skeleton__line {
	@apply block;
}

.skeleton--detail {
	@apply max-w-6xl pt-4 sm:pt-6;
}

.skeleton--text {
	@apply max-w-2xl gap-4 pt-4 sm:pt-8;
}

.skeleton--cards {
	@apply max-w-none gap-8 px-0 pt-4 sm:gap-10 sm:pt-6;
	padding-inline: max(1rem, (100% - var(--page-column-width)) / 2);
}

.skeleton--history {
	@apply mx-0 max-w-none gap-2 pt-4 sm:pt-6;
	width: var(--app-view-width, 100%);
}

.skeleton__block {
	@apply block shrink-0 rounded;
	background: #2a2a2a;
}

.skeleton__block--title {
	@apply h-8 w-56 max-w-full;
}

.skeleton__block--subtitle {
	@apply h-4 w-96 max-w-full;
	background: #232323;
}

.skeleton__pills {
	@apply flex gap-2;
}

.skeleton__block--pill {
	@apply h-8 w-24 rounded-full;
}

.skeleton__periods {
	@apply flex flex-shrink-0 flex-wrap gap-1.5 sm:gap-2;
}

.skeleton__period {
	@apply rounded-full px-3 py-1 text-sm font-medium sm:px-4;
	border: 1px solid #2a2a2a;
	color: transparent;
}

.skeleton__rows {
	@apply flex flex-col gap-1 pt-2;
}

.skeleton__block--row {
	@apply h-10 w-full;
	background: #232323;
}

.skeleton__panels {
	@apply grid gap-3 sm:grid-cols-2 sm:gap-4;
}

.skeleton__block--panel {
	@apply h-48 w-full rounded-lg sm:h-80;
}

.skeleton__block--chart {
	@apply h-72 w-full rounded-lg sm:h-96;
	background: #222222;
}

.skeleton__block--line {
	@apply h-4 w-full;
	background: #232323;
}

.skeleton__block--line:nth-of-type(3n + 1) {
	@apply w-4/5;
}

.skeleton__block--button {
	@apply hidden;
}

.skeleton__section {
	@apply flex flex-col gap-3;
}

.skeleton__block--heading {
	@apply h-7 w-48 sm:h-9;
}

.skeleton__section + .skeleton__section .skeleton__block--heading {
	@apply h-7.5 sm:h-9;
}

.skeleton__cards {
	@apply flex gap-3 overflow-hidden;
}

.skeleton__block--card {
	@apply w-60 rounded-lg;
	height: calc(var(--spacing) * 34.53125);
}

.skeleton__block--timeline {
	@apply mt-4 h-52 w-full rounded-lg;
	background: #222222;
}

.skeleton__weeks {
	@apply flex gap-3 overflow-hidden pt-16;
}

.skeleton__block--week {
	@apply h-96 w-72 rounded-lg;
}

@media (width < 40rem) {
	.skeleton {
		@apply gap-2 px-(--page-edge) pt-2;
	}

	.skeleton--cards {
		@apply gap-4;
	}

	.skeleton__block--button {
		@apply -mb-2 block h-12 rounded-lg;
	}

	.skeleton--text {
		@apply gap-2.5;
	}

	.skeleton__section,
	.skeleton__panels {
		@apply gap-2;
	}

	.skeleton__rows {
		@apply pt-0;
	}

	.skeleton__block--title {
		@apply h-7;
	}

	.skeleton--history {
		@apply gap-1;
	}

	.skeleton--history .skeleton__block--title {
		@apply h-8;
	}

	.skeleton__block--timeline {
		@apply mt-1.5 h-43;
	}

	.skeleton__cards {
		@apply gap-2;
		margin-inline-end: calc(var(--page-edge) * -1);
	}

	.skeleton__block--card {
		width: calc((100% - var(--page-edge)) / 1.3);
		height: calc(var(--spacing) * 32.53125);
	}

	.skeleton__weeks {
		@apply gap-2;
		padding-top: calc(var(--spacing) * 9.875);
		margin-inline: 0.75rem calc(var(--page-edge) * -1);
	}

	.skeleton__block--week {
		width: calc(100vw - 2 * (0.75rem + 0.5rem));
	}

	.skeleton__periods {
		@apply -mx-(--page-edge) block;
	}

	.skeleton__period {
		@apply relative inline-flex min-w-11 flex-shrink-0 items-center justify-center;
		min-height: 1.875rem;
		margin-block: 0.4375rem;
		border-width: 0;
	}
}

@media (prefers-reduced-motion: no-preference) {
	.skeleton--shown,
	.skeleton--shown .skeleton__fade {
		transition: opacity 150ms ease-out;
	}

	.skeleton__block {
		@apply animate-pulse;
	}
}
</style>
