<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { cloud, show as tagShow } from '@/actions/App/Http/Controllers/TagController';
import SectionHeader from '@/components/SectionHeader.vue';
import SortSheet from '@/components/SortSheet.vue';
import TagTabs from '@/components/TagTabs.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { TagSummary } from '@/types';
import { formatNumber } from '@/utils/formatting';
import { useListState } from '@/utils/listState';
import { visitTableLink } from '@/utils/tableLinks';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	tags: TagSummary[];
	subtitle: string;
}>();

type SortField = 'name' | 'plugin_count' | 'total_installs';

const columns: { field: SortField; label: string; numeric: boolean }[] = [
	{ field: 'name', label: 'Tag', numeric: false },
	{ field: 'plugin_count', label: 'Plugins', numeric: true },
	{ field: 'total_installs', label: 'Installs', numeric: true },
];

const { searchInput, sortField, sortDirection } = useListState(
	'tagsList',
	{ searchInput: '', sortField: 'plugin_count' as SortField, sortDirection: 'desc' as 'asc' | 'desc' },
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
	{ key: 'plugin_count:desc', label: 'Most plugins' },
	{ key: 'plugin_count:asc', label: 'Fewest plugins' },
	{ key: 'total_installs:desc', label: 'Most installs' },
	{ key: 'total_installs:asc', label: 'Fewest installs' },
];

const currentSortKey = computed(() => `${sortField.value}:${sortDirection.value}`);

function chooseSort(key: string): void {
	const [field, direction] = key.split(':') as [SortField, 'asc' | 'desc'];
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

const sortedTags = computed(() => {
	return [...props.tags].sort((firstTag, secondTag) => {
		const firstValue = firstTag[sortField.value] ?? '';
		const secondValue = secondTag[sortField.value] ?? '';
		if (typeof firstValue === 'number' && typeof secondValue === 'number') {
			return sortDirection.value === 'asc' ? firstValue - secondValue : secondValue - firstValue;
		}
		return sortDirection.value === 'asc'
			? String(firstValue).localeCompare(String(secondValue))
			: String(secondValue).localeCompare(String(firstValue));
	});
});

const positionBySlug = computed(() => new Map(sortedTags.value.map((tag, index) => [tag.slug, index + 1])));

const visibleTags = computed(() => {
	const query = searchInput.value.trim().toLowerCase();
	if (!query) {
		return sortedTags.value;
	}
	return sortedTags.value.filter((tag) => tag.name.toLowerCase().includes(query));
});

</script>

<template>
	<div class="tags-index">
		<SectionHeader title="All Tags" :subtitle="subtitle">
			<template #controls>
				<Link :href="cloud.url()" class="tags-index__cloud-link">
					<svg class="tags-index__cloud-icon" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.3" aria-hidden="true">
						<circle cx="5.6" cy="6.2" r="3.6" />
						<circle cx="11.4" cy="5" r="2.3" />
						<circle cx="10.6" cy="11.4" r="3" />
					</svg>
					Tag Cloud
				</Link>
			</template>
			<template #tabs>
				<TagTabs />
			</template>
		</SectionHeader>

		<div class="tags-index__controls">
			<input
				v-model="searchInput"
				class="tags-index__search"
				type="text"
				placeholder="Search tags…"
				autocomplete="off"
				spellcheck="false"
				aria-label="Search tags"
			/>
			<span class="tags-index__count">
				{{ formatNumber(visibleTags.length) }} {{ visibleTags.length === 1 ? 'tag' : 'tags' }}
			</span>
			<SortSheet :options="sortOptions" :current="currentSortKey" @choose="chooseSort" />
		</div>

		<div v-if="!visibleTags.length" class="tags-index__empty">
			<p>No tags match “{{ searchInput }}”.</p>
		</div>

		<div v-else class="tags-index__wrapper" scroll-region>
			<table class="tags-index__table">
				<thead class="tags-index__head">
					<tr>
						<th scope="col" class="tags-index__head-cell tags-index__head-cell--rank" title="Position in the current order">#</th>
						<th
							v-for="column in columns"
							:key="column.field"
							scope="col"
							class="tags-index__head-cell tags-index__head-cell--sortable"
							:class="{ 'tags-index__head-cell--numeric': column.numeric }"
							:aria-sort="ariaSort(column.field)"
						>
							<button type="button" class="tags-index__sort-button" @click="handleSort(column.field)">
								{{ column.label }}
								<span :class="sortField === column.field ? 'tags-index__sort--active' : 'tags-index__sort--inactive'" aria-hidden="true">{{ sortIndicator(column.field) }}</span>
							</button>
						</th>
						<th scope="col" class="tags-index__head-cell"><span class="tags-index__head-cell-label">Plugins</span></th>
					</tr>
				</thead>
				<tbody @click="visitTableLink">
					<tr
						v-for="(tag, index) in visibleTags"
						:key="tag.slug"
						class="tags-index__row"
						:class="index % 2 === 0 ? 'tags-index__row--even' : 'tags-index__row--odd'"
					>
						<td class="tags-index__cell tags-index__cell--rank">{{ positionBySlug.get(tag.slug) }}</td>
						<td class="tags-index__cell">
							<a :href="tagShow.url(tag.slug)" class="tags-index__name">{{ tag.name }}</a>
						</td>
						<td class="tags-index__cell tags-index__cell--numeric">{{ formatNumber(tag.plugin_count) }}</td>
						<td class="tags-index__cell tags-index__cell--numeric tags-index__cell--secondary" title="Combined current installs of plugins using this tag">
							{{ formatNumber(tag.total_installs) }}
						</td>
						<td class="tags-index__cell tags-index__cell--action">
							<a :href="tagShow.url(tag.slug)" class="tags-index__plugins-link">Plugins</a>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.tags-index {
	@apply mx-auto flex w-full max-w-5xl flex-col gap-3 px-4 pt-2 sm:gap-4 sm:pt-4;
}

.tags-index__cloud-link {
	@apply inline-flex items-center gap-1.5 rounded-full px-3.5 py-1 text-sm font-semibold text-white no-underline transition-all duration-150;
	background: #c54704;
	box-shadow: 0 0 12px rgba(255, 108, 33, 0.35);
}

.tags-index__cloud-link:hover {
	box-shadow: 0 0 20px rgba(255, 108, 33, 0.6);
	transform: translateY(-1px);
}

.tags-index__cloud-icon {
	@apply h-4 w-4;
}

.tags-index__controls {
	@apply flex flex-wrap items-center gap-3;
}

.tags-index__search {
	@apply w-full max-w-sm rounded-md border border-neutral-600/70 bg-neutral-800 px-3 py-2 text-sm text-white placeholder:text-neutral-500 focus:border-orange-600/70 focus:outline-none focus:ring-1 focus:ring-orange-600/50;
}

.tags-index__count {
	@apply flex-shrink-0 text-xs tabular-nums text-gray-400;
}

.tags-index__empty {
	@apply rounded-xl border border-neutral-700 bg-neutral-900 p-6 text-sm text-gray-400;
}

.tags-index__wrapper {
	position: relative;
	@apply -mx-4 overflow-x-auto border-y border-neutral-700 sm:mx-0 sm:rounded-xl sm:border;
}

.tags-index__table {
	@apply w-full text-left text-sm;
}

.tags-index__head {
	background: #0d0d0d;
	border-bottom: 1px solid #2a2a2a;
}

.tags-index__head-cell {
	@apply px-2 py-2 text-xs font-medium uppercase tracking-wider text-gray-400 sm:px-4 sm:py-3;
	white-space: nowrap;
}

.tags-index__head-cell--sortable {
	@apply relative cursor-pointer select-none;
}

.tags-index__sort-button {
	text-transform: inherit;
	text-align: inherit;
	cursor: inherit;
}

.tags-index__sort-button::after {
	@apply absolute inset-0;
	content: '';
}

.tags-index__sort-button:focus-visible {
	outline: none;
}

.tags-index__sort-button:focus-visible::after {
	outline: 2px solid #ff6c21;
	outline-offset: -2px;
}

.tags-index__head-cell--sortable:hover {
	color: #ff6c21;
}

.tags-index__head-cell--rank {
	@apply w-8 text-right sm:w-12;
	padding-right: 0;
}

.tags-index__head-cell--numeric {
	@apply text-right;
}

.tags-index__sort--active {
	color: #ff6c21;
}

.tags-index__sort--inactive {
	@apply text-gray-700;
}

.tags-index__row {
	@apply transition-colors duration-75;
	border-bottom: 1px solid #1e1e1e;
}

.tags-index__row--even {
	@apply bg-neutral-900;
}

.tags-index__row--odd {
	background: #222222;
}

.tags-index__row:hover {
	background: #3a2010;
}

.tags-index__cell {
	@apply px-2 py-1.5 text-gray-300 sm:px-4 sm:py-2.5;
}

.tags-index__cell--rank {
	@apply w-8 text-right text-xs tabular-nums text-gray-500 sm:w-12;
	padding-right: 0;
}

.tags-index__cell--numeric {
	@apply text-right tabular-nums font-medium text-gray-200;
	white-space: nowrap;
}

.tags-index__cell--secondary {
	@apply text-gray-400;
}

.tags-index__cell--action {
	@apply text-right;
	width: 1%;
	white-space: nowrap;
}

.tags-index__name {
	@apply font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.tags-index__plugins-link {
	@apply rounded px-2 py-1 text-xs font-medium transition-colors duration-100;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
}

.tags-index__plugins-link:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

.tags-index__head-cell-label {
	@apply sr-only;
}

@media (width < 40rem) {
	.tags-index {
		@apply gap-2 px-(--page-edge);
	}

	.tags-index__empty {
		@apply p-3;
	}

	.tags-index__cloud-link {
		@apply relative;
	}

	.tags-index__cloud-link::after {
		@apply absolute inset-x-0 -inset-y-2;
		content: '';
	}

	.tags-index__controls {
		@apply gap-y-2;
	}

	.tags-index__search {
		@apply min-h-11 max-w-none basis-full text-base;
	}

	.tags-index__count {
		@apply flex-1 text-sm;
	}

	.tags-index__wrapper {
		@apply -mx-(--page-edge) overflow-visible;
	}

	.tags-index__head {
		display: none;
	}

	.tags-index__table,
	.tags-index__table tbody {
		@apply block;
	}

	.tags-index__row {
		@apply relative grid min-h-16 items-start gap-x-3 gap-y-0.5 py-3 pr-(--page-chevron-room) pl-(--page-edge);
		grid-template-columns: auto minmax(0, 1fr) auto;
		border-bottom: 1px solid #2e2e2e;
	}

	.tags-index__row:last-child {
		border-bottom: 0;
	}

	.tags-index__row--even,
	.tags-index__row--odd {
		background: #171717;
	}

	.tags-index__row:active {
		background: #3a2010;
	}

	.tags-index__cell {
		@apply block w-auto p-0 text-right text-base leading-6;
	}

	.tags-index__cell--rank {
		@apply w-auto min-w-9 text-sm leading-6;
		grid-column: 1;
		grid-row: 1 / span 2;
	}

	.tags-index__cell:nth-child(2) {
		@apply min-w-0 text-left;
		grid-column: 2;
		grid-row: 1;
	}

	.tags-index__name {
		@apply text-base;
		overflow-wrap: anywhere;
	}

	.tags-index__name::after {
		@apply absolute inset-0 z-1;
		content: '';
	}

	.tags-index__name::before {
		@apply absolute top-1/2 right-(--page-chevron) size-2;
		content: '';
		border-top: 2px solid #737373;
		border-right: 2px solid #737373;
		transform: translateY(-50%) rotate(45deg);
	}

	.tags-index__name:focus-visible {
		outline: none;
	}

	.tags-index__name:focus-visible::after {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}

	.tags-index__cell:nth-child(3) {
		@apply text-left text-sm font-normal leading-5 text-gray-400;
		grid-column: 2;
		grid-row: 2;
	}

	.tags-index__cell:nth-child(3)::before {
		content: 'Plugins ';
	}

	.tags-index__cell--action {
		display: none;
	}

	.tags-index__cell:nth-child(4) {
		@apply text-gray-200;
		grid-column: 3;
		grid-row: 1;
	}

	.tags-index__cell--numeric.tags-index__cell--secondary::before {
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
