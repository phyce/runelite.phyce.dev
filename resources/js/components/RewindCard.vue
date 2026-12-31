<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { show as developerShow } from '@/actions/App/Http/Controllers/DeveloperController';
import { show as pluginShow } from '@/actions/App/Http/Controllers/PluginController';
import RewindCardFrame from '@/components/RewindCardFrame.vue';
import { sparklineShape } from '@/utils/hubStats';
import { cardContext, day, keyNumber, runnerUpValue, seriesPoints, winnerName, winnerNote } from '@/utils/rewind';
import type { RewindCard } from '@/utils/rewind';

const props = defineProps<{
	card: RewindCard;
	marked?: boolean;
}>();

const SPARKLINE_WIDTH = 200;
const SPARKLINE_HEIGHT = 40;

const winnerHref = computed((): string | null => {
	const card = props.card;

	if (card.kind === 'plugin') {
		return pluginShow.url(card.winner.name);
	}

	return card.winner.profile ? developerShow.url(card.winner.slug) : null;
});

const removedOn = computed(() => (props.card.kind === 'plugin' ? props.card.winner.removed_on : null));
const context = computed(() => cardContext(props.card));
const note = computed(() => winnerNote(props.card));
const sparkline = computed(() => sparklineShape(seriesPoints(props.card.series), SPARKLINE_WIDTH, SPARKLINE_HEIGHT));

const runnersUp = computed(() => {
	const card = props.card;

	if (card.kind === 'plugin') {
		return card.runners_up.map((entry) => ({
			key: entry.name,
			name: entry.display,
			href: pluginShow.url(entry.name),
			removed: entry.removed_on !== null,
			value: runnerUpValue(entry),
		}));
	}

	return card.runners_up.map((entry) => ({
		key: entry.slug,
		name: entry.name,
		href: entry.profile ? developerShow.url(entry.slug) : null,
		removed: false,
		value: runnerUpValue(entry),
	}));
});
</script>

<template>
	<RewindCardFrame
		:id="`card-${card.key}`"
		:title="card.title"
		:foil="card.foil"
		:marked="marked"
	>
		<div class="rewind-card__winner">
			<Link v-if="winnerHref" :href="winnerHref" class="rewind-card__name rewind-card__name--link">{{ winnerName(card) }}</Link>
			<span v-else class="rewind-card__name">{{ winnerName(card) }}</span>
			<span v-if="note" class="rewind-card__note">{{ note }}</span>
			<span v-if="removedOn" class="rewind-card__removed">Removed {{ day(removedOn) }}</span>
		</div>

		<p class="rewind-card__number">
			<span class="rewind-card__value">{{ keyNumber(card) }}</span>
			<span class="rewind-card__label">{{ card.metric.label }}</span>
		</p>

		<p v-if="context" class="rewind-card__context">{{ context }}</p>

		<figure v-if="sparkline" class="rewind-card__chart">
			<svg class="rewind-card__sparkline" :viewBox="`0 0 ${SPARKLINE_WIDTH} ${SPARKLINE_HEIGHT}`" preserveAspectRatio="none" aria-hidden="true" focusable="false">
				<path class="rewind-card__sparkline-area" :d="sparkline.area" />
				<path class="rewind-card__sparkline-line" :d="sparkline.line" vector-effect="non-scaling-stroke" />
				<path
					v-for="dot in sparkline.dots"
					:key="`${dot.x}-${dot.y}`"
					class="rewind-card__sparkline-dot"
					:d="`M${dot.x} ${dot.y} h0`"
					vector-effect="non-scaling-stroke"
				/>
			</svg>
			<figcaption class="rewind-card__chart-caption">Installs</figcaption>
		</figure>

		<div v-if="runnersUp.length" class="rewind-card__runners">
			<h3 class="rewind-card__runners-title">Runners-up</h3>
			<ol class="rewind-card__runners-list">
				<li v-for="entry in runnersUp" :key="entry.key" class="rewind-card__runner">
					<Link v-if="entry.href" :href="entry.href" class="rewind-card__runner-name rewind-card__runner-name--link">{{ entry.name }}</Link>
					<span v-else class="rewind-card__runner-name">{{ entry.name }}</span>
					<span v-if="entry.removed" class="rewind-card__runner-removed">removed</span>
					<span v-if="entry.value !== null" class="rewind-card__runner-value">{{ entry.value }}</span>
				</li>
			</ol>
		</div>
	</RewindCardFrame>
</template>

<style scoped>
@reference "tailwindcss";

.rewind-card__winner {
	@apply flex flex-col gap-0.5;
}

.rewind-card__name {
	@apply text-2xl leading-tight font-bold text-gray-100 sm:text-3xl;
	overflow-wrap: anywhere;
}

.rewind-card__name--link {
	color: #ff8a4c;
	text-decoration-line: underline;
	text-decoration-color: rgba(255, 138, 76, 0.35);
	text-underline-offset: 4px;
}

.rewind-card__name--link:hover {
	color: #ffb184;
}

.rewind-card__note {
	@apply text-sm text-gray-400;
	overflow-wrap: anywhere;
}

.rewind-card__removed {
	@apply mt-1 flex items-center self-start px-2 text-xs font-medium;
	height: 20px;
	border-radius: 10px;
	background: rgba(239, 68, 68, 0.14);
	color: #fca5a5;
}

.rewind-card__number {
	@apply flex flex-col;
}

.rewind-card__value {
	@apply text-4xl leading-none font-extrabold tracking-tight text-white tabular-nums sm:text-5xl;
}

.rewind-card__label {
	@apply mt-1 text-sm font-medium text-orange-300/90;
}

.rewind-card__context {
	@apply text-sm leading-snug text-gray-300;
}

.rewind-card__chart {
	@apply m-0 flex flex-col gap-1;
}

.rewind-card__sparkline {
	@apply block w-full;
	height: 2.75rem;
	overflow: visible;
}

.rewind-card__sparkline-area {
	fill: rgba(197, 72, 4, 0.2);
}

.rewind-card__sparkline-line {
	fill: none;
	stroke: rgba(255, 108, 33, 0.9);
	stroke-width: 1.75;
	stroke-linejoin: round;
	stroke-linecap: round;
}

.rewind-card__sparkline-dot {
	fill: none;
	stroke: #ff6c21;
	stroke-width: 3;
	stroke-linecap: round;
}

.rewind-card__chart-caption {
	@apply text-[0.7rem] tracking-wide text-gray-500 uppercase;
}

.rewind-card__runners {
	@apply mt-auto flex flex-col gap-1.5 border-t pt-3;
	border-color: #2a2a2a;
}

.rewind-card__runners-title {
	@apply text-[0.7rem] font-semibold tracking-wider text-gray-500 uppercase;
}

.rewind-card__runners-list {
	@apply flex flex-col gap-1;
}

.rewind-card__runner {
	@apply flex items-baseline gap-2 text-sm;
}

.rewind-card__runner-name {
	@apply min-w-0 truncate text-gray-300;
}

.rewind-card__runner-name--link {
	@apply text-gray-200 hover:text-orange-300;
}

.rewind-card__runner-removed {
	@apply shrink-0 text-xs text-red-300/80;
}

.rewind-card__runner-value {
	@apply ml-auto shrink-0 text-gray-400 tabular-nums;
}
</style>
