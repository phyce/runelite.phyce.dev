<script setup lang="ts">
import { computed, onBeforeUnmount, ref, shallowRef } from 'vue';
import ApiCopyButton from '@/components/ApiCopyButton.vue';
import ApiJsonNode from '@/components/ApiJsonNode.vue';
import { buildRequest, curlCommand, errorMessage, formatBytes, formatDuration, isBlank, statusText, statusTone } from '@/utils/apiDocumentation';
import type { ApiEndpoint, ApiFieldValues, ApiParameter } from '@/utils/apiDocumentation';
import { formatNumber } from '@/utils/formatting';
import { joinWords, pluralise } from '@/utils/history';

const props = defineProps<{
	endpoint: ApiEndpoint;
	baseUrl: string;
}>();

const values = defineModel<ApiFieldValues>('values', { required: true });

const PREVIEW_CHARACTERS = 2000;

interface ConsoleResponse {
	kind: 'response';
	method: string;
	url: string;
	status: number;
	statusText: string;
	milliseconds: number;
	bytes: number;
	retryAfter: string | null;
	parsed: boolean;
	json: unknown;
	preview: string;
	truncated: boolean;
}

interface ConsoleFailure {
	kind: 'failure';
	method: string;
	url: string;
	milliseconds: number;
	detail: string;
}

const request = computed(() => buildRequest(props.baseUrl, props.endpoint, values.value));
const curl = computed(() => curlCommand(props.endpoint.method, request.value.url));
const blocked = computed(() => request.value.missing.length > 0);

const result = shallowRef<ConsoleResponse | ConsoleFailure | null>(null);
const resultId = ref(0);
const sending = ref(false);

let controller: AbortController | null = null;

const response = computed((): ConsoleResponse | null => (result.value?.kind === 'response' ? result.value : null));
const failure = computed((): ConsoleFailure | null => (result.value?.kind === 'failure' ? result.value : null));

const tone = computed(() => (response.value ? statusTone(response.value.status) : 'client'));

const apiMessage = computed(() => {
	const current = response.value;

	return current && current.parsed && current.status >= 400 ? errorMessage(current.json) : null;
});

const retryText = computed((): string => {
	const seconds = response.value?.retryAfter ?? null;
	const count = seconds === null ? Number.NaN : Number(seconds);

	if (Number.isFinite(count) && count >= 0) {
		return `Wait ${formatNumber(count)} ${pluralise(count, 'second')} before sending again.`;
	}

	return 'Wait a moment before sending again.';
});

const liveMessage = computed((): string => {
	if (sending.value) {
		return 'Sending the request';
	}

	if (response.value) {
		return `${response.value.status} ${response.value.statusText} in ${formatDuration(response.value.milliseconds)}`;
	}

	return failure.value ? 'The request failed' : '';
});

function fieldId(index: number): string {
	return `api-${props.endpoint.id}-field-${index}`;
}

function isMissing(parameter: ApiParameter): boolean {
	return parameter.in === 'path' && isBlank(values.value[parameter.name]);
}

function setValue(name: string, value: string): void {
	values.value = { ...values.value, [name]: value };
}

function onInput(name: string, event: Event): void {
	setValue(name, (event.target as HTMLInputElement | HTMLSelectElement).value);
}

async function send(): Promise<void> {
	if (blocked.value) {
		return;
	}

	controller?.abort();

	const own = new AbortController();
	controller = own;
	sending.value = true;

	const { url } = request.value;
	const method = props.endpoint.method;
	const started = performance.now();

	try {
		const reply = await fetch(url, { method, signal: own.signal, cache: 'no-store' });
		const body = await reply.arrayBuffer();
		const milliseconds = performance.now() - started;
		const text = new TextDecoder().decode(body);
		let json: unknown = null;
		let parsed = false;

		if (text.trim() !== '') {
			try {
				json = JSON.parse(text);
				parsed = true;
			} catch {
				parsed = false;
			}
		}

		result.value = {
			kind: 'response',
			method,
			url,
			status: reply.status,
			statusText: statusText(reply.status, reply.statusText),
			milliseconds,
			bytes: body.byteLength,
			retryAfter: reply.headers.get('Retry-After'),
			parsed,
			json,
			preview: parsed ? '' : text.slice(0, PREVIEW_CHARACTERS),
			truncated: !parsed && text.length > PREVIEW_CHARACTERS,
		};
		resultId.value += 1;
	} catch (error) {
		if (own.signal.aborted) {
			return;
		}

		result.value = {
			kind: 'failure',
			method,
			url,
			milliseconds: performance.now() - started,
			detail: error instanceof Error ? error.message : String(error),
		};
		resultId.value += 1;
	} finally {
		if (controller === own) {
			controller = null;
			sending.value = false;
		}
	}
}

onBeforeUnmount(() => {
	controller?.abort();
	controller = null;
});
</script>

<template>
	<section class="api-console" :aria-labelledby="`${endpoint.id}-console`">
		<h3 :id="`${endpoint.id}-console`" class="api-console__title">Try it</h3>

		<form class="api-console__form" novalidate @submit.prevent="send">
			<div v-if="endpoint.parameters.length" class="api-console__fields">
				<div v-for="(parameter, index) in endpoint.parameters" :key="parameter.name" class="api-console__field">
					<label :for="fieldId(index)" class="api-console__label">
						<span class="api-console__name">{{ parameter.name }}</span>
						<span class="api-console__tag">{{ parameter.in }}</span>
						<span v-if="parameter.required" class="api-console__tag api-console__tag--required">required</span>
					</label>
					<select
						v-if="parameter.values"
						:id="fieldId(index)"
						class="api-console__input api-console__input--select"
						:value="values[parameter.name] ?? ''"
						@change="onInput(parameter.name, $event)"
					>
						<option v-if="!parameter.required" value="">Not set</option>
						<option v-for="option in parameter.values" :key="option" :value="option">{{ option }}</option>
					</select>
					<input
						v-else
						:id="fieldId(index)"
						type="text"
						class="api-console__input"
						:class="{ 'api-console__input--invalid': isMissing(parameter) }"
						:value="values[parameter.name] ?? ''"
						:placeholder="parameter.example ?? (parameter.required ? 'Required' : 'Optional')"
						:aria-invalid="isMissing(parameter) ? 'true' : undefined"
						:aria-describedby="isMissing(parameter) ? `${fieldId(index)}-error` : undefined"
						spellcheck="false"
						autocomplete="off"
						autocapitalize="off"
						@input="onInput(parameter.name, $event)"
					/>
					<p v-if="isMissing(parameter)" :id="`${fieldId(index)}-error`" class="api-console__field-error">
						{{ parameter.name }} goes in the path and cannot be empty.
					</p>
				</div>
			</div>
			<p v-else class="api-console__no-fields">Nothing to fill in: this endpoint takes no parameters.</p>

			<div class="api-console__request">
				<div class="api-console__request-row">
					<span class="api-console__request-label">Request URL</span>
					<ApiCopyButton :text="request.url" label="request URL" />
					<code class="api-console__request-value" data-console="url">{{ request.url }}</code>
				</div>
				<div class="api-console__request-row">
					<span class="api-console__request-label">curl</span>
					<ApiCopyButton :text="curl" label="curl command" />
					<code class="api-console__request-value" data-console="curl">{{ curl }}</code>
				</div>
			</div>

			<div class="api-console__actions">
				<button type="submit" class="api-console__send" :disabled="blocked">
					<span v-if="sending" class="api-console__spinner" aria-hidden="true" />
					Send
				</button>
				<p v-if="blocked" class="api-console__blocked">Fill in {{ joinWords(request.missing) }} to send this request.</p>
				<p v-else-if="sending" class="api-console__sending">Waiting for the API. Send again to cancel and restart.</p>
			</div>
		</form>

		<p class="api-console__live" role="status">{{ liveMessage }}</p>

		<div v-if="result" class="api-console__result" :class="{ 'api-console__result--stale': sending }" :data-result="resultId">
			<p class="api-console__sent">
				<span class="api-console__sent-method">{{ result.method }}</span>
				<span class="api-console__sent-url">{{ result.url }}</span>
			</p>

			<template v-if="response">
				<dl class="api-console__meta">
					<div class="api-console__meta-item api-console__meta-item--status">
						<dt class="api-console__meta-label">Status</dt>
						<dd class="api-console__meta-value">
							<span class="api-console__status" :class="`api-console__status--${tone}`">
								{{ response.status }} {{ response.statusText }}
							</span>
						</dd>
					</div>
					<div class="api-console__meta-item">
						<dt class="api-console__meta-label">Time</dt>
						<dd class="api-console__meta-value">{{ formatDuration(response.milliseconds) }}</dd>
					</div>
					<div class="api-console__meta-item">
						<dt class="api-console__meta-label">Size</dt>
						<dd class="api-console__meta-value">
							{{ formatBytes(response.bytes) }}
							<span v-if="response.bytes >= 1024" class="api-console__meta-note">{{ formatNumber(response.bytes) }} bytes</span>
						</dd>
					</div>
				</dl>

				<div v-if="response.status === 429" class="api-console__notice api-console__notice--limit" role="alert">
					<p class="api-console__notice-title">Rate limit reached</p>
					<p class="api-console__notice-text">
						This address has sent more requests than the API allows for now. {{ retryText }}
					</p>
				</div>
				<div v-else-if="apiMessage" class="api-console__notice api-console__notice--error">
					<p class="api-console__notice-title">The API answered with an error</p>
					<p class="api-console__notice-text">{{ apiMessage }}</p>
				</div>

				<div v-if="!response.parsed" class="api-console__notice api-console__notice--warning">
					<p class="api-console__notice-title">{{ response.preview === '' ? 'The response has no body' : 'The response is not JSON' }}</p>
					<p v-if="response.preview !== ''" class="api-console__notice-text">
						{{ response.truncated ? `The first ${formatNumber(PREVIEW_CHARACTERS)} characters are shown as plain text.` : 'It is shown as plain text.' }}
					</p>
				</div>

				<div v-if="response.parsed" :key="resultId" class="api-console__json">
					<ApiJsonNode :value="response.json" />
				</div>
				<pre v-else-if="response.preview !== ''" class="api-console__raw">{{ response.preview }}</pre>
			</template>

			<div v-else-if="failure" class="api-console__notice api-console__notice--error" role="alert">
				<p class="api-console__notice-title">The request did not get a response</p>
				<p class="api-console__notice-text">
					The API could not be reached after {{ formatDuration(failure.milliseconds) }}: the network may be down, the API may be offline, or the
					browser blocked the request.
				</p>
				<p class="api-console__notice-detail">{{ failure.detail }}</p>
			</div>
		</div>
	</section>
</template>

<style scoped>
@reference "tailwindcss";

.api-console {
	@apply flex flex-col gap-4 rounded-xl p-4 sm:p-5;
	background: #101010;
	border: 1px solid #2a2a2a;
}

.api-console__title {
	@apply text-base font-semibold text-gray-100;
}

.api-console__form {
	@apply flex flex-col gap-4;
}

.api-console__fields {
	@apply grid grid-cols-1 gap-3 sm:grid-cols-2;
}

.api-console__field {
	@apply flex min-w-0 flex-col gap-1.5;
}

.api-console__label {
	@apply flex flex-wrap items-center gap-1.5 text-sm;
}

.api-console__name {
	@apply font-mono font-semibold text-gray-100;
}

.api-console__tag {
	@apply rounded px-1.5 text-[0.6875rem] font-medium tracking-wide text-gray-400 uppercase;
	background: #1f1f1f;
	border: 1px solid #2f2f2f;
	line-height: 1.125rem;
}

.api-console__tag--required {
	color: #fdba74;
	border-color: rgba(255, 108, 33, 0.35);
	background: rgba(255, 108, 33, 0.08);
}

.api-console__input {
	@apply w-full min-w-0 rounded-md px-3 py-2 font-mono text-sm text-gray-100;
	background: #1a1a1a;
	border: 1px solid #333;
}

.api-console__input::placeholder {
	@apply text-gray-600;
}

.api-console__input:focus {
	outline: none;
	border-color: #ff6c21;
	box-shadow: 0 0 0 2px rgba(255, 108, 33, 0.25);
}

.api-console__input--invalid {
	border-color: rgba(239, 68, 68, 0.6);
}

.api-console__input--select {
	@apply cursor-pointer;
}

.api-console__field-error {
	@apply text-xs text-red-300;
}

.api-console__no-fields {
	@apply text-sm text-gray-400;
}

.api-console__request {
	@apply flex flex-col gap-2;
}

.api-console__request-row {
	@apply grid items-center gap-x-3 gap-y-1.5 rounded-lg px-3 py-2.5;
	grid-template-columns: minmax(0, 1fr) auto;
	background: #181818;
	border: 1px solid #262626;
}

.api-console__request-label {
	@apply text-[0.6875rem] font-semibold tracking-wider text-gray-500 uppercase;
}

.api-console__request-value {
	@apply col-span-2 min-w-0 font-mono text-[0.8125rem] leading-5 text-orange-200;
	overflow-wrap: anywhere;
}

.api-console__actions {
	@apply flex flex-wrap items-center gap-3;
}

.api-console__send {
	@apply inline-flex items-center gap-2 rounded-full px-6 py-2 text-sm font-semibold text-white transition-colors duration-100;
	background: #c54704;
	border: 1px solid #c54704;
}

.api-console__send:hover:not(:disabled) {
	background: #ff6c21;
	border-color: #ff6c21;
}

.api-console__send:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 2px;
}

.api-console__send:disabled {
	@apply cursor-not-allowed text-gray-500;
	background: #262626;
	border-color: #333;
}

.api-console__spinner {
	@apply inline-block h-3.5 w-3.5 animate-spin rounded-full;
	border: 2px solid rgba(255, 255, 255, 0.35);
	border-top-color: #fff;
}

.api-console__blocked {
	@apply text-sm text-red-300;
}

.api-console__sending {
	@apply text-sm text-gray-400;
}

.api-console__live {
	@apply sr-only;
}

.api-console__result {
	@apply flex min-w-0 flex-col gap-3 transition-opacity duration-150;
}

.api-console__result--stale {
	@apply opacity-60;
}

.api-console__sent {
	@apply flex min-w-0 items-baseline gap-2 font-mono text-xs text-gray-400;
}

.api-console__sent-method {
	@apply shrink-0 font-bold text-gray-300;
}

.api-console__sent-url {
	@apply min-w-0;
	overflow-wrap: anywhere;
}

.api-console__meta {
	@apply grid grid-cols-2 gap-2 sm:grid-cols-4;
}

.api-console__meta-item {
	@apply flex min-w-0 flex-col gap-1 rounded-lg px-3 py-2;
	background: #181818;
	border: 1px solid #262626;
}

.api-console__meta-item--status {
	@apply col-span-2;
}

.api-console__meta-label {
	@apply text-[0.6875rem] font-semibold tracking-wider text-gray-500 uppercase;
}

.api-console__meta-value {
	@apply flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm font-medium tabular-nums text-gray-100;
}

.api-console__meta-note {
	@apply text-xs font-normal text-gray-500;
}

.api-console__status {
	@apply rounded px-2 py-0.5 font-mono text-sm font-bold;
}

.api-console__status--success {
	background: rgba(16, 185, 129, 0.14);
	color: #6ee7b7;
}

.api-console__status--redirect {
	background: rgba(56, 189, 248, 0.14);
	color: #7dd3fc;
}

.api-console__status--client {
	background: rgba(250, 204, 21, 0.14);
	color: #fde68a;
}

.api-console__status--limit {
	background: rgba(255, 108, 33, 0.18);
	color: #fdba74;
}

.api-console__status--server {
	background: rgba(239, 68, 68, 0.16);
	color: #fca5a5;
}

.api-console__notice {
	@apply flex flex-col gap-1 rounded-lg px-4 py-3 text-sm;
}

.api-console__notice--limit {
	background: rgba(255, 108, 33, 0.1);
	border: 1px solid rgba(255, 108, 33, 0.4);
}

.api-console__notice--error {
	background: rgba(239, 68, 68, 0.08);
	border: 1px solid rgba(239, 68, 68, 0.35);
}

.api-console__notice--warning {
	background: rgba(250, 204, 21, 0.07);
	border: 1px solid rgba(250, 204, 21, 0.3);
}

.api-console__notice-title {
	@apply font-semibold text-gray-100;
}

.api-console__notice-text {
	@apply leading-relaxed text-gray-300;
	overflow-wrap: anywhere;
}

.api-console__notice-detail {
	@apply font-mono text-xs text-gray-500;
}

.api-console__json,
.api-console__raw {
	@apply overflow-auto rounded-lg p-3 font-mono text-xs leading-5 text-gray-200 sm:text-[0.8125rem];
	max-height: 36rem;
	background: #0b0b0b;
	border: 1px solid #262626;
	scrollbar-width: thin;
	scrollbar-color: #c2410c #33363a;
}

.api-console__json::-webkit-scrollbar,
.api-console__raw::-webkit-scrollbar {
	width: 8px;
	height: 8px;
}

.api-console__json::-webkit-scrollbar-track,
.api-console__raw::-webkit-scrollbar-track {
	background: #33363a;
}

.api-console__json::-webkit-scrollbar-thumb,
.api-console__raw::-webkit-scrollbar-thumb {
	background-color: #c2410c;
	border-radius: 4px;
}

.api-console__raw {
	white-space: pre;
}

@media (width < 40rem) {
	.api-console {
		@apply gap-2 p-3;
	}

	.api-console__form,
	.api-console__fields,
	.api-console__actions,
	.api-console__result {
		@apply gap-2;
	}

	.api-console__meta-item,
	.api-console__notice {
		@apply p-3;
	}

	.api-console__request {
		order: -1;
	}

	.api-console__no-fields {
		@apply hidden;
	}

	.api-console__input {
		@apply h-11 py-0 text-base;
	}

	.api-console__request-row {
		@apply gap-y-2.5 p-3;
	}

	.api-console__request-value {
		@apply whitespace-nowrap;
		overflow-wrap: normal;
		overflow-x: auto;
		scrollbar-width: thin;
		scrollbar-color: #c2410c #33363a;
	}

	.api-console__send {
		@apply min-h-11 py-0;
	}

	.api-console__json,
	.api-console__raw {
		max-height: 60svh;
	}
}
</style>
