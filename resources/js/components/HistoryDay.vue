<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { show } from '@/actions/App/Http/Controllers/PluginController';
import { dayTitle } from '@/utils/history';
import type { HistoryDay, HistoryPlugin, HistoryUpdate } from '@/utils/history';
import { dayOfMonth, weekdayName } from '@/utils/historyWeeks';

const props = defineProps<{
	day: HistoryDay;
}>();

const emit = defineEmits<{
	open: [update: HistoryUpdate, opener: HTMLElement];
}>();

type GroupKey = 'releases' | 'restored' | 'removals';

const SHOWN_ROWS = 5;
const FOLD_AFTER = 7;

const GROUPS: readonly { key: GroupKey; label: string; tone: string }[] = [
	{ key: 'releases', label: 'Released', tone: 'released' },
	{ key: 'restored', label: 'Restored', tone: 'restored' },
	{ key: 'removals', label: 'Removed', tone: 'removed' },
];

const expanded = ref<ReadonlySet<GroupKey>>(new Set());

const groups = computed(() =>
	GROUPS.filter((group) => props.day[group.key].length > 0).map((group) => {
		const plugins: HistoryPlugin[] = props.day[group.key];
		const folds = plugins.length > FOLD_AFTER;
		const open = expanded.value.has(group.key);

		return {
			...group,
			count: plugins.length,
			folds,
			open,
			rows: folds && !open ? plugins.slice(0, SHOWN_ROWS) : plugins,
			hidden: plugins.length - SHOWN_ROWS,
			listId: `history-${props.day.date}-${group.key}`,
		};
	}),
);

function toggle(key: GroupKey): void {
	const next = new Set(expanded.value);

	if (next.has(key)) {
		next.delete(key);
	} else {
		next.add(key);
	}

	expanded.value = next;
}

function openUpdate(update: HistoryUpdate, event: MouseEvent): void {
	if (event.currentTarget instanceof HTMLElement) {
		emit('open', update, event.currentTarget);
	}
}
</script>

<template>
	<section class="history-day" :data-date="day.date">
		<h4 class="history-day__date">
			<time class="history-day__date-inner" :datetime="day.date" :title="dayTitle(day.date, true)">
				<span class="history-day__number">{{ dayOfMonth(day.date) }}</span>
				<span class="history-day__weekday">{{ weekdayName(day.date) }}</span>
			</time>
		</h4>
		<div class="history-day__items">
			<button
				v-for="update in day.updates"
				:key="update.key"
				type="button"
				class="history-day__update"
				aria-haspopup="dialog"
				@click="openUpdate(update, $event)"
			>
				<svg class="history-day__update-flag" viewBox="0 0 16 16" aria-hidden="true">
					<path d="M3.5 1.5v13" stroke="currentColor" stroke-width="1.6" fill="none" stroke-linecap="round" />
					<path d="M4.2 2.2h8.6l-2.1 3.1 2.1 3.1H4.2z" fill="currentColor" />
				</svg>
				<span class="history-day__update-label">{{ update.heading }}</span>
				<span v-if="update.kind" class="history-day__update-kind">{{ update.kind }}</span>
			</button>
			<div v-for="group in groups" :key="group.key" class="history-day__group">
				<span :class="`history-day__chip history-day__chip--${group.tone}`">
					{{ group.label }}
					<span v-if="group.count > 1" class="history-day__chip-count">{{ group.count }}</span>
				</span>
				<ul :id="group.listId" class="history-day__names">
					<li v-for="(plugin, index) in group.rows" :key="`${plugin.name}-${index}`" class="history-day__row">
						<Link :href="show.url(plugin.name)" class="history-day__name">{{ plugin.display }}</Link>
						<span v-if="plugin.author" class="history-day__author">{{ plugin.author }}</span>
					</li>
				</ul>
				<button
					v-if="group.folds"
					type="button"
					class="history-day__more"
					:aria-expanded="group.open"
					:aria-controls="group.listId"
					@click="toggle(group.key)"
				>
					{{ group.open ? 'Show less' : `+${group.hidden} more` }}
				</button>
			</div>
		</div>
	</section>
</template>

<style scoped>
@reference "tailwindcss";

.history-day {
	@apply grid gap-2.5 py-2.5;
	grid-template-columns: 32px minmax(0, 1fr);
	border-bottom: 1px solid #2a2a2a;
}

.history-day:last-child {
	border-bottom: 0;
}

.history-day__date {
	@apply m-0;
}

.history-day__date-inner {
	@apply flex flex-col items-center pt-px;
	line-height: 1.1;
}

.history-day__number {
	@apply text-base font-semibold tabular-nums text-gray-200;
}

.history-day__weekday {
	@apply text-[11px] font-medium text-gray-500;
}

.history-day__items {
	@apply flex min-w-0 flex-col gap-2;
}

.history-day__update {
	@apply flex min-w-0 items-center gap-2 rounded-lg px-2.5 py-1.5 text-left;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.3);
	transition:
		background-color 0.1s,
		border-color 0.1s;
}

.history-day__update:hover {
	background: rgba(197, 71, 4, 0.32);
	border-color: rgba(255, 108, 33, 0.55);
}

.history-day__update:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 2px;
}

.history-day__update-flag {
	@apply flex-none;
	width: 13px;
	height: 13px;
	color: #ff6c21;
}

.history-day__update-label {
	@apply min-w-0 text-[13px] font-semibold text-white;
	overflow-wrap: anywhere;
}

.history-day__update-kind {
	@apply ml-auto flex-none rounded-full px-2 py-px text-[11px] text-gray-300 capitalize;
	background: #2a2a2a;
}

.history-day__group {
	@apply flex min-w-0 flex-col items-start gap-1.5;
}

.history-day__chip {
	@apply inline-flex items-center gap-1.5 rounded-full px-2 py-px text-[11.5px] font-medium whitespace-nowrap;
}

.history-day__chip-count {
	@apply tabular-nums;
	opacity: 0.75;
}

.history-day__chip--released {
	background: rgba(74, 222, 128, 0.12);
	color: #86efac;
}

.history-day__chip--restored {
	background: rgba(96, 165, 250, 0.12);
	color: #93c5fd;
}

.history-day__chip--removed {
	background: rgba(248, 113, 113, 0.12);
	color: #fca5a5;
}

.history-day__names {
	@apply flex w-full min-w-0 list-none flex-col gap-0.5 p-0;
}

.history-day__row {
	@apply text-[13px] text-gray-200;
	line-height: 1.35;
	overflow-wrap: anywhere;
}

.history-day__name {
	@apply text-gray-200;
}

.history-day__name:hover {
	@apply underline;
	color: #fb923c;
}

.history-day__author {
	@apply ml-1.5 text-[11.5px] text-gray-500;
}

.history-day__more {
	@apply rounded-full px-2.5 py-px text-[11.5px] font-medium;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
	transition:
		background-color 0.1s,
		color 0.1s,
		border-color 0.1s;
}

.history-day__more:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}
</style>
