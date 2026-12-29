<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { growing, index, popular, top } from '@/actions/App/Http/Controllers/DeveloperController';
import ScrollRow from '@/components/ScrollRow.vue';

const page = usePage();

const tabs = [
	{ href: index.url(), label: 'All Developers' },
	{ href: top.url(), label: 'Top' },
	{ href: popular.url(), label: 'Most Popular' },
	{ href: growing.url(), label: 'Fastest Growing' },
];

const currentPath = computed(() => new URL(page.url, 'http://x').pathname);
</script>

<template>
	<nav class="developer-tabs">
		<ScrollRow>
			<Link
				v-for="tab in tabs"
				:key="tab.href"
				:href="tab.href"
				class="developer-tabs__tab"
				:class="currentPath === tab.href ? 'developer-tabs__tab--active' : 'developer-tabs__tab--inactive'"
			>
				{{ tab.label }}
			</Link>
		</ScrollRow>
	</nav>
</template>

<style scoped>
@reference "tailwindcss";

.developer-tabs {
	@apply -mx-4 flex gap-1.5 overflow-x-auto px-4 sm:mx-0 sm:px-0;
	scrollbar-width: none;
}

.developer-tabs::-webkit-scrollbar {
	display: none;
}

.developer-tabs__tab {
	@apply flex-shrink-0 rounded-full px-3 py-1 text-sm font-medium transition-colors duration-100 sm:px-4;
}

.developer-tabs__tab--active {
	background: #c54704;
	border: 1px solid #c54704;
	color: #fff;
}

.developer-tabs__tab--inactive {
	@apply bg-neutral-800 text-gray-400;
	border: 1px solid #333;
}

.developer-tabs__tab--inactive:hover {
	background: #3a2010;
	color: #ff6c21;
	border-color: rgba(255, 108, 33, 0.3);
}

@media (width < 40rem) {
	.developer-tabs {
		@apply -mx-(--page-edge) block overflow-visible p-0;
	}

	.developer-tabs__tab {
		@apply relative inline-flex items-center;
		min-height: 1.875rem;
		margin-block: calc(0.4375rem + var(--scroll-row-touch-shift, 0rem)) calc(0.4375rem - var(--scroll-row-touch-shift, 0rem));
		border-width: 0;
	}

	.developer-tabs__tab::after {
		@apply absolute;
		content: '';
		inset: calc(-0.4375rem - var(--scroll-row-touch-shift, 0rem)) 0 calc(var(--scroll-row-touch-shift, 0rem) - 0.4375rem);
	}

	.developer-tabs__tab--inactive,
	.developer-tabs__tab--inactive:hover {
		box-shadow: inset 0 0 0 1px #333;
	}

	.developer-tabs__tab--inactive:hover {
		box-shadow: inset 0 0 0 1px rgba(255, 108, 33, 0.3);
	}
}
</style>
