import { holdsEveryWord, searchWords } from '@/utils/wordMatch';

export type ApiParameterLocation = 'path' | 'query';

export interface ApiParameter {
	name: string;
	in: ApiParameterLocation;
	required: boolean;
	description: string;
	values: string[] | null;
	example: string | null;
}

export interface ApiEndpoint {
	id: string;
	method: string;
	path: string;
	summary: string;
	updates: string | null;
	parameters: ApiParameter[];
	example: string | null;
}

export interface ApiGroup {
	key: string;
	label: string;
	endpoints: ApiEndpoint[];
}

export type ApiFieldValues = Readonly<Record<string, string>>;

export interface ApiListState {
	filter: string;
	open: string[];
	top: number;
}

export interface ApiHistoryEntry {
	page: Record<string, unknown> & { rememberedState?: Record<string, unknown> };
	[key: string]: unknown;
}

export const API_LIST_STATE_KEY = 'apiDocsList';
export const API_OPENED_KEY = 'apiDocsOpened';

export interface ApiRequest {
	url: string;
	missing: string[];
}

export interface ApiPathPart {
	text: string;
	isParameter: boolean;
}

export const JSON_COLLAPSE_ABOVE = 20;
export const JSON_PAGE_SIZE = 100;

const PATH_PARAMETER = /\{([^{}]+)\}/g;
const PATH_PARTS = /(\{[^{}]+\})/;

const STATUS_TEXT: Readonly<Record<number, string>> = {
	200: 'OK',
	201: 'Created',
	204: 'No Content',
	301: 'Moved Permanently',
	302: 'Found',
	304: 'Not Modified',
	307: 'Temporary Redirect',
	308: 'Permanent Redirect',
	400: 'Bad Request',
	401: 'Unauthorized',
	403: 'Forbidden',
	404: 'Not Found',
	405: 'Method Not Allowed',
	408: 'Request Timeout',
	429: 'Too Many Requests',
	500: 'Internal Server Error',
	502: 'Bad Gateway',
	503: 'Service Unavailable',
	504: 'Gateway Timeout',
};

export function encodeUrlComponent(value: string): string {
	return encodeURIComponent(value).replace(/[!'()*]/g, (character) => `%${character.charCodeAt(0).toString(16).toUpperCase()}`);
}

export function pathParts(path: string): ApiPathPart[] {
	return path
		.split(PATH_PARTS)
		.filter((text) => text !== '')
		.map((text) => ({ text, isParameter: text.startsWith('{') && text.endsWith('}') }));
}

export function filterEndpointGroups(groups: readonly ApiGroup[], text: string): ApiGroup[] {
	const words = searchWords(text);

	if (words.length === 0) {
		return [...groups];
	}

	return groups
		.map((group) => ({
			...group,
			endpoints: group.endpoints.filter((endpoint) => holdsEveryWord(`${endpoint.path}\n${endpoint.summary}`, words)),
		}))
		.filter((group) => group.endpoints.length > 0);
}

export function endpointIdFromHash(hash: string, ids: ReadonlySet<string>): string | null {
	if (hash.length < 2 || !hash.startsWith('#')) {
		return null;
	}

	let id: string;

	try {
		id = decodeURIComponent(hash.slice(1));
	} catch {
		return null;
	}

	return ids.has(id) ? id : null;
}

export function readListState(value: unknown, groupKeys: readonly string[]): ApiListState | null {
	if (typeof value !== 'object' || value === null) {
		return null;
	}

	const saved = value as Partial<Record<keyof ApiListState, unknown>>;

	if (typeof saved.filter !== 'string' || !Array.isArray(saved.open) || typeof saved.top !== 'number' || !Number.isFinite(saved.top)) {
		return null;
	}

	const open = saved.open;

	return {
		filter: saved.filter,
		open: groupKeys.filter((key) => open.includes(key)),
		top: Math.max(0, saved.top),
	};
}

export function asHistoryEntry(value: unknown): ApiHistoryEntry | null {
	if (typeof value !== 'object' || value === null) {
		return null;
	}

	const page = (value as { page?: unknown }).page;

	return typeof page === 'object' && page !== null ? (value as ApiHistoryEntry) : null;
}

export function rememberedValue(entry: ApiHistoryEntry | null, key: string): unknown {
	return entry?.page.rememberedState?.[key];
}

export function withRememberedValue(entry: ApiHistoryEntry, key: string, value: unknown): ApiHistoryEntry {
	return {
		...entry,
		page: { ...entry.page, rememberedState: { ...(entry.page.rememberedState ?? {}), [key]: value } },
	};
}

export function listEntryFrom(entry: ApiHistoryEntry): ApiHistoryEntry {
	const next = withRememberedValue(entry, API_OPENED_KEY, null);
	const url = next.page.url;

	return {
		...next,
		page: typeof url === 'string' ? { ...next.page, url: url.split('#')[0] } : next.page,
		documentScrollPosition: { top: 0, left: 0 },
	};
}

export function returnsToList(entry: ApiHistoryEntry | null, currentId: string | null): boolean {
	return currentId !== null && rememberedValue(entry, API_OPENED_KEY) === currentId;
}

export function initialValues(endpoint: ApiEndpoint): ApiFieldValues {
	return Object.fromEntries(endpoint.parameters.map((parameter) => [parameter.name, initialValue(parameter)]));
}

function initialValue(parameter: ApiParameter): string {
	if (parameter.example !== null && (parameter.values === null || parameter.values.includes(parameter.example))) {
		return parameter.example;
	}

	if (parameter.values !== null && parameter.required) {
		return parameter.values[0];
	}

	return '';
}

export function isBlank(value: string | undefined): boolean {
	return value === undefined || value.trim() === '';
}

export function buildRequest(baseUrl: string, endpoint: ApiEndpoint, values: ApiFieldValues): ApiRequest {
	const missing: string[] = [];

	const path = endpoint.path.replace(PATH_PARAMETER, (placeholder: string, name: string) => {
		const value = values[name];

		if (value === undefined || isBlank(value)) {
			missing.push(name);

			return placeholder;
		}

		return encodeUrlComponent(value);
	});

	const query = endpoint.parameters
		.filter((parameter) => parameter.in === 'query' && (values[parameter.name] ?? '') !== '')
		.map((parameter) => `${encodeUrlComponent(parameter.name)}=${encodeUrlComponent(values[parameter.name] ?? '')}`)
		.join('&');

	return { url: `${baseUrl}${path}${query === '' ? '' : `?${query}`}`, missing };
}

export function curlCommand(method: string, url: string): string {
	const quoted = `'${url.replaceAll("'", "'\\''")}'`;

	return method === 'GET' ? `curl --compressed ${quoted}` : `curl --compressed -X ${method} ${quoted}`;
}

export function statusText(status: number, given: string): string {
	return given.trim() !== '' ? given.trim() : (STATUS_TEXT[status] ?? '');
}

export function statusTone(status: number): 'success' | 'redirect' | 'client' | 'limit' | 'server' {
	if (status === 429) {
		return 'limit';
	}

	if (status >= 500) {
		return 'server';
	}

	if (status >= 400) {
		return 'client';
	}

	return status >= 300 ? 'redirect' : 'success';
}

export function formatBytes(bytes: number): string {
	if (bytes < 1024) {
		return `${bytes} B`;
	}

	if (bytes < 1024 * 1024) {
		return `${(bytes / 1024).toFixed(1)} KB`;
	}

	return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export function formatDuration(milliseconds: number): string {
	return milliseconds < 1000 ? `${Math.round(milliseconds)} ms` : `${(milliseconds / 1000).toFixed(2)} s`;
}

export function methodTone(method: string): string {
	return ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'].includes(method) ? method.toLowerCase() : 'other';
}

export function jsonKind(value: unknown): 'array' | 'object' | 'string' | 'number' | 'boolean' | 'null' {
	if (value === null || value === undefined) {
		return 'null';
	}

	if (Array.isArray(value)) {
		return 'array';
	}

	switch (typeof value) {
		case 'object':
			return 'object';
		case 'string':
			return 'string';
		case 'number':
		case 'bigint':
			return 'number';
		case 'boolean':
			return 'boolean';
		default:
			return 'null';
	}
}

export function jsonScalar(value: unknown): string {
	if (typeof value === 'string') {
		return JSON.stringify(value);
	}

	if (typeof value === 'number' || typeof value === 'boolean' || typeof value === 'bigint') {
		return String(value);
	}

	return 'null';
}

export function errorMessage(payload: unknown): string | null {
	if (payload === null || typeof payload !== 'object' || Array.isArray(payload)) {
		return null;
	}

	const envelope = payload as { success?: unknown; data?: unknown };

	return envelope.success === false && typeof envelope.data === 'string' && envelope.data.trim() !== '' ? envelope.data : null;
}

export async function copyText(text: string): Promise<void> {
	if (typeof navigator === 'undefined' || !navigator.clipboard) {
		throw new Error('The clipboard is not available');
	}

	await navigator.clipboard.writeText(text);
}
