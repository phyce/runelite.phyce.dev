<script setup lang="ts">
import { computed } from 'vue';
import ApiEndpointRow from '@/components/ApiEndpointRow.vue';
import SearchField from '@/components/SearchField.vue';
import { filterEndpointGroups } from '@/utils/apiDocumentation';
import type { ApiGroup } from '@/utils/apiDocumentation';
import { formatNumber } from '@/utils/formatting';
import { searchWords } from '@/utils/wordMatch';

const props = defineProps<{
	groups: ApiGroup[];
}>();

const emit = defineEmits<{ choose: [event: MouseEvent, id: string] }>();

const filter = defineModel<string>('filter', { required: true });
const open = defineModel<string[]>('open', { required: true });

const filtering = computed(() => searchWords(filter.value).length > 0);
const found = computed(() => (filtering.value ? filterEndpointGroups(props.groups, filter.value) : []));

function onToggle(key: string, event: Event): void {
	const isOpen = (event.target as HTMLDetailsElement).open;

	if (isOpen === open.value.includes(key)) {
		return;
	}

	const keys = props.groups.map((group) => group.key);

	open.value = keys.filter((candidate) => (candidate === key ? isOpen : open.value.includes(candidate)));
}
</script>

<template>
	<div class="api-list">
		<SearchField v-model="filter" label="Filter endpoints" clear-label="Clear filter" />

		<div v-if="filtering" class="api-list__found">
			<section v-for="group in found" :key="group.key" class="api-list__found-group" :aria-labelledby="`api-found-${group.key}`">
				<h2 :id="`api-found-${group.key}`" class="api-list__found-label">{{ group.label }}</h2>
				<ul class="api-list__rows">
					<li v-for="endpoint in group.endpoints" :key="endpoint.id">
						<ApiEndpointRow :endpoint="endpoint" @choose="emit('choose', $event, endpoint.id)" />
					</li>
				</ul>
			</section>
			<p v-if="!found.length" class="api-list__empty">No endpoints match</p>
		</div>

		<div v-show="!filtering" class="api-list__groups">
			<details v-for="group in groups" :key="group.key" class="api-list__group" :open="open.includes(group.key)" @toggle="onToggle(group.key, $event)">
				<summary class="api-list__summary">
					<h2 class="api-list__name">{{ group.label }}</h2>
					<span class="api-list__count">{{ formatNumber(group.endpoints.length) }}</span>
					<svg class="api-list__chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M9 6l6 6-6 6" />
					</svg>
				</summary>
				<ul class="api-list__rows api-list__rows--grouped">
					<li v-for="endpoint in group.endpoints" :key="endpoint.id">
						<ApiEndpointRow :endpoint="endpoint" @choose="emit('choose', $event, endpoint.id)" />
					</li>
				</ul>
			</details>
		</div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.api-list {
	@apply flex flex-col gap-3;
}

.api-list__groups {
	border-top: 1px solid #333;
}

.api-list__group {
	border-bottom: 1px solid #333;
}

.api-list__summary {
	@apply flex min-h-12 cursor-pointer list-none items-center gap-3 px-1;
}

.api-list__summary::-webkit-details-marker {
	display: none;
}

.api-list__summary:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: -2px;
}

.api-list__name {
	@apply min-w-0 flex-1 text-base font-semibold text-gray-100;
}

.api-list__count {
	@apply flex-none text-sm text-gray-400 tabular-nums;
}

.api-list__chevron {
	@apply flex-none text-gray-500 transition-transform duration-150;
}

.api-list__group[open] > .api-list__summary .api-list__chevron {
	transform: rotate(90deg);
}

.api-list__rows {
	@apply flex flex-col;
}

.api-list__rows--grouped {
	@apply pb-2;
}

.api-list__found {
	@apply flex flex-col gap-4;
}

.api-list__found-group {
	@apply flex flex-col gap-1;
}

.api-list__found-label {
	@apply px-1 text-[0.6875rem] font-semibold tracking-widest text-gray-500 uppercase;
}

.api-list__empty {
	@apply py-6 text-center text-base text-gray-400;
}

@media (prefers-reduced-motion: reduce) {
	.api-list__chevron {
		transition: none;
	}
}

@media (width < 40rem) {
	.api-list {
		@apply -mt-1 gap-1;
	}

	.api-list__summary {
		@apply px-0;
	}

	.api-list__chevron {
		margin-right: -0.3333rem;
	}

	.api-list__found-group {
		@apply gap-0;
	}

	.api-list__found-label {
		@apply px-0;
	}
}
</style>
