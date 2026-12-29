<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { show } from '@/actions/App/Http/Controllers/PluginController';
import type { HomeLatestItem, HomeLatestPlugin, HomeLatestType } from '@/types';
import { formatDate, formatNumber } from '@/utils/formatting';

const props = defineProps<{
	item: HomeLatestItem;
}>();

const kinds: Record<HomeLatestType, { tag: string; verb: string }> = {
	releases: { tag: 'Released', verb: 'released' },
	restored: { tag: 'Restored', verb: 'restored' },
	removals: { tag: 'Removed', verb: 'removed' },
	update: { tag: 'Game update', verb: 'updated' },
};

const namedPlugins = computed<HomeLatestPlugin[]>(() =>
	(props.item.plugins ?? []).filter((plugin) => typeof plugin?.name === 'string' && plugin.name !== '').slice(0, 3),
);

const totalPlugins = computed(() => Math.max(typeof props.item.count === 'number' ? props.item.count : 0, namedPlugins.value.length));

const remainingPlugins = computed(() => totalPlugins.value - namedPlugins.value.length);

const summary = computed(() => {
	const total = totalPlugins.value;
	const verb = kinds[props.item.type].verb;

	return total > 0 ? `${formatNumber(total)} ${total === 1 ? 'plugin' : 'plugins'} ${verb}` : `Plugins ${verb}`;
});

const updateHeading = computed(() => props.item.label || props.item.title || 'Old School RuneScape update');

function separator(index: number): string {
	const shown = namedPlugins.value.length;

	if (index === shown - 1) {
		return '';
	}
	return index === shown - 2 && remainingPlugins.value === 0 ? ' and ' : ', ';
}

function isLink(url: string | null | undefined): url is string {
	return typeof url === 'string' && /^https?:\/\//i.test(url);
}
</script>

<template>
	<article class="home-latest-card">
		<div class="home-latest-card__head">
			<time v-if="item.date" class="home-latest-card__date" :datetime="item.date">{{ formatDate(item.date) }}</time>
			<span v-else class="home-latest-card__date">&nbsp;</span>
			<span class="home-latest-card__tag" :class="`home-latest-card__tag--${item.type}`">{{ kinds[item.type].tag }}</span>
		</div>
		<div class="home-latest-card__body">
			<template v-if="item.type === 'update'">
				<p class="home-latest-card__text"><span class="home-latest-card__strong">{{ updateHeading }}</span></p>
				<a
					v-if="item.label && item.title && isLink(item.url)"
					:href="item.url"
					class="home-latest-card__external"
					target="_blank"
					rel="noopener noreferrer"
				>{{ item.title }}</a>
				<a
					v-else-if="isLink(item.url)"
					:href="item.url"
					class="home-latest-card__external"
					target="_blank"
					rel="noopener noreferrer"
				>Read the announcement</a>
			</template>
			<template v-else>
				<p class="home-latest-card__text">
					{{ summary }}<template v-if="namedPlugins.length">: <template v-for="(plugin, pluginIndex) in namedPlugins" :key="plugin.name"><Link :href="show.url(plugin.name)" class="home-latest-card__plugin">{{ plugin.display || plugin.name }}</Link>{{ separator(pluginIndex) }}</template><template v-if="remainingPlugins > 0"> and {{ formatNumber(remainingPlugins) }} more</template></template>
				</p>
				<p v-if="item.type === 'removals' && item.reason" class="home-latest-card__reason">{{ item.reason }}</p>
			</template>
		</div>
	</article>
</template>

<style scoped>
@reference "tailwindcss";

.home-latest-card {
	@apply flex min-w-0 flex-col gap-3 rounded-lg p-4;
	background: #1c1c1c;
	border: 1px solid #2a2a2a;
}

.home-latest-card__head {
	@apply flex items-center justify-between gap-3 border-b pb-3;
	border-color: #2a2a2a;
}

.home-latest-card__date {
	@apply whitespace-nowrap text-xs tabular-nums text-gray-500;
}

.home-latest-card__tag {
	@apply shrink-0 whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium;
}

.home-latest-card__tag--releases {
	background: rgba(74, 222, 128, 0.12);
	color: #86efac;
}

.home-latest-card__tag--restored {
	background: rgba(96, 165, 250, 0.12);
	color: #93c5fd;
}

.home-latest-card__tag--removals {
	background: rgba(248, 113, 113, 0.12);
	color: #fca5a5;
}

.home-latest-card__tag--update {
	background: rgba(197, 71, 4, 0.2);
	color: #fb923c;
}

.home-latest-card__body {
	@apply flex min-w-0 flex-col gap-1;
}

.home-latest-card__text {
	@apply text-sm text-gray-300;
}

.home-latest-card__strong {
	@apply font-semibold text-gray-100;
}

.home-latest-card__plugin {
	@apply font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.home-latest-card__external {
	@apply truncate text-sm text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.home-latest-card__reason {
	@apply text-xs text-gray-400;
}

@media (width < 40rem) {
	.home-latest-card {
		@apply p-3;
	}
}
</style>
