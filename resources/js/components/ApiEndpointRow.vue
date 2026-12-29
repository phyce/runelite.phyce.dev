<script setup lang="ts">
import ApiMethod from '@/components/ApiMethod.vue';
import type { ApiEndpoint } from '@/utils/apiDocumentation';

defineProps<{
	endpoint: ApiEndpoint;
}>();

const emit = defineEmits<{ choose: [event: MouseEvent] }>();
</script>

<template>
	<a :href="`#${endpoint.id}`" class="api-row" @click="emit('choose', $event)">
		<span class="api-row__line">
			<ApiMethod :method="endpoint.method" small />
			<code class="api-row__path">{{ endpoint.path }}</code>
		</span>
		<span v-if="endpoint.summary" class="api-row__summary">{{ endpoint.summary }}</span>
	</a>
</template>

<style scoped>
@reference "tailwindcss";

.api-row {
	@apply flex min-h-11 flex-col justify-center gap-1 rounded-lg px-3 py-2.5;
}

.api-row:active {
	background: #1f1f1f;
}

.api-row:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: -2px;
}

.api-row__line {
	@apply flex min-w-0 items-start gap-2;
}

.api-row__path {
	@apply min-w-0 font-mono text-sm leading-[1.125rem] text-gray-100;
	overflow-wrap: anywhere;
}

.api-row__summary {
	@apply text-[0.8125rem] leading-5 text-gray-400;
}

@media (width < 40rem) {
	.api-row {
		@apply -mx-(--page-edge) rounded-none px-(--page-edge);
	}
}
</style>
