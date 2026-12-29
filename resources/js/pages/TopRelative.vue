<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { topRelative } from '@/actions/App/Http/Controllers/MetricsController';
import { show } from '@/actions/App/Http/Controllers/PluginController';
import PluginTabs from '@/components/PluginTabs.vue';
import ScrollRow from '@/components/ScrollRow.vue';
import SectionHeader from '@/components/SectionHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { GrowthEntry } from '@/types';
import { formatNumber, formatPluginInstalls, isNewPlugin } from '@/utils/formatting';
import { PLUGIN_PERIODS } from '@/utils/periods';
import { PERIOD_CACHE_TAG } from '@/utils/prefetch';
import { visitTableLink } from '@/utils/tableLinks';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	entries: GrowthEntry[] | null;
	period: string;
}>();

const page = usePage();

const currentPeriod = ref(props.period);

let latestPeriodRequest = 0;

function setPeriod(period: string): void {
	currentPeriod.value = period;

	const request = ++latestPeriodRequest;

	router.get(
		topRelative.url(),
		{ period },
		{
			preserveState: true,
			preserveScroll: true,
			invalidateCacheTags: [PERIOD_CACHE_TAG],
			onFinish: () => {
				if (request === latestPeriodRequest) {
					currentPeriod.value = props.period;
				}
			},
		},
	);
}

function hasWindowBaseline(entry: GrowthEntry): boolean {
	if (!entry.plugin.created_on || !entry.window_start) {
		return true;
	}
	return new Date(entry.plugin.created_on) <= new Date(entry.window_start);
}

const rows = computed((): GrowthEntry[] => props.entries ?? []);
</script>

<template>
	<div class="top-relative">
		<SectionHeader title="Fastest Growing" subtitle="Ranked by relative install count growth in the selected time period." wide-controls>
			<template #controls>
				<div class="top-relative__periods">
					<ScrollRow>
						<button
							v-for="periodOption in PLUGIN_PERIODS"
							:key="periodOption.value"
							class="top-relative__period-button"
							:class="currentPeriod === periodOption.value ? 'top-relative__period-button--active' : 'top-relative__period-button--inactive'"
							@click="setPeriod(periodOption.value)"
						>
							{{ periodOption.label }}
						</button>
					</ScrollRow>
				</div>
			</template>
			<template #tabs>
				<PluginTabs />
			</template>
		</SectionHeader>

		<div v-if="!rows.length" class="top-relative__empty">
			<p>Growth data is not yet available for this period. Check back soon.</p>
		</div>

		<div v-else class="top-relative__wrapper" scroll-region>
			<table class="top-relative__table">
				<thead class="top-relative__head">
					<tr>
						<th scope="col" class="top-relative__head-cell top-relative__head-cell--rank">#</th>
						<th scope="col" class="top-relative__head-cell">Plugin</th>
						<th scope="col" class="top-relative__head-cell top-relative__head-cell--numeric">Change</th>
						<th scope="col" class="top-relative__head-cell top-relative__head-cell--numeric">Installs</th>
						<th scope="col" class="top-relative__head-cell"><span class="top-relative__head-cell-label">Stats</span></th>
					</tr>
				</thead>
				<tbody @click="visitTableLink">
					<tr
						v-for="(entry, index) in rows"
						:key="entry.plugin.id"
						class="top-relative__row"
						:class="index % 2 === 0 ? 'top-relative__row--even' : 'top-relative__row--odd'"
					>
						<td class="top-relative__cell top-relative__cell--rank">{{ entry.rank }}</td>
						<td class="top-relative__cell">
							<div class="top-relative__plugin">
								<a
									:href="`https://runelite.net/plugin-hub/show/${entry.plugin.name}`"
									target="_blank"
									rel="noopener noreferrer"
									class="top-relative__plugin-name"
								>{{ entry.plugin.display || entry.plugin.name }}</a>
								<span v-if="entry.plugin.author" class="top-relative__plugin-author">by {{ entry.plugin.author }}</span>
							</div>
						</td>
						<td class="top-relative__cell top-relative__cell--percent">
							{{ hasWindowBaseline(entry) ? (entry.pct_growth >= 0 ? '+' : '') + entry.pct_growth.toFixed(1) + '%' : '—' }}
						</td>
						<td class="top-relative__cell top-relative__cell--installs">
							<div class="top-relative__installs">
								<span
									class="top-relative__installs-total"
									:class="{ 'top-relative__installs-total--new': isNewPlugin(entry.plugin, page.props.serverTime) }"
								>{{ formatPluginInstalls(entry.plugin, page.props.serverTime) }}</span>
								<span class="top-relative__installs-gain">+{{ formatNumber(entry.absolute_growth) }}</span>
							</div>
						</td>
						<td class="top-relative__cell top-relative__cell--action">
							<a :href="show.url(entry.plugin.name)" class="top-relative__statistics-link">Stats</a>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.top-relative {
	@apply mx-auto flex w-full max-w-5xl flex-col gap-3 px-4 pt-2 sm:gap-6 sm:pt-4;
}

/* ── Top bar ── */

/* ── Period selector ── */

.top-relative__periods {
	@apply flex flex-shrink-0 flex-wrap gap-1.5 sm:gap-2;
}

.top-relative__period-button {
	@apply rounded-full px-3 py-1 text-sm font-medium transition-colors duration-100 sm:px-4;
}

.top-relative__period-button--active {
	background: #c54704;
	border: 1px solid #c54704;
	color: #fff;
}

.top-relative__period-button--inactive {
	@apply bg-neutral-800 text-gray-400;
	border: 1px solid #333;
}

.top-relative__period-button--inactive:hover {
	background: #3a2010;
	color: #ff6c21;
	border-color: rgba(255, 108, 33, 0.3);
}

/* ── Empty ── */

.top-relative__empty {
	@apply rounded-lg border border-neutral-700 bg-neutral-900 p-10 text-center text-gray-400;
}

/* ── Table wrapper ── */

.top-relative__wrapper {
	position: relative;
	@apply -mx-4 overflow-x-auto border-y border-neutral-700 sm:mx-0 sm:rounded-xl sm:border;
	scrollbar-width: thin;
	scrollbar-color: #c54704 #1a1a1a;
}

.top-relative__wrapper::-webkit-scrollbar {
	height: 6px;
}

.top-relative__wrapper::-webkit-scrollbar-track {
	background: #1a1a1a;
}

.top-relative__wrapper::-webkit-scrollbar-thumb {
	background-color: #c54704;
	border-radius: 4px;
}

/* ── Table ── */

.top-relative__table {
	@apply w-full text-left text-sm;
}

/* ── Head ── */

.top-relative__head {
	background: #0d0d0d;
	border-bottom: 1px solid #2a2a2a;
}

.top-relative__head-cell {
	@apply px-2 py-2 text-xs font-medium uppercase tracking-wider text-gray-400 sm:px-4 sm:py-3;
}

.top-relative__head-cell--rank {
	@apply w-8 text-right sm:w-12;
	padding-right: 0;
}

.top-relative__head-cell--numeric {
	@apply text-right;
	width: 1%;
	white-space: nowrap;
}

/* ── Rows ── */

.top-relative__row {
	@apply transition-colors duration-75;
	border-bottom: 1px solid #1e1e1e;
}

.top-relative__row--even {
	@apply bg-neutral-900;
}

.top-relative__row--odd {
	background: #222222;
}

.top-relative__row:hover {
	background: #3a2010;
}

/* ── Cells ── */

.top-relative__cell {
	@apply px-2 py-1.5 sm:px-4 sm:py-2.5;
}

.top-relative__cell--rank {
	@apply w-8 text-right text-sm font-medium tabular-nums text-gray-400 sm:w-12;
	padding-right: 0;
}

.top-relative__cell--installs {
	@apply text-right;
	width: 1%;
}

.top-relative__installs {
	@apply flex flex-col items-end gap-0;
}

.top-relative__installs-total {
	@apply text-sm font-bold tabular-nums text-gray-200;
}

.top-relative__installs-gain {
	@apply text-xs tabular-nums;
	color: #4ade80;
}

.top-relative__cell--percent {
	@apply text-right tabular-nums font-semibold;
	color: #86efac;
	width: 1%;
	white-space: nowrap;
}

.top-relative__cell--action {
	@apply text-right;
	width: 1%;
	white-space: nowrap;
}

/* ── Plugin name + author ── */

.top-relative__plugin {
	@apply flex flex-col gap-0 min-w-0;
}

.top-relative__plugin-name {
	@apply truncate text-sm font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.top-relative__plugin-author {
	@apply truncate text-xs text-gray-400;
}

/* ── Stats link ── */

.top-relative__statistics-link {
	@apply shrink-0 rounded px-2 py-1 text-xs font-medium transition-colors duration-100;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
}

.top-relative__statistics-link:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

.top-relative__head-cell-label {
	@apply sr-only;
}
@media (width < 40rem) {
	.top-relative {
		@apply gap-2 px-(--page-edge);
	}

	.top-relative__empty {
		@apply p-3;
	}

	.top-relative__periods {
		@apply -mx-(--page-edge) block;
	}

	.top-relative__period-button {
		@apply relative inline-flex min-w-11 flex-shrink-0 items-center justify-center;
		min-height: 1.875rem;
		margin-block: 0.4375rem;
		border-width: 0;
	}

	.top-relative__period-button::after {
		@apply absolute;
		content: '';
		inset: -0.4375rem 0;
	}

	.top-relative__period-button--inactive,
	.top-relative__period-button--inactive:hover {
		box-shadow: inset 0 0 0 1px #333;
	}

	.top-relative__period-button--inactive:hover {
		box-shadow: inset 0 0 0 1px rgba(255, 108, 33, 0.3);
	}

	.top-relative__wrapper {
		@apply -mx-(--page-edge) overflow-visible;
	}

	.top-relative__head {
		display: none;
	}

	.top-relative__table,
	.top-relative__table tbody {
		@apply block;
	}

	.top-relative__row {
		@apply relative grid min-h-16 items-start gap-x-3 py-3 pr-(--page-chevron-room) pl-(--page-edge);
		grid-template-columns: auto minmax(0, 1fr) auto;
		border-bottom: 1px solid #2e2e2e;
	}

	.top-relative__row:last-child {
		border-bottom: 0;
	}

	.top-relative__row--even,
	.top-relative__row--odd {
		background: #171717;
	}

	.top-relative__row:active {
		background: #3a2010;
	}

	.top-relative__cell {
		@apply block w-auto p-0 text-right;
	}

	.top-relative__cell--rank {
		@apply min-w-7 leading-6;
		grid-column: 1;
		grid-row: 1 / span 2;
	}

	.top-relative__cell:nth-child(2) {
		@apply min-w-0 text-left;
		grid-column: 2;
		grid-row: 1 / span 2;
	}

	.top-relative__plugin {
		@apply gap-0.5;
	}

	.top-relative__plugin-name {
		@apply text-base whitespace-normal;
		overflow-wrap: anywhere;
	}

	.top-relative__plugin-author {
		@apply text-sm whitespace-normal;
		overflow-wrap: anywhere;
	}

	.top-relative__cell--percent {
		@apply text-base;
		grid-column: 3;
		grid-row: 1;
	}

	.top-relative__cell--installs {
		grid-column: 3;
		grid-row: 2;
	}

	.top-relative__installs-total {
		@apply text-sm font-normal text-gray-300;
	}

	.top-relative__installs-total:not(.top-relative__installs-total--new)::before {
		@apply bg-gray-400;
		content: '';
		display: inline-block;
		width: 0.85em;
		height: 0.85em;
		margin-right: 0.3em;
		vertical-align: -0.05em;
		-webkit-mask: var(--icon-installs) center / contain no-repeat;
		mask: var(--icon-installs) center / contain no-repeat;
	}

	.top-relative__installs-gain {
		@apply text-sm;
	}

	.top-relative__cell--action {
		display: contents;
	}

	.top-relative__statistics-link,
	.top-relative__statistics-link:hover {
		@apply absolute inset-0 z-1 rounded-none border-0 bg-transparent p-0 text-sm;
		color: transparent;
	}

	.top-relative__statistics-link::after {
		@apply absolute top-1/2 right-(--page-chevron) size-2;
		content: '';
		border-top: 2px solid #737373;
		border-right: 2px solid #737373;
		transform: translateY(-50%) rotate(45deg);
	}

	.top-relative__statistics-link:focus-visible {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}
}
</style>
