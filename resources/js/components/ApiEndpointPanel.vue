<script setup lang="ts">
import { computed } from 'vue';
import ApiConsole from '@/components/ApiConsole.vue';
import ApiMethod from '@/components/ApiMethod.vue';
import { pathParts } from '@/utils/apiDocumentation';
import type { ApiEndpoint, ApiFieldValues } from '@/utils/apiDocumentation';

const props = defineProps<{
	endpoint: ApiEndpoint;
	baseUrl: string;
	interactive: boolean;
	separated: boolean;
}>();

const values = defineModel<ApiFieldValues>('values', { required: true });

const parts = computed(() => pathParts(props.endpoint.path));
const exampleUrl = computed(() => (props.endpoint.example === null ? null : `${props.baseUrl}${props.endpoint.example}`));
</script>

<template>
	<article :id="endpoint.id" class="api-endpoint" :class="{ 'api-endpoint--separated': separated }" :aria-labelledby="`${endpoint.id}-title`">
		<header class="api-endpoint__head">
			<h2 :id="`${endpoint.id}-title`" class="api-endpoint__title">
				<ApiMethod :method="endpoint.method" />
				<code class="api-endpoint__path">
					<span v-for="(part, index) in parts" :key="index" :class="part.isParameter ? 'api-endpoint__path-parameter' : 'api-endpoint__path-text'">{{ part.text }}</span>
				</code>
			</h2>
			<p v-if="endpoint.summary" class="api-endpoint__summary">{{ endpoint.summary }}</p>
			<p v-if="endpoint.updates" class="api-endpoint__updates">
				<span class="api-endpoint__updates-label">Updates</span>
				<span class="api-endpoint__updates-value">{{ endpoint.updates }}</span>
			</p>
		</header>

		<section class="api-endpoint__section" :class="{ 'api-endpoint__section--empty': !endpoint.parameters.length }" :aria-labelledby="`${endpoint.id}-params`">
			<h3 :id="`${endpoint.id}-params`" class="api-endpoint__heading">Parameters</h3>
			<table v-if="endpoint.parameters.length" class="api-parameters">
				<thead class="api-parameters__head">
					<tr>
						<th scope="col" class="api-parameters__head-cell">Name</th>
						<th scope="col" class="api-parameters__head-cell">In</th>
						<th scope="col" class="api-parameters__head-cell">Required</th>
						<th scope="col" class="api-parameters__head-cell">Values</th>
						<th scope="col" class="api-parameters__head-cell">Description</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="parameter in endpoint.parameters" :key="parameter.name" class="api-parameters__row">
						<td class="api-parameters__cell" data-label="Name">
							<code class="api-parameters__name">{{ parameter.name }}</code>
						</td>
						<td class="api-parameters__cell" data-label="In">
							<span class="api-parameters__in">{{ parameter.in }}</span>
						</td>
						<td class="api-parameters__cell" data-label="Required">
							<span :class="parameter.required ? 'api-parameters__required' : 'api-parameters__optional'">
								{{ parameter.required ? 'Required' : 'Optional' }}
							</span>
						</td>
						<td class="api-parameters__cell" data-label="Values">
							<span v-if="parameter.values" class="api-parameters__values">
								<code v-for="option in parameter.values" :key="option" class="api-parameters__value">{{ option }}</code>
							</span>
							<span v-else class="api-parameters__any">See description</span>
						</td>
						<td class="api-parameters__cell api-parameters__cell--description" data-label="Description">{{ parameter.description }}</td>
					</tr>
				</tbody>
			</table>
			<p v-else class="api-endpoint__none">This endpoint takes no parameters.</p>
		</section>

		<section v-if="exampleUrl" class="api-endpoint__section api-endpoint__section--example" :aria-labelledby="`${endpoint.id}-example`">
			<h3 :id="`${endpoint.id}-example`" class="api-endpoint__heading">Example request</h3>
			<p class="api-endpoint__example">
				<span class="api-endpoint__example-method">{{ endpoint.method }}</span>
				<code class="api-endpoint__example-url">{{ exampleUrl }}</code>
			</p>
		</section>

		<ApiConsole v-if="interactive" v-model:values="values" :endpoint="endpoint" :base-url="baseUrl" />
	</article>
</template>

<style scoped>
@reference "tailwindcss";

.api-endpoint {
	@apply flex min-w-0 flex-col gap-5;
	scroll-margin-top: 5.5rem;
}

.api-endpoint--separated {
	@apply mt-10 border-t pt-10;
	border-color: #2a2a2a;
}

.api-endpoint__head {
	@apply flex flex-col gap-2;
}

.api-endpoint__title {
	@apply flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2 text-lg font-semibold sm:text-xl;
}

.api-endpoint__path {
	@apply min-w-0 font-mono text-gray-100;
	overflow-wrap: anywhere;
}

.api-endpoint__path-parameter {
	color: #ff8a4c;
}

.api-endpoint__summary {
	@apply text-base text-gray-300;
}

.api-endpoint__updates {
	@apply inline-flex w-fit items-center gap-2 rounded-full py-0.5 pr-3 pl-1 text-xs;
	background: #1c1c1c;
	border: 1px solid #2a2a2a;
}

.api-endpoint__updates-label {
	@apply rounded-full px-2 py-0.5 font-semibold tracking-wide text-gray-400 uppercase;
	background: #262626;
	font-size: 0.625rem;
}

.api-endpoint__updates-value {
	@apply font-medium text-gray-200;
}

.api-endpoint__section {
	@apply flex min-w-0 flex-col gap-2.5;
}

.api-endpoint__heading {
	@apply text-xs font-semibold tracking-widest text-gray-400 uppercase;
}

.api-endpoint__none {
	@apply text-sm text-gray-400;
}

.api-endpoint__example {
	@apply flex min-w-0 items-baseline gap-2 rounded-lg px-3 py-2.5 font-mono text-[0.8125rem];
	background: #181818;
	border: 1px solid #262626;
}

.api-endpoint__example-method {
	@apply shrink-0 font-bold text-gray-400;
}

.api-endpoint__example-url {
	@apply min-w-0 text-orange-200;
	overflow-wrap: anywhere;
}

.api-parameters {
	@apply w-full text-left text-sm;
	border-collapse: separate;
	border-spacing: 0;
	border: 1px solid #2a2a2a;
	border-radius: 0.5rem;
	overflow: hidden;
}

.api-parameters__head-cell {
	@apply px-3 py-2 text-[0.6875rem] font-semibold tracking-wider whitespace-nowrap text-gray-500 uppercase;
	background: #181818;
	border-bottom: 1px solid #2a2a2a;
}

.api-parameters__cell {
	@apply px-3 py-2.5 align-top text-gray-300;
}

.api-parameters__row + .api-parameters__row .api-parameters__cell {
	border-top: 1px solid #232323;
}

.api-parameters__cell--description {
	@apply leading-relaxed;
	min-width: 14rem;
}

.api-parameters__name {
	@apply font-mono font-semibold whitespace-nowrap text-gray-100;
}

.api-parameters__in {
	@apply font-mono text-xs text-gray-400;
}

.api-parameters__required {
	@apply text-xs font-semibold whitespace-nowrap;
	color: #fdba74;
}

.api-parameters__optional {
	@apply text-xs whitespace-nowrap text-gray-500;
}

.api-parameters__values {
	@apply flex flex-wrap gap-1;
}

.api-parameters__value {
	@apply rounded px-1.5 font-mono text-xs whitespace-nowrap text-gray-200;
	background: #232323;
	border: 1px solid #303030;
	line-height: 1.25rem;
}

.api-parameters__any {
	@apply text-xs text-gray-500;
}

@media (min-width: 64rem) {
	.api-endpoint {
		scroll-margin-top: 1rem;
	}
}

@media (max-width: 39.99rem) {
	.api-endpoint__section {
		@apply mt-2 gap-2;
	}

	.api-endpoint {
		@apply gap-2;
		scroll-margin-top: calc(3.75rem + 1px);
	}

	.api-endpoint--separated {
		@apply mt-0 border-t-0 pt-0;
	}

	.api-endpoint__section--empty,
	.api-endpoint__section--example {
		@apply hidden;
	}

	.api-parameters,
	.api-parameters tbody {
		display: block;
	}

	.api-parameters {
		border: 0;
		border-radius: 0;
		overflow: visible;
	}

	.api-parameters__head {
		@apply sr-only;
	}

	.api-parameters__row {
		@apply flex flex-wrap items-baseline gap-x-2 gap-y-1 rounded-lg p-3;
		background: #161616;
		border: 1px solid #2a2a2a;
	}

	.api-parameters__row + .api-parameters__row {
		@apply mt-2;
	}

	.api-parameters__row + .api-parameters__row .api-parameters__cell {
		border-top: 0;
	}

	.api-parameters__cell {
		@apply block p-0;
	}

	.api-parameters__cell:has(.api-parameters__any) {
		@apply hidden;
	}

	.api-parameters__cell--description {
		@apply basis-full text-sm;
		min-width: 0;
	}

	.api-parameters__cell[data-label='Values'] {
		@apply basis-full;
	}
}
</style>
