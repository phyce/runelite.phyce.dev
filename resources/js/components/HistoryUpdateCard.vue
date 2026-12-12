<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { show as pluginShow } from '@/actions/App/Http/Controllers/PluginController';
import { show as tagShow } from '@/actions/App/Http/Controllers/TagController';
import { formatNumber, formatSignedNumber, formatSignedPercent } from '@/utils/formatting';
import { typicalLine } from '@/utils/history';
import type { HistoryChange, HistoryUpdate } from '@/utils/history';

const props = defineProps<{
	update: HistoryUpdate;
}>();

const impact = computed(() => props.update.impact);

const typical = computed(() => typicalLine(impact.value?.typical ?? null));

const typicalTone = computed(() => `history-update__change-percent--${typical.value?.tone ?? 'flat'}`);

const leadersHeading = computed(() => {
	const days = impact.value?.windowDays ?? null;

	return days === null
		? "Plugins furthest ahead of the hub's growth afterwards"
		: `Plugins furthest ahead of the hub's growth in the following ${days} ${days === 1 ? 'day' : 'days'}`;
});

function changePercent(change: HistoryChange): number | null {
	if (change.changePercent !== null) {
		return change.changePercent;
	}

	return change.before > 0 ? ((change.after - change.before) / change.before) * 100 : null;
}

function changeValues(change: HistoryChange, format: (value: number) => string): string {
	return `${format(change.before)} → ${format(change.after)}`;
}

function changeText(change: HistoryChange): string | null {
	const percent = changePercent(change);

	return percent === null ? null : `(${formatSignedPercent(percent)})`;
}

function changeTone(change: HistoryChange): string {
	const direction = changePercent(change) ?? change.after - change.before;

	if (direction > 0) {
		return 'history-update__change-percent--up';
	}

	return direction < 0 ? 'history-update__change-percent--down' : 'history-update__change-percent--flat';
}

function gainText(gain: number, gainPercent: number | null): string {
	const text = `${formatSignedNumber(Math.round(gain))} installs`;

	return gainPercent === null ? text : `${text} (${formatSignedPercent(gainPercent)})`;
}
</script>

<template>
	<article class="history-update">
		<header class="history-update__header">
			<span class="history-update__badge">Game update</span>
			<h5 class="history-update__heading">{{ update.heading }}</h5>
			<span v-if="update.kind" class="history-update__kind">{{ update.kind }}</span>
		</header>

		<a v-if="update.url && update.title" :href="update.url" class="history-update__link" target="_blank" rel="noopener noreferrer">{{ update.title }}</a>
		<a v-else-if="update.url" :href="update.url" class="history-update__link" target="_blank" rel="noopener noreferrer">Read the announcement</a>
		<p v-else-if="update.title" class="history-update__title">{{ update.title }}</p>

		<p v-if="update.summary" class="history-update__summary">{{ update.summary }}</p>

		<div v-if="impact" class="history-update__impact">
			<div v-if="impact.players || typical" class="history-update__changes">
				<p class="history-update__caption">7-day averages, before and after</p>
				<p v-if="impact.players" class="history-update__change">
					<span class="history-update__change-label">OSRS players:</span>
					<span>{{ changeValues(impact.players, formatNumber) }}</span>
					<span v-if="changeText(impact.players)" class="history-update__change-percent" :class="changeTone(impact.players)">{{ changeText(impact.players) }}</span>
					<span v-if="impact.players.weekly" class="history-update__change-note">weekly averages</span>
				</p>
				<p v-if="typical" class="history-update__change" title="Plugins with at least 1,000 installs">
					<span class="history-update__change-label">Typical plugin:</span>
					<span class="history-update__change-percent" :class="typicalTone">{{ typical.change }}</span>
					<span v-if="typical.note" class="history-update__change-note">{{ typical.note }}</span>
				</p>
			</div>

			<div v-if="impact.plugins.length" class="history-update__gainers">
				<p class="history-update__caption">{{ leadersHeading }}</p>
				<ol class="history-update__list">
					<li v-for="plugin in impact.plugins" :key="plugin.name" class="history-update__item">
						<Link :href="pluginShow.url(plugin.name)" class="history-update__item-link">{{ plugin.display }}</Link>
						<span class="history-update__item-gain">{{ gainText(plugin.gain, plugin.gainPercent) }}</span>
					</li>
				</ol>
			</div>

			<div v-if="impact.tags.length" class="history-update__gainers">
				<p class="history-update__caption">Tags furthest ahead of the hub's growth</p>
				<ol class="history-update__list">
					<li v-for="tag in impact.tags" :key="tag.slug" class="history-update__item">
						<Link :href="tagShow.url(tag.slug)" class="history-update__item-link">{{ tag.label }}</Link>
						<span class="history-update__item-gain">{{ gainText(tag.gain, tag.gainPercent) }}</span>
					</li>
				</ol>
			</div>
		</div>
	</article>
</template>

<style scoped>
@reference "tailwindcss";

.history-update {
	@apply flex min-w-0 flex-col gap-1.5 rounded-lg p-4;
	background: #1c1c1c;
	border: 1px solid #2a2a2a;
	border-left: 3px solid #c54704;
}

.history-update__header {
	@apply flex flex-wrap items-center gap-x-2 gap-y-1;
}

.history-update__badge {
	@apply whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium;
	background: rgba(197, 71, 4, 0.2);
	color: #fb923c;
}

.history-update__heading {
	@apply text-base font-semibold text-gray-100;
	overflow-wrap: anywhere;
}

.history-update__kind {
	@apply whitespace-nowrap rounded-full px-2 py-0.5 text-xs text-gray-300 capitalize;
	background: #2a2a2a;
}

.history-update__link {
	@apply text-sm font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
	overflow-wrap: anywhere;
}

.history-update__title {
	@apply text-sm text-gray-200;
	overflow-wrap: anywhere;
}

.history-update__summary {
	@apply text-sm text-gray-400;
	overflow-wrap: anywhere;
}

.history-update__impact {
	@apply mt-1 grid gap-3 border-t pt-3 sm:grid-cols-2;
	border-color: #2a2a2a;
}

.history-update__changes {
	@apply flex flex-col gap-1 sm:col-span-2;
}

.history-update__caption {
	@apply text-xs font-medium tracking-wide text-gray-500 uppercase;
}

.history-update__change {
	@apply flex flex-wrap items-baseline gap-x-1.5 text-sm tabular-nums text-gray-200;
}

.history-update__change-label {
	@apply text-gray-400;
}

.history-update__change-percent {
	@apply font-medium;
}

.history-update__change-percent--up {
	color: #86efac;
}

.history-update__change-percent--down {
	color: #fca5a5;
}

.history-update__change-percent--flat {
	@apply text-gray-300;
}

.history-update__change-note {
	@apply rounded-full px-2 py-0.5 text-xs text-gray-300;
	background: #2a2a2a;
}

.history-update__gainers {
	@apply flex min-w-0 flex-col gap-1;
}

.history-update__list {
	@apply flex flex-col gap-0.5;
}

.history-update__item {
	@apply flex flex-wrap items-baseline justify-between gap-x-3 text-sm;
}

.history-update__item-link {
	@apply min-w-0 font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
	overflow-wrap: anywhere;
}

.history-update__item-gain {
	@apply whitespace-nowrap text-xs tabular-nums text-gray-400;
}
</style>
