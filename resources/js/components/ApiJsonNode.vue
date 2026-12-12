<script setup lang="ts">
import { computed, ref } from 'vue';
import { JSON_COLLAPSE_ABOVE, JSON_PAGE_SIZE, jsonKind, jsonScalar } from '@/utils/apiDocumentation';
import { formatNumber } from '@/utils/formatting';
import { pluralise } from '@/utils/history';

const props = withDefaults(
	defineProps<{
		value: unknown;
		label?: string | null;
		comma?: boolean;
	}>(),
	{ label: null, comma: false },
);

const kind = computed(() => jsonKind(props.value));
const isArray = computed(() => kind.value === 'array');
const isContainer = computed(() => kind.value === 'array' || kind.value === 'object');
const keys = computed((): string[] => (kind.value === 'object' ? Object.keys(props.value as Record<string, unknown>) : []));
const size = computed((): number => (isArray.value ? (props.value as unknown[]).length : keys.value.length));

const open = ref(!(Array.isArray(props.value) && props.value.length > JSON_COLLAPSE_ABOVE));
const shown = ref(JSON_PAGE_SIZE);

const opening = computed(() => (isArray.value ? '[' : '{'));
const closing = computed(() => (isArray.value ? ']' : '}'));
const sizeLabel = computed(() => `${formatNumber(size.value)} ${pluralise(size.value, isArray.value ? 'item' : 'key')}`);
const remaining = computed(() => Math.max(0, size.value - shown.value));

const children = computed((): { key: string; label: string | null; value: unknown }[] => {
	if (!open.value || !isContainer.value) {
		return [];
	}

	if (isArray.value) {
		return (props.value as unknown[]).slice(0, shown.value).map((value, index) => ({ key: String(index), label: null, value }));
	}

	const record = props.value as Record<string, unknown>;

	return keys.value.slice(0, shown.value).map((key) => ({ key, label: key, value: record[key] }));
});

function isNested(value: unknown): boolean {
	const nested = jsonKind(value);

	return nested === 'array' || nested === 'object';
}

function toggle(): void {
	open.value = !open.value;
}

function showMore(): void {
	shown.value += JSON_PAGE_SIZE;
}
</script>

<template>
	<div class="json-node">
		<div class="json-node__line">
			<button
				v-if="isContainer && size > 0"
				type="button"
				class="json-node__toggle"
				:class="{ 'json-node__toggle--open': open }"
				:aria-expanded="open"
				:aria-label="open ? 'Collapse' : 'Expand'"
				@click="toggle"
			>
				<svg class="json-node__chevron" viewBox="0 0 10 10" aria-hidden="true">
					<path d="M3 1.5 6.5 5 3 8.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
				</svg>
			</button>
			<span v-else class="json-node__spacer" aria-hidden="true" />
			<template v-if="label !== null">
				<span class="json-node__key">{{ JSON.stringify(label) }}</span><span class="json-node__punctuation">: </span>
			</template>
			<template v-if="isContainer">
				<span class="json-node__punctuation">{{ opening }}</span>
				<template v-if="!open || size === 0">
					<button v-if="size > 0" type="button" class="json-node__ellipsis" @click="toggle">…</button
					><span class="json-node__punctuation">{{ closing }}</span><span v-if="comma" class="json-node__punctuation">,</span>
					<span v-if="size > 0" class="json-node__size">{{ sizeLabel }}</span>
				</template>
			</template>
			<template v-else>
				<span class="json-node__value" :class="`json-node__value--${kind}`">{{ jsonScalar(value) }}</span
				><span v-if="comma" class="json-node__punctuation">,</span>
			</template>
		</div>

		<template v-if="isContainer && open && size > 0">
			<div class="json-node__children">
				<template v-for="(child, index) in children" :key="child.key">
					<ApiJsonNode v-if="isNested(child.value)" :value="child.value" :label="child.label" :comma="index < size - 1" />
					<div v-else class="json-node__line">
						<span class="json-node__spacer" aria-hidden="true" />
						<template v-if="child.label !== null">
							<span class="json-node__key">{{ JSON.stringify(child.label) }}</span><span class="json-node__punctuation">: </span>
						</template>
						<span class="json-node__value" :class="`json-node__value--${jsonKind(child.value)}`">{{ jsonScalar(child.value) }}</span
						><span v-if="index < size - 1" class="json-node__punctuation">,</span>
					</div>
				</template>
				<div v-if="remaining > 0" class="json-node__more">
					<button type="button" class="json-node__more-button" @click="showMore">
						Show {{ formatNumber(Math.min(JSON_PAGE_SIZE, remaining)) }} more
					</button>
					<span class="json-node__more-count">{{ formatNumber(shown) }} of {{ sizeLabel }} shown</span>
				</div>
			</div>
			<div class="json-node__line">
				<span class="json-node__spacer" aria-hidden="true" />
				<span class="json-node__punctuation">{{ closing }}</span><span v-if="comma" class="json-node__punctuation">,</span>
			</div>
		</template>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.json-node__line {
	@apply flex items-start;
	white-space: pre;
	min-height: 1.25rem;
}

.json-node__toggle {
	@apply inline-flex shrink-0 items-center justify-center rounded text-gray-500 transition-colors duration-100;
	width: 1rem;
	height: 1.25rem;
	margin-right: 0.25rem;
}

.json-node__toggle:hover {
	color: #ff6c21;
}

.json-node__toggle:focus-visible,
.json-node__ellipsis:focus-visible,
.json-node__more-button:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 1px;
}

.json-node__chevron {
	width: 0.625rem;
	height: 0.625rem;
	transition: transform 100ms ease;
}

.json-node__toggle--open .json-node__chevron {
	transform: rotate(90deg);
}

.json-node__spacer {
	@apply inline-block shrink-0;
	width: 1rem;
	margin-right: 0.25rem;
}

.json-node__key {
	color: #ffb38a;
}

.json-node__punctuation {
	@apply text-gray-500;
}

.json-node__value--string {
	color: #a7f3d0;
}

.json-node__value--number {
	color: #93c5fd;
}

.json-node__value--boolean,
.json-node__value--null {
	color: #c4b5fd;
}

.json-node__ellipsis {
	@apply rounded px-1 text-gray-400 transition-colors duration-100;
	background: #232323;
}

.json-node__ellipsis:hover {
	background: #3a2010;
	color: #ff6c21;
}

.json-node__size {
	@apply ml-2 text-gray-500 italic;
	font-family: ui-sans-serif, system-ui, sans-serif;
}

.json-node__children {
	margin-left: 0.5rem;
	padding-left: 0.75rem;
	border-left: 1px solid #2a2a2a;
}

.json-node__more {
	@apply my-1 flex items-center gap-3;
	padding-left: 1.25rem;
	white-space: nowrap;
	font-family: ui-sans-serif, system-ui, sans-serif;
}

.json-node__more-button {
	@apply rounded-full px-3 py-0.5 text-xs font-medium transition-colors duration-100;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
}

.json-node__more-button:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

.json-node__more-count {
	@apply text-xs text-gray-500;
}
</style>
