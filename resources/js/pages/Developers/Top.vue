<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { show } from '@/actions/App/Http/Controllers/DeveloperController';
import DeveloperTabs from '@/components/DeveloperTabs.vue';
import SectionHeader from '@/components/SectionHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { DeveloperRankEntry, DeveloperRankings } from '@/types';
import { formatNumber } from '@/utils/formatting';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	rankings: DeveloperRankings | null;
}>();

const rows = computed((): DeveloperRankEntry[] => props.rankings?.entries ?? []);
</script>

<template>
	<div class="developer-top">
		<SectionHeader title="Top Developers" subtitle="Ranked by popularity, growth, player retention, and various other metrics.">
			<template #tabs>
				<DeveloperTabs />
			</template>
		</SectionHeader>

		<div v-if="!rows.length" class="developer-top__empty">
			<p>Developer rankings are not yet available. Check back soon.</p>
		</div>

		<div v-else class="developer-top__wrapper" scroll-region>
			<table class="developer-top__table">
				<thead class="developer-top__head">
					<tr>
						<th scope="col" class="developer-top__head-cell developer-top__head-cell--rank">#</th>
						<th scope="col" class="developer-top__head-cell">Developer</th>
						<th scope="col" class="developer-top__head-cell developer-top__head-cell--numeric">Plugins</th>
						<th scope="col" class="developer-top__head-cell developer-top__head-cell--numeric" title="Peak installs yesterday">Installs</th>
						<th scope="col" class="developer-top__head-cell"><span class="developer-top__head-cell-label">Profile</span></th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="(entry, index) in rows"
						:key="entry.slug"
						class="developer-top__row"
						:class="index % 2 === 0 ? 'developer-top__row--even' : 'developer-top__row--odd'"
					>
						<td class="developer-top__cell developer-top__cell--rank">{{ entry.rank }}</td>
						<td class="developer-top__cell">
							<Link :href="show.url(entry.slug)" class="developer-top__name">{{ entry.name }}</Link>
						</td>
						<td class="developer-top__cell developer-top__cell--numeric">{{ formatNumber(entry.plugin_count) }}</td>
						<td class="developer-top__cell developer-top__cell--numeric developer-top__cell--installs" title="Peak installs yesterday">
							{{ formatNumber(entry.total_installs) }}
						</td>
						<td class="developer-top__cell developer-top__cell--action">
							<Link :href="show.url(entry.slug)" class="developer-top__profile-link">Profile</Link>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.developer-top {
	@apply mx-auto flex w-full max-w-5xl flex-col gap-3 px-4 pt-2 sm:gap-4 sm:pt-4;
}

/* ── Header ── */

.developer-top__empty {
	@apply rounded-lg border border-neutral-700 bg-neutral-900 p-10 text-center text-gray-400;
}

.developer-top__wrapper {
	position: relative;
	@apply -mx-4 overflow-x-auto border-y border-neutral-700 sm:mx-0 sm:rounded-xl sm:border;
	scrollbar-width: thin;
	scrollbar-color: #c54704 #1a1a1a;
}

.developer-top__wrapper::-webkit-scrollbar {
	height: 6px;
}

.developer-top__wrapper::-webkit-scrollbar-track {
	background: #1a1a1a;
}

.developer-top__wrapper::-webkit-scrollbar-thumb {
	background-color: #c54704;
	border-radius: 4px;
}

.developer-top__table {
	@apply w-full text-left text-sm;
}

.developer-top__head {
	background: #0d0d0d;
	border-bottom: 1px solid #2a2a2a;
}

.developer-top__head-cell {
	@apply px-2 py-2 text-xs font-medium uppercase tracking-wider text-gray-400 sm:px-4 sm:py-3;
	white-space: nowrap;
}

.developer-top__head-cell--rank {
	@apply w-8 text-right sm:w-12;
	padding-right: 0;
}

.developer-top__head-cell--numeric {
	@apply text-right;
	width: 1%;
}

.developer-top__row {
	@apply transition-colors duration-75;
	border-bottom: 1px solid #1e1e1e;
}

.developer-top__row--even {
	@apply bg-neutral-900;
}

.developer-top__row--odd {
	background: #222222;
}

.developer-top__row:hover {
	background: #3a2010;
}

.developer-top__cell {
	@apply px-2 py-1.5 text-gray-300 sm:px-4 sm:py-2.5;
}

.developer-top__cell--rank {
	@apply w-8 text-right text-sm font-medium tabular-nums text-gray-400 sm:w-12;
	padding-right: 0;
}

.developer-top__cell--numeric {
	@apply text-right font-medium tabular-nums text-gray-200;
	width: 1%;
	white-space: nowrap;
}

.developer-top__cell--action {
	@apply text-right;
	width: 1%;
	white-space: nowrap;
}

.developer-top__name {
	@apply font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.developer-top__profile-link {
	@apply rounded px-2 py-1 text-xs font-medium transition-colors duration-100;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
}

.developer-top__profile-link:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

.developer-top__head-cell-label {
	@apply sr-only;
}

@media (width < 40rem) {
	.developer-top {
		@apply gap-2 px-(--page-edge);
	}

	.developer-top__empty {
		@apply p-3;
	}

	.developer-top__wrapper {
		@apply -mx-(--page-edge) overflow-visible;
	}

	.developer-top__head {
		display: none;
	}

	.developer-top__table,
	.developer-top__table tbody {
		@apply block;
	}

	.developer-top__row {
		@apply relative grid min-h-16 items-start gap-x-3 gap-y-0.5 py-3 pr-(--page-chevron-room) pl-(--page-edge);
		grid-template-columns: auto minmax(0, 1fr) auto;
		border-bottom: 1px solid #2e2e2e;
	}

	.developer-top__row:last-child {
		border-bottom: 0;
	}

	.developer-top__row--even,
	.developer-top__row--odd {
		background: #171717;
	}

	.developer-top__row:active {
		background: #3a2010;
	}

	.developer-top__cell {
		@apply block w-auto p-0 text-right text-base leading-6;
	}

	.developer-top__cell--rank {
		@apply w-auto min-w-7 text-sm leading-6;
		grid-column: 1;
		grid-row: 1 / span 2;
	}

	.developer-top__cell:nth-child(2) {
		@apply min-w-0 text-left;
		grid-column: 2;
		grid-row: 1;
	}

	.developer-top__name {
		@apply text-base;
		overflow-wrap: anywhere;
	}

	.developer-top__name::after {
		@apply absolute inset-0 z-1;
		content: '';
	}

	.developer-top__name::before {
		@apply absolute top-1/2 right-(--page-chevron) size-2;
		content: '';
		border-top: 2px solid #737373;
		border-right: 2px solid #737373;
		transform: translateY(-50%) rotate(45deg);
	}

	.developer-top__name:focus-visible {
		outline: none;
	}

	.developer-top__name:focus-visible::after {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}

	.developer-top__cell:nth-child(3) {
		@apply text-left text-sm font-normal leading-5 text-gray-400;
		grid-column: 2;
		grid-row: 2;
	}

	.developer-top__cell:nth-child(3)::before {
		content: 'Plugins ';
	}

	.developer-top__cell--action {
		display: none;
	}

	.developer-top__cell:nth-child(4) {
		grid-column: 3;
		grid-row: 1;
	}

	.developer-top__cell--installs::before {
		@apply bg-gray-400;
		content: '';
		display: inline-block;
		width: 0.85em;
		height: 0.85em;
		margin-right: 0.3em;
		vertical-align: -0.05em;
		-webkit-mask: var(--icon-downloads) center / contain no-repeat;
		mask: var(--icon-downloads) center / contain no-repeat;
	}
}
</style>
