<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { top100, topAbsolute, topRelative } from '@/actions/App/Http/Controllers/MetricsController';
import { index } from '@/actions/App/Http/Controllers/PluginController';
import ScrollRow from '@/components/ScrollRow.vue';

const page = usePage();

const tabs = [
	{ href: index.url(), label: 'All Plugins' },
	{ href: top100.url(), label: 'Top' },
	{ href: topAbsolute.url(), label: 'Most Popular' },
	{ href: topRelative.url(), label: 'Fastest Growing' },
];

const currentPath = computed(() => new URL(page.url, 'http://x').pathname);
</script>

<template>
	<nav class="plugin-tabs">
		<ScrollRow>
			<Link
				v-for="tab in tabs"
				:key="tab.href"
				:href="tab.href"
				class="plugin-tabs__tab"
				:class="currentPath === tab.href ? 'plugin-tabs__tab--active' : 'plugin-tabs__tab--inactive'"
				:aria-current="currentPath === tab.href ? 'page' : undefined"
			>
				{{ tab.label }}
			</Link>
		</ScrollRow>
	</nav>
</template>

<style scoped>
@reference "tailwindcss";

.plugin-tabs {
	@apply -mx-4 flex gap-1.5 overflow-x-auto px-4 sm:mx-0 sm:px-0;
	scrollbar-width: none;
}

.plugin-tabs::-webkit-scrollbar {
	display: none;
}

.plugin-tabs__tab {
	@apply flex-shrink-0 rounded-full px-3 py-1 text-sm font-medium transition-colors duration-100 sm:px-4;
}

.plugin-tabs__tab--active {
	background: #c54704;
	border: 1px solid #c54704;
	color: #fff;
}

.plugin-tabs__tab--inactive {
	@apply bg-neutral-800 text-gray-400;
	border: 1px solid #333;
}

.plugin-tabs__tab--inactive:hover {
	background: #3a2010;
	color: #ff6c21;
	border-color: rgba(255, 108, 33, 0.3);
}

@media (width < 40rem) {
	.plugin-tabs {
		@apply -mx-(--page-edge) block overflow-visible p-0;
	}

	.plugin-tabs__tab {
		@apply relative inline-flex items-center;
		min-height: 1.875rem;
		margin-block: calc(0.4375rem + var(--scroll-row-touch-shift, 0rem)) calc(0.4375rem - var(--scroll-row-touch-shift, 0rem));
		border-width: 0;
	}

	.plugin-tabs__tab::after {
		@apply absolute;
		content: '';
		inset: calc(-0.4375rem - var(--scroll-row-touch-shift, 0rem)) 0 calc(var(--scroll-row-touch-shift, 0rem) - 0.4375rem);
	}

	.plugin-tabs__tab--inactive,
	.plugin-tabs__tab--inactive:hover {
		box-shadow: inset 0 0 0 1px #333;
	}

	.plugin-tabs__tab--inactive:hover {
		box-shadow: inset 0 0 0 1px rgba(255, 108, 33, 0.3);
	}
}
</style>
