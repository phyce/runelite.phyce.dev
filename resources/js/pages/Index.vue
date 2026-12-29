<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { show } from '@/actions/App/Http/Controllers/PluginController';
import PluginTabs from '@/components/PluginTabs.vue';
import SectionHeader from '@/components/SectionHeader.vue';
import SortSheet from '@/components/SortSheet.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Plugin } from '@/types';
import { edgeFades, edgeFadeWriter, remInPixels } from '@/utils/edgeFade';
import { comparePluginNames, formatDate, formatNumber, formatPluginAllTimeHigh, formatPluginInstalls, isNewAllTimeHigh, isNewPlugin, truncateString } from '@/utils/formatting';
import { useListState } from '@/utils/listState';
import { holdPluginList } from '@/utils/pluginList';
import { visitTableLink } from '@/utils/tableLinks';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	plugins: Plugin[];
}>();

const page = usePage();


type SortField = keyof Plugin;
type SortDirection = 'asc' | 'desc';

const columns: { field: SortField; label: string }[] = [
	{ field: 'name', label: 'Plugin' },
	{ field: 'current_installs', label: 'Installs' },
	{ field: 'all_time_high', label: 'All-Time High' },
	{ field: 'description', label: 'Description' },
	{ field: 'updated_on', label: 'Updated' },
];

const { sortField, sortDirection } = useListState(
	'pluginsList',
	{ sortField: 'current_installs' as SortField, sortDirection: 'desc' as SortDirection },
	{ sortField: columns.map((column) => column.field), sortDirection: ['asc', 'desc'] },
);

function handleSort(field: SortField): void {
	if (sortField.value === field) {
		sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc';
	} else {
		sortField.value = field;
		sortDirection.value = field === 'name' ? 'asc' : 'desc';
	}
}

const sortOptions: { key: string; label: string }[] = [
	{ key: 'name:asc', label: 'Name, A to Z' },
	{ key: 'name:desc', label: 'Name, Z to A' },
	{ key: 'current_installs:desc', label: 'Most installs' },
	{ key: 'current_installs:asc', label: 'Fewest installs' },
	{ key: 'all_time_high:desc', label: 'Highest all-time high' },
	{ key: 'all_time_high:asc', label: 'Lowest all-time high' },
	{ key: 'description:asc', label: 'Description, A to Z' },
	{ key: 'description:desc', label: 'Description, Z to A' },
	{ key: 'updated_on:desc', label: 'Recently updated' },
	{ key: 'updated_on:asc', label: 'Least recently updated' },
];

const currentSortKey = computed(() => `${sortField.value}:${sortDirection.value}`);

function chooseSort(key: string): void {
	const [field, direction] = key.split(':') as [SortField, SortDirection];
	sortField.value = field;
	sortDirection.value = direction;
}

function sortIndicator(field: SortField): string {
	if (sortField.value !== field) return '↕';
	return sortDirection.value === 'asc' ? '↑' : '↓';
}

function ariaSort(field: SortField): 'ascending' | 'descending' | 'none' {
	if (sortField.value !== field) {
		return 'none';
	}

	return sortDirection.value === 'asc' ? 'ascending' : 'descending';
}

const sortedPlugins = computed(() => {
	return [...props.plugins].sort((firstPlugin, secondPlugin) => {
		if (sortField.value === 'name') {
			return sortDirection.value === 'asc' ? comparePluginNames(firstPlugin, secondPlugin) : comparePluginNames(secondPlugin, firstPlugin);
		}
		const firstValue = firstPlugin[sortField.value];
		const secondValue = secondPlugin[sortField.value];
		if (typeof firstValue === 'number' && typeof secondValue === 'number') {
			return sortDirection.value === 'asc' ? firstValue - secondValue : secondValue - firstValue;
		}
		return sortDirection.value === 'asc'
			? String(firstValue).localeCompare(String(secondValue))
			: String(secondValue).localeCompare(String(firstValue));
	});
});

const FADE_RAMP_REM = 6;

const scrollArea = ref<HTMLElement>();
const tableWrapper = ref<HTMLElement>();
const stickyScrollbar = ref<HTMLElement>();
const scrollWidth = ref(0);

let resizeObserver: ResizeObserver | null = null;

onMounted(() => holdPluginList(props.plugins));

onMounted(() => {
	const area = scrollArea.value;
	const wrapper = tableWrapper.value;
	const sticky = stickyScrollbar.value;
	if (!area || !wrapper || !sticky) return;

	const fadeRamp = remInPixels(FADE_RAMP_REM);
	const writeFades = edgeFadeWriter(area, '--plugin-table-fade-start', '--plugin-table-fade-end');

	const updateScrollState = () => {
		const box = { scrollLeft: wrapper.scrollLeft, scrollWidth: wrapper.scrollWidth, clientWidth: wrapper.clientWidth };
		scrollWidth.value = box.scrollWidth;
		writeFades(edgeFades(box, fadeRamp));
	};
	updateScrollState();

	resizeObserver = new ResizeObserver(updateScrollState);
	resizeObserver.observe(wrapper);

	let syncing = false;
	wrapper.addEventListener('scroll', () => {
		updateScrollState();
		if (syncing) return;
		syncing = true;
		sticky.scrollLeft = wrapper.scrollLeft;
		syncing = false;
	});
	sticky.addEventListener('scroll', () => {
		if (syncing) return;
		syncing = true;
		wrapper.scrollLeft = sticky.scrollLeft;
		syncing = false;
	});
});

onUnmounted(() => {
	resizeObserver?.disconnect();
});
</script>

<template>
	<div class="plugin-table__header">
		<SectionHeader title="All Plugins" subtitle="Every plugin on the RuneLite Plugin Hub for OldSchool RuneScape.">
			<template #tabs>
				<PluginTabs />
			</template>
		</SectionHeader>
	</div>

	<div class="plugin-table__bar">
		<p class="plugin-table__count">{{ formatNumber(plugins.length) }} plugins</p>
		<SortSheet :options="sortOptions" :current="currentSortKey" @choose="chooseSort" />
	</div>

	<div ref="scrollArea" class="plugin-table__scroll-area">
		<div ref="tableWrapper" class="plugin-table__wrapper" scroll-region>
		<table class="plugin-table">
			<thead class="plugin-table__head">
				<tr>
					<th
						v-for="column in columns"
						:key="column.field"
						scope="col"
						class="plugin-table__head-cell plugin-table__head-cell--sortable"
						:class="{ 'plugin-table__head-cell--right': column.field === 'updated_on' }"
						:aria-sort="ariaSort(column.field)"
					>
						<button type="button" class="plugin-table__sort-button" @click="handleSort(column.field)">
							{{ column.label }}
							<span :class="sortField === column.field ? 'plugin-table__sort--active' : 'plugin-table__sort--inactive'" aria-hidden="true">{{ sortIndicator(column.field) }}</span>
						</button>
					</th>
					<th scope="col" class="plugin-table__head-cell"><span class="plugin-table__head-cell-label">Stats</span></th>
				</tr>
			</thead>
			<tbody @click="visitTableLink">
				<tr
					v-for="(plugin, index) in sortedPlugins"
					:key="plugin.id"
					:title="plugin.warning"
					class="plugin-table__row"
					:class="index % 2 === 0 ? 'plugin-table__row--even' : 'plugin-table__row--odd'"
				>
					<td class="plugin-table__cell">
						<a
							class="plugin-table__name-link"
							:href="`https://runelite.net/plugin-hub/show/${plugin.name}`"
							target="_blank"
							rel="noopener noreferrer"
						>{{ plugin.display || plugin.name }}</a>
						<span v-if="plugin.author" class="plugin-table__author">by {{ plugin.author }}</span>
					</td>
					<td
						class="plugin-table__cell plugin-table__cell--numeric"
						:class="{ 'plugin-table__cell--new': isNewPlugin(plugin, page.props.serverTime) }"
					>{{ formatPluginInstalls(plugin, page.props.serverTime) }}</td>
					<td
						class="plugin-table__cell plugin-table__cell--numeric plugin-table__cell--secondary"
						:class="{ 'plugin-table__cell--new': isNewAllTimeHigh(plugin, page.props.serverTime) }"
					>{{ formatPluginAllTimeHigh(plugin, page.props.serverTime) }}</td>
					<td class="plugin-table__cell plugin-table__cell--description">{{ truncateString(plugin.description, 100) }}</td>
					<td class="plugin-table__cell plugin-table__cell--secondary plugin-table__cell--date">{{ formatDate(plugin.updated_on) }}</td>
					<td class="plugin-table__cell plugin-table__cell--action">
						<a :href="show.url(plugin.name)" class="plugin-table__statistics-link">Stats</a>
					</td>
				</tr>
			</tbody>
		</table>
		</div>
		<div class="plugin-table__fade plugin-table__fade--left" aria-hidden="true" />
		<div class="plugin-table__fade plugin-table__fade--right" aria-hidden="true" />
	</div>

	<div ref="stickyScrollbar" class="plugin-table__scrollbar">
		<div :style="{ width: scrollWidth + 'px' }" class="plugin-table__scrollbar-spacer" />
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.plugin-table__header {
	@apply mx-auto w-full max-w-5xl px-4 pt-2 sm:py-4;
}

.plugin-table__scroll-area {
	@apply relative overflow-hidden sm:rounded-xl;
}

.plugin-table__fade {
	@apply pointer-events-none absolute inset-y-0 w-8;
}

.plugin-table__fade--left {
	@apply left-0 sm:rounded-l-xl;
	opacity: var(--plugin-table-fade-start, 0);
	background:
		linear-gradient(to right, rgba(255, 108, 33, 0.07), transparent 40%),
		linear-gradient(
			to right,
			rgba(13, 13, 13, 0.92) 0%,
			rgba(13, 13, 13, 0.74) 20%,
			rgba(13, 13, 13, 0.5) 42%,
			rgba(13, 13, 13, 0.26) 65%,
			rgba(13, 13, 13, 0.08) 84%,
			rgba(13, 13, 13, 0) 100%
		);
}

.plugin-table__fade--right {
	@apply right-0 sm:rounded-r-xl;
	opacity: var(--plugin-table-fade-end, 0);
	background:
		linear-gradient(to left, rgba(255, 108, 33, 0.07), transparent 40%),
		linear-gradient(
			to left,
			rgba(13, 13, 13, 0.92) 0%,
			rgba(13, 13, 13, 0.74) 20%,
			rgba(13, 13, 13, 0.5) 42%,
			rgba(13, 13, 13, 0.26) 65%,
			rgba(13, 13, 13, 0.08) 84%,
			rgba(13, 13, 13, 0) 100%
		);
}

.plugin-table__wrapper {
	position: relative;
	@apply overflow-x-auto border-y border-neutral-700 sm:rounded-xl sm:border;
	scrollbar-width: none;
}

.plugin-table__wrapper::-webkit-scrollbar {
	display: none;
}

.plugin-table {
	@apply w-full text-left text-sm;
}

.plugin-table__head {
	background: #0d0d0d;
	border-bottom: 1px solid #2a2a2a;
}

.plugin-table__head-cell {
	@apply px-4 py-3 text-xs font-medium uppercase tracking-wider text-gray-400;
	white-space: nowrap;
}

.plugin-table__head-cell--sortable {
	@apply relative cursor-pointer select-none;
}

.plugin-table__sort-button {
	text-transform: inherit;
	text-align: inherit;
	cursor: inherit;
}

.plugin-table__sort-button::after {
	@apply absolute inset-0;
	content: '';
}

.plugin-table__sort-button:focus-visible {
	outline: none;
}

.plugin-table__sort-button:focus-visible::after {
	outline: 2px solid #ff6c21;
	outline-offset: -2px;
}

.plugin-table__head-cell--sortable:hover {
	color: #ff6c21;
}

.plugin-table__head-cell--right {
	@apply text-right;
}

.plugin-table__sort--active {
	color: #ff6c21;
}

.plugin-table__sort--inactive {
	@apply text-gray-700;
}

.plugin-table__row {
	@apply transition-colors duration-75;
	border-bottom: 1px solid #1e1e1e;
}

.plugin-table__row--even {
	@apply bg-neutral-900;
}

.plugin-table__row--odd {
	background: #222222;
}

.plugin-table__row:hover {
	background: #3a2010;
}

.plugin-table__cell {
	@apply px-4 py-2.5 text-gray-300;
}

.plugin-table__cell--numeric {
	@apply tabular-nums font-medium text-gray-200;
	width: 1%;
	white-space: nowrap;
}

.plugin-table__cell--secondary {
	@apply text-gray-400;
}

.plugin-table__cell--new {
	@apply text-gray-200;
}

.plugin-table__cell--description {
	@apply text-gray-400;
}

.plugin-table__cell--date {
	@apply text-right;
	width: 1%;
	white-space: nowrap;
}

.plugin-table__cell--action {
	@apply text-right;
	width: 1%;
	white-space: nowrap;
}

.plugin-table__name-link {
	@apply font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.plugin-table__author {
	@apply ml-1.5 text-xs text-gray-400;
}

.plugin-table__statistics-link {
	@apply rounded px-2 py-1 text-xs font-medium transition-colors duration-100;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
}

.plugin-table__statistics-link:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

.plugin-table__scrollbar {
	@apply sticky bottom-0 overflow-x-auto overflow-y-hidden;
	scrollbar-width: thin;
	scrollbar-color: #c54704 #1a1a1a;
}

.plugin-table__scrollbar::-webkit-scrollbar {
	height: 6px;
}

.plugin-table__scrollbar::-webkit-scrollbar-track {
	background: #1a1a1a;
}

.plugin-table__scrollbar::-webkit-scrollbar-thumb {
	background-color: #c54704;
	border-radius: 4px;
}

.plugin-table__scrollbar-spacer {
	@apply h-px;
}

.plugin-table__head-cell-label {
	@apply sr-only;
}
.plugin-table__bar {
	display: none;
}

@media (width < 40rem) {
	.plugin-table__header {
		@apply px-(--page-edge);
	}

	.plugin-table__bar {
		@apply flex items-center justify-between gap-3 px-(--page-edge) py-2;
	}

	.plugin-table__count {
		@apply text-sm text-gray-400 tabular-nums;
	}

	.plugin-table__wrapper {
		@apply overflow-visible;
	}

	.plugin-table__fade,
	.plugin-table__scrollbar,
	.plugin-table__head {
		display: none;
	}

	.plugin-table,
	.plugin-table tbody {
		@apply block;
	}

	.plugin-table__row {
		@apply relative grid min-h-16 items-start gap-x-3 gap-y-0.5 py-3 pr-(--page-chevron-room) pl-(--page-edge);
		grid-template-columns: minmax(0, 1fr) auto;
		border-bottom: 1px solid #2e2e2e;
	}

	.plugin-table__row:last-child {
		border-bottom: 0;
	}

	.plugin-table__row--even,
	.plugin-table__row--odd {
		background: #171717;
	}

	.plugin-table__row:active {
		background: #3a2010;
	}

	.plugin-table__cell {
		@apply block w-auto p-0;
	}

	.plugin-table__cell--description {
		display: none;
	}

	.plugin-table__cell:first-child {
		@apply flex min-w-0 flex-col gap-0.5;
		grid-column: 1;
		grid-row: 1 / span 2;
	}

	.plugin-table__name-link {
		@apply text-base;
		overflow-wrap: anywhere;
	}

	.plugin-table__author {
		@apply ml-0 text-sm;
		overflow-wrap: anywhere;
	}

	.plugin-table__cell--date {
		@apply text-left text-sm whitespace-normal;
		grid-column: 1 / span 2;
		grid-row: 3;
	}

	.plugin-table__cell--date::before {
		content: 'Updated ';
	}

	.plugin-table__cell--numeric {
		@apply text-right text-base;
		grid-column: 2;
		grid-row: 1;
	}

	.plugin-table__cell--numeric.plugin-table__cell--secondary {
		display: none;
	}

	.plugin-table__cell--numeric:not(.plugin-table__cell--secondary):not(.plugin-table__cell--new)::before {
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

	.plugin-table__cell--action {
		display: contents;
	}

	.plugin-table__statistics-link,
	.plugin-table__statistics-link:hover {
		@apply absolute inset-0 z-1 rounded-none border-0 bg-transparent p-0 text-sm;
		color: transparent;
	}

	.plugin-table__statistics-link::after {
		@apply absolute top-1/2 right-(--page-chevron) size-2;
		content: '';
		border-top: 2px solid #737373;
		border-right: 2px solid #737373;
		transform: translateY(-50%) rotate(45deg);
	}

	.plugin-table__statistics-link:focus-visible {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}
}
</style>
