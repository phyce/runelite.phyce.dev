<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { popular, show } from '@/actions/App/Http/Controllers/TagController';
import ScrollRow from '@/components/ScrollRow.vue';
import SectionHeader from '@/components/SectionHeader.vue';
import TagTabs from '@/components/TagTabs.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { TagPeriod, TagRankEntry, TagRankings } from '@/types';
import { formatNumber, formatSignedNumber, formatSignedPercent } from '@/utils/formatting';
import { RANKING_PERIODS_WITH_ALL_TIME } from '@/utils/periods';
import { PERIOD_CACHE_TAG } from '@/utils/prefetch';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	rankings: TagRankings | null;
	period: TagPeriod;
}>();

const currentPeriod = ref<TagPeriod>(props.period);

let latestPeriodRequest = 0;

function setPeriod(period: TagPeriod): void {
	currentPeriod.value = period;

	const request = ++latestPeriodRequest;

	router.get(
		popular.url(),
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

const isAllTime = computed(() => props.period === 'all');
const growthLabel = computed(() => (isAllTime.value ? 'Total installs' : 'Installs gained'));
const subtitle = computed(() => (isAllTime.value
	? 'Ranked by total install count across each tag\'s plugins.'
	: 'Ranked by total install count gained in the selected time period.'));

const rows = computed((): TagRankEntry[] => props.rankings?.entries ?? []);
</script>

<template>
	<div class="tags-popular">
		<SectionHeader title="Most Popular Tags" :subtitle="subtitle" wide-controls>
			<template #controls>
				<div class="tags-popular__periods">
					<ScrollRow>
						<button
							v-for="periodOption in RANKING_PERIODS_WITH_ALL_TIME"
							:key="periodOption.value"
							class="tags-popular__period-button"
							:class="currentPeriod === periodOption.value ? 'tags-popular__period-button--active' : 'tags-popular__period-button--inactive'"
							@click="setPeriod(periodOption.value)"
						>
							{{ periodOption.label }}
						</button>
					</ScrollRow>
				</div>
			</template>
			<template #tabs>
				<TagTabs />
			</template>
		</SectionHeader>

		<div v-if="!rows.length" class="tags-popular__empty">
			<p>Tag growth data is not yet available for this period. Check back soon.</p>
		</div>

		<div v-else class="tags-popular__wrapper" scroll-region>
			<table class="tags-popular__table">
				<thead class="tags-popular__head">
					<tr>
						<th scope="col" class="tags-popular__head-cell tags-popular__head-cell--rank">#</th>
						<th scope="col" class="tags-popular__head-cell">Tag</th>
						<th scope="col" class="tags-popular__head-cell tags-popular__head-cell--numeric">Plugins</th>
						<th scope="col" class="tags-popular__head-cell tags-popular__head-cell--numeric">{{ growthLabel }}</th>
						<th scope="col" class="tags-popular__head-cell tags-popular__head-cell--numeric">Change</th>
						<th scope="col" class="tags-popular__head-cell"><span class="tags-popular__head-cell-label">Plugins</span></th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="(entry, index) in rows"
						:key="entry.slug"
						class="tags-popular__row"
						:class="index % 2 === 0 ? 'tags-popular__row--even' : 'tags-popular__row--odd'"
					>
						<td class="tags-popular__cell tags-popular__cell--rank">{{ entry.rank }}</td>
						<td class="tags-popular__cell">
							<Link :href="show.url(entry.slug)" class="tags-popular__name">{{ entry.name }}</Link>
						</td>
						<td class="tags-popular__cell tags-popular__cell--numeric">{{ formatNumber(entry.plugin_count) }}</td>
						<td class="tags-popular__cell tags-popular__cell--numeric">
							<div class="tags-popular__installs">
								<span v-if="isAllTime" class="tags-popular__installs-total">{{ formatNumber(entry.absolute_growth) }}</span>
								<template v-else>
									<span
										class="tags-popular__installs-gain"
										:class="entry.absolute_growth >= 0 ? 'tags-popular__installs-gain--up' : 'tags-popular__installs-gain--down'"
									>{{ formatSignedNumber(entry.absolute_growth) }}</span>
									<span class="tags-popular__installs-total-caption">of {{ formatNumber(entry.total_installs) }}</span>
								</template>
							</div>
						</td>
						<td class="tags-popular__cell tags-popular__cell--percent">
							<span class="tags-popular__percent-value">{{ formatSignedPercent(entry.pct_growth) }}</span>
						</td>
						<td class="tags-popular__cell tags-popular__cell--action">
							<Link :href="show.url(entry.slug)" class="tags-popular__view-link">View</Link>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.tags-popular {
	@apply mx-auto flex w-full max-w-5xl flex-col gap-3 px-4 pt-2 sm:gap-4 sm:pt-4;
}

.tags-popular__periods {
	@apply flex flex-shrink-0 flex-wrap gap-1.5 sm:gap-2;
}

.tags-popular__period-button {
	@apply rounded-full px-3 py-1 text-sm font-medium transition-colors duration-100 sm:px-4;
}

.tags-popular__period-button--active {
	background: #c54704;
	border: 1px solid #c54704;
	color: #fff;
}

.tags-popular__period-button--inactive {
	@apply bg-neutral-800 text-gray-400;
	border: 1px solid #333;
}

.tags-popular__period-button--inactive:hover {
	background: #3a2010;
	color: #ff6c21;
	border-color: rgba(255, 108, 33, 0.3);
}

.tags-popular__empty {
	@apply rounded-lg border border-neutral-700 bg-neutral-900 p-10 text-center text-gray-400;
}

.tags-popular__wrapper {
	position: relative;
	@apply -mx-4 overflow-x-auto border-y border-neutral-700 sm:mx-0 sm:rounded-xl sm:border;
}

.tags-popular__table {
	@apply w-full text-left text-sm;
}

.tags-popular__head {
	background: #0d0d0d;
	border-bottom: 1px solid #2a2a2a;
}

.tags-popular__head-cell {
	@apply px-2 py-2 text-xs font-medium uppercase tracking-wider text-gray-400 sm:px-4 sm:py-3;
	white-space: nowrap;
}

.tags-popular__head-cell--rank {
	@apply w-8 text-right sm:w-12;
	padding-right: 0;
}

.tags-popular__head-cell--numeric {
	@apply text-right;
	width: 1%;
}

.tags-popular__row {
	@apply transition-colors duration-75;
	border-bottom: 1px solid #1e1e1e;
}

.tags-popular__row--even {
	@apply bg-neutral-900;
}

.tags-popular__row--odd {
	background: #222222;
}

.tags-popular__row:hover {
	background: #3a2010;
}

.tags-popular__cell {
	@apply px-2 py-1.5 text-gray-300 sm:px-4 sm:py-2.5;
}

.tags-popular__cell--rank {
	@apply w-8 text-right text-sm font-medium tabular-nums text-gray-400 sm:w-12;
	padding-right: 0;
}

.tags-popular__cell--numeric {
	@apply text-right font-medium tabular-nums text-gray-200;
	width: 1%;
	white-space: nowrap;
}

.tags-popular__cell--percent {
	@apply text-right;
	width: 1%;
	white-space: nowrap;
}

.tags-popular__cell--action {
	@apply text-right;
	width: 1%;
	white-space: nowrap;
}

.tags-popular__name {
	@apply font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.tags-popular__installs {
	@apply flex flex-col items-end gap-0 sm:flex-row sm:items-baseline sm:justify-end sm:gap-1.5;
}

.tags-popular__installs-total {
	@apply text-sm font-bold tabular-nums text-gray-200;
}

.tags-popular__installs-gain {
	@apply text-sm font-bold tabular-nums;
}

.tags-popular__installs-gain--up {
	color: #4ade80;
}

.tags-popular__installs-gain--down {
	@apply text-gray-300;
}

.tags-popular__installs-total-caption {
	@apply text-xs tabular-nums text-gray-400;
}

.tags-popular__percent-value {
	@apply text-sm font-medium tabular-nums text-gray-300;
}

.tags-popular__view-link {
	@apply rounded px-2 py-1 text-xs font-medium transition-colors duration-100;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
}

.tags-popular__view-link:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

.tags-popular__head-cell-label {
	@apply sr-only;
}

@media (width < 40rem) {
	.tags-popular {
		@apply gap-2 px-(--page-edge);
	}

	.tags-popular__empty {
		@apply p-3;
	}

	.tags-popular__periods {
		@apply -mx-(--page-edge) block;
	}

	.tags-popular__period-button {
		@apply relative inline-flex min-w-11 flex-shrink-0 items-center justify-center;
		min-height: 1.875rem;
		margin-block: 0.4375rem;
		border-width: 0;
	}

	.tags-popular__period-button::after {
		@apply absolute;
		content: '';
		inset: -0.4375rem 0;
	}

	.tags-popular__period-button--inactive,
	.tags-popular__period-button--inactive:hover {
		box-shadow: inset 0 0 0 1px #333;
	}

	.tags-popular__period-button--inactive:hover {
		box-shadow: inset 0 0 0 1px rgba(255, 108, 33, 0.3);
	}

	.tags-popular__wrapper {
		@apply -mx-(--page-edge) overflow-visible;
	}

	.tags-popular__head {
		display: none;
	}

	.tags-popular__table,
	.tags-popular__table tbody {
		@apply block;
	}

	.tags-popular__row {
		@apply relative flex min-h-16 flex-wrap items-baseline gap-x-1 py-3 pr-(--page-chevron-room);
		padding-left: calc(var(--page-edge) + 2.5rem);
		border-bottom: 1px solid #2e2e2e;
	}

	.tags-popular__row:last-child {
		border-bottom: 0;
	}

	.tags-popular__row--even,
	.tags-popular__row--odd {
		background: #171717;
	}

	.tags-popular__row:active {
		background: #3a2010;
	}

	.tags-popular__cell {
		@apply block w-auto p-0 text-right text-base leading-6;
	}

	.tags-popular__cell--rank {
		@apply absolute top-3 left-(--page-edge) w-auto min-w-7 text-sm leading-6;
	}

	.tags-popular__cell:nth-child(2) {
		@apply min-w-0 flex-1 pr-2 text-left;
		order: 1;
	}

	.tags-popular__name {
		@apply text-base;
		overflow-wrap: anywhere;
	}

	.tags-popular__name::after {
		@apply absolute inset-0 z-1;
		content: '';
	}

	.tags-popular__name::before {
		@apply absolute top-1/2 right-(--page-chevron) size-2;
		content: '';
		border-top: 2px solid #737373;
		border-right: 2px solid #737373;
		transform: translateY(-50%) rotate(45deg);
	}

	.tags-popular__name:focus-visible {
		outline: none;
	}

	.tags-popular__name:focus-visible::after {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}

	.tags-popular__cell:nth-child(3) {
		@apply min-w-0 flex-1 text-left text-sm font-normal leading-5 text-gray-400;
		order: 4;
	}

	.tags-popular__cell:nth-child(3)::before {
		content: 'Plugins ';
	}

	.tags-popular__cell--action {
		display: none;
	}

	.tags-popular__row::before,
	.tags-popular__row::after {
		content: '';
		flex-basis: 100%;
		height: 0;
	}

	.tags-popular__row::before {
		order: 3;
	}

	.tags-popular__row::after {
		order: 6;
	}

	.tags-popular__cell:nth-child(4),
	.tags-popular__cell:nth-child(5),
	.tags-popular__installs {
		display: contents;
	}

	.tags-popular__installs-total,
	.tags-popular__installs-gain {
		@apply text-base leading-6;
		order: 2;
	}

	.tags-popular__installs-total-caption {
		@apply text-sm leading-5;
		order: 5;
	}

	.tags-popular__installs-total::before {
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

	.tags-popular__percent-value {
		@apply ml-auto text-sm leading-5;
		order: 7;
	}
}
</style>
